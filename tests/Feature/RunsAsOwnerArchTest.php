<?php

use App\Concerns\RunsAsOwner;
use App\Console\Commands\OpsHealth;
use App\Console\Commands\RenormalizeLeadPhones;
use App\Console\Commands\UserCreate;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/*
 * The owner global scopes do not filter without an authenticated User, so a Job
 * or Command that forgets to run as the owner reaches every User's records.
 */

/**
 * @return list<class-string>
 */
function jobsAndCommands(): array
{
    return collect(['Jobs', 'Console'])
        ->flatMap(fn (string $directory): array => File::allFiles(app_path($directory)))
        ->map(fn (SplFileInfo $file): string => 'App\\'.Str::of($file->getPathname())->after(app_path().DIRECTORY_SEPARATOR)->beforeLast('.php')->replace(['/', '\\'], '\\'))
        ->filter(fn (string $class): bool => class_exists($class) && (new ReflectionClass($class))->isInstantiable())
        ->values()
        ->all();
}

/**
 * Reads the source rather than running it: a failure path is only run by a
 * failure, so no behaviour test would notice one left unwrapped.
 *
 * @return array<string, bool> Each handle() and failed() the class declares, and whether it works outside runAsOwner().
 */
function entryPointsOutsideOwner(string $code): array
{
    $finder = new NodeFinder;
    $statements = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($code));

    $methods = [];

    foreach ($finder->findFirstInstanceOf($statements, Class_::class)->getMethods() as $method) {
        $methods[$method->name->toString()] = $method;
    }

    return collect($methods)
        ->only(['handle', 'failed'])
        ->map(fn (ClassMethod $method): bool => ! runsAsOwnerThroughout($method, $methods))
        ->all();
}

/**
 * Whether the method reaches runAsOwner(), itself or through the class's own
 * methods, and does nothing outside it but look up whom to run as.
 *
 * @param  array<string, ClassMethod>  $methods
 * @param  list<string>  $visiting
 */
function runsAsOwnerThroughout(ClassMethod $method, array $methods, array $visiting = []): bool
{
    $visiting[] = $method->name->toString();
    $parameters = array_map(fn (Param $parameter): string => $parameter->var->name, $method->params);

    $visitor = new class($methods, $visiting, $parameters) extends NodeVisitorAbstract
    {
        public bool $reachesOwner = false;

        public bool $worksOutside = false;

        /**
         * @param  array<string, ClassMethod>  $methods
         * @param  list<string>  $visiting
         * @param  list<string>  $parameters
         */
        public function __construct(private array $methods, private array $visiting, private array $parameters) {}

        public function enterNode(Node $node): ?int
        {
            if (! $node instanceof MethodCall && ! $node instanceof NullsafeMethodCall && ! $node instanceof StaticCall) {
                return null;
            }

            $receiver = $node instanceof StaticCall ? $node->class : $node->var;
            $isOwnCall = $receiver instanceof Variable ? $receiver->name === 'this' : $receiver instanceof Name && in_array($receiver->toString(), ['self', 'static'], true);
            $name = $node->name instanceof Identifier ? $node->name->toString() : null;

            if ($isOwnCall && $name === 'runAsOwner') {
                $this->reachesOwner = true;

                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if (isUnscopedLookup($node)) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if ($isOwnCall && isset($this->methods[$name]) && ! in_array($name, $this->visiting, true)) {
                if (runsAsOwnerThroughout($this->methods[$name], $this->methods, $this->visiting)) {
                    $this->reachesOwner = true;
                } elseif (! isUnscopedLookup($this->methods[$name])) {
                    $this->worksOutside = true;
                }
            }

            if ($this->touchesRecordsOrServices($receiver)) {
                $this->worksOutside = true;
            }

            return null;
        }

        /**
         * A model, a record held by the class, or an injected or resolved service.
         */
        private function touchesRecordsOrServices(Node $receiver): bool
        {
            return match (true) {
                $receiver instanceof Name => str_starts_with($receiver->toString(), 'App\\Models\\'),
                $receiver instanceof PropertyFetch => true,
                $receiver instanceof FuncCall => $receiver->name instanceof Name && in_array($receiver->name->toString(), ['app', 'resolve'], true),
                $receiver instanceof Variable => in_array($receiver->name, $this->parameters, true),
                default => false,
            };
        }
    };

    (new NodeTraverser($visitor))->traverse($method->stmts ?? []);

    return $visitor->reachesOwner && ! $visitor->worksOutside;
}

/**
 * Lifting the owner scope on purpose is how the owner of a record is found.
 */
function isUnscopedLookup(Node $node): bool
{
    return (new NodeFinder)->findFirst($node, fn (Node $inner): bool => $inner instanceof Identifier && $inner->toString() === 'withoutGlobalScopes') !== null;
}

test('every Job and Command runs as the owner or is a declared cross-owner exception', function () {
    /** Class => why it does not run as one owner. */
    $exceptions = [
        OpsHealth::class => 'Checks the installation as a whole, not one User\'s records.',
        RenormalizeLeadPhones::class => 'Must reach every User\'s Leads, through the query builder.',
        UserCreate::class => 'Creates the User, so there is no owned record yet.',
    ];

    $classes = collect(jobsAndCommands());

    $undecided = $classes
        ->reject(fn (string $class): bool => in_array(RunsAsOwner::class, class_uses_recursive($class), true))
        ->reject(fn (string $class): bool => array_key_exists($class, $exceptions))
        ->values();

    expect($classes)->not->toBeEmpty()
        ->and($undecided->all())->toBe([], 'These would run unscoped: '.$undecided->implode(', ').'. Use App\Concerns\RunsAsOwner and wrap handle() and failed() in runAsOwner(), or add the class to $exceptions here as a cross-owner exception with its reason.')
        ->and(array_values(array_diff(array_keys($exceptions), $classes->all())))->toBe([], 'Remove the exceptions for classes that no longer exist.');
});

test('the handle() and failed() of every class using RunsAsOwner run as the owner', function () {
    $checked = collect(jobsAndCommands())
        ->filter(fn (string $class): bool => in_array(RunsAsOwner::class, class_uses_recursive($class), true))
        ->mapWithKeys(fn (string $class): array => [$class => entryPointsOutsideOwner(File::get((new ReflectionClass($class))->getFileName()))]);

    $unwrapped = $checked->flatMap(fn (array $methods, string $class): array => array_map(
        fn (string $method): string => "{$class}::{$method}()",
        array_keys(array_filter($methods)),
    ));

    expect($checked->flatMap(fn (array $methods): array => array_keys($methods)))->not->toBeEmpty()
        ->and($unwrapped->all())->toBe([], 'These would run unscoped: '.$unwrapped->implode(', ').'. Do the work inside App\Concerns\RunsAsOwner::runAsOwner() (only the unscoped lookup of the owner id may come first), or drop the concern and declare a cross-owner exception in $exceptions with its reason.');
});

test('a handle() is accepted or rejected by where it does its work', function (string $body, bool $rejected) {
    $code = <<<PHP
    <?php
    namespace App\Jobs;
    use App\Models\Lead;
    class Example
    {
        public function handle(Action \$action): void { {$body} }
        private function ownerId(): int { return Lead::withoutGlobalScopes()->value('user_id'); }
        private function wrapped(): void { \$this->runAsOwner(\$this->ownerId(), fn () => null); }
        private function send(): void { Lead::query()->delete(); }
    }
    PHP;

    expect(entryPointsOutsideOwner($code))->toBe(['handle' => $rejected]);
})->with([
    'wrapped' => ['$this->runAsOwner($this->ownerId(), fn () => $this->send());', false],
    'wrapped by a helper' => ['$this->wrapped();', false],
    'owner id looked up first' => ['$id = Lead::withoutGlobalScopes()->value("user_id"); $this->runAsOwner($id, fn () => $action->execute());', false],
    'not wrapped' => ['$this->send();', true],
    'nothing wrapped' => ['$action->execute();', true],
    'helper before the wrapper' => ['$this->send(); $this->wrapped();', true],
    'action before the wrapper' => ['$action->execute(); $this->wrapped();', true],
    'query before the wrapper' => ['Lead::query()->delete(); $this->wrapped();', true],
    'record written after the wrapper' => ['$this->wrapped(); $this->lead->update([]);', true],
]);
