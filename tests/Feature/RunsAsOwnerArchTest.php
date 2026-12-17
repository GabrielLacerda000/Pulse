<?php

use App\Concerns\RunsAsOwner;
use App\Console\Commands\OpsHealth;
use App\Console\Commands\RenormalizeLeadPhones;
use App\Console\Commands\UserCreate;
use App\Services\HealthCheck;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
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
 * @return array<string, bool> Each entry point the class declares, and whether it works outside runAsOwner().
 */
function entryPointsOutsideOwner(string $code): array
{
    $statements = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($code));

    $methods = [];

    foreach ((new NodeFinder)->findFirstInstanceOf($statements, Class_::class)->getMethods() as $method) {
        $methods[$method->name->toString()] = $method;
    }

    return collect($methods)
        ->only(['handle', 'failed', '__invoke'])
        ->map(fn (ClassMethod $method): bool => ! (reachesRunAsOwner($method, $methods) && isAllowedOutsideOwner($method->stmts, $methods)))
        ->all();
}

/**
 * @param  array<string, ClassMethod>  $methods
 * @param  list<string>  $visiting
 */
function reachesRunAsOwner(ClassMethod $method, array $methods, array $visiting = []): bool
{
    $visiting[] = $method->name->toString();

    return (new NodeFinder)->findFirst($method->stmts ?? [], function (Node $node) use ($methods, $visiting): bool {
        $name = ownMethodName($node);

        return $name === 'runAsOwner'
            || (isset($methods[$name]) && ! in_array($name, $visiting, true) && reachesRunAsOwner($methods[$name], $methods, $visiting));
    }) !== null;
}

/**
 * The method called on $this, if that is what the node is.
 */
function ownMethodName(Node $node): ?string
{
    return $node instanceof MethodCall && $node->var instanceof Variable && $node->var->name === 'this' && $node->name instanceof Identifier
        ? $node->name->toString()
        : null;
}

/**
 * What may happen before, after and around runAsOwner(): finding the owner id,
 * holding it in a variable, logging, and calling runAsOwner(). Anything not
 * listed here is rejected, so a new shape of work cannot slip through.
 *
 * @param  Node|array<Node>|null  $node
 * @param  array<string, ClassMethod>  $methods
 * @param  list<string>  $visiting
 */
function isAllowedOutsideOwner(Node|array|null $node, array $methods, array $visiting = []): bool
{
    $allowed = fn (Node|array|null ...$nodes): bool => array_all($nodes, fn (Node|array|null $inner): bool => isAllowedOutsideOwner($inner, $methods, $visiting));

    return match (true) {
        $node === null => true,
        is_array($node) => array_all($node, fn (Node $inner): bool => $allowed($inner)),
        $node instanceof Scalar, $node instanceof ConstFetch, $node instanceof Name, $node instanceof Identifier, $node instanceof Stmt\Nop => true,
        $node instanceof Variable => is_string($node->name),
        $node instanceof ClassConstFetch => $allowed($node->class),
        // Only the class's own properties, and ids read off them: anything
        // further could lazy load a relation without the owner scope.
        $node instanceof PropertyFetch => isOwnProperty($node)
            || (isOwnProperty($node->var) && $node->name instanceof Identifier && str_ends_with($node->name->toString(), '_id')),
        $node instanceof Assign => $node->var instanceof Variable && $allowed($node->expr),
        $node instanceof BinaryOp => $allowed($node->left, $node->right),
        $node instanceof BooleanNot, $node instanceof Cast => $allowed($node->expr),
        $node instanceof Ternary => $allowed($node->cond, $node->if, $node->else),
        $node instanceof Array_ => $allowed($node->items),
        $node instanceof ArrayItem => $allowed($node->key, $node->value),
        $node instanceof Arg => $allowed($node->value),
        $node instanceof Closure => $allowed($node->stmts),
        $node instanceof ArrowFunction => $allowed($node->expr),
        $node instanceof FuncCall => $node->name instanceof Name && $node->name->toString() === 'rescue' && $allowed($node->args),
        $node instanceof StaticCall => unscopedLookup($node, $methods, $visiting) !== null
            || ($node->class instanceof Name && $node->class->toString() === HealthCheck::class && (string) $node->name === 'recordSchedulerHeartbeat'),
        $node instanceof MethodCall => isAllowedCall($node, $methods, $visiting),
        $node instanceof Stmt\Expression => $allowed($node->expr),
        $node instanceof Stmt\Return_ => $allowed($node->expr),
        $node instanceof Stmt\If_ => $allowed($node->cond, $node->stmts, $node->elseifs, $node->else),
        $node instanceof Stmt\ElseIf_ => $allowed($node->cond, $node->stmts),
        $node instanceof Stmt\Else_ => $allowed($node->stmts),
        $node instanceof Stmt\Foreach_ => $allowed($node->expr, $node->stmts),
        $node instanceof Stmt\TryCatch => $allowed($node->stmts, $node->catches, $node->finally),
        $node instanceof Stmt\Catch_ => $allowed($node->stmts),
        $node instanceof Stmt\Finally_ => $allowed($node->stmts),
        default => false,
    };
}

function isOwnProperty(Node $node): bool
{
    return $node instanceof PropertyFetch && $node->var instanceof Variable && $node->var->name === 'this';
}

/**
 * @param  array<string, ClassMethod>  $methods
 * @param  list<string>  $visiting
 */
function isAllowedCall(MethodCall $call, array $methods, array $visiting): bool
{
    $allowed = fn (Node|array $node): bool => isAllowedOutsideOwner($node, $methods, $visiting);
    $name = ownMethodName($call);

    // What runs inside the closure is scoped; what builds the arguments is not.
    if ($name === 'runAsOwner') {
        $callback = $call->args[1]->value;

        return $allowed($call->args[0]) && ($callback instanceof Closure || $callback instanceof ArrowFunction);
    }

    if (isset($methods[$name])) {
        return $allowed($call->args)
            && (in_array($name, $visiting, true) || isAllowedOutsideOwner($methods[$name]->stmts, $methods, [...$visiting, $name]));
    }

    if (in_array($name, ['logEvent', 'retryOnDatabaseLock'], true)) {
        return $allowed($call->args);
    }

    // Describing a caught exception in a log line.
    if ($call->var instanceof Variable && (string) $call->name === 'getCode') {
        return true;
    }

    return unscopedLookup($call, $methods, $visiting) !== null;
}

/**
 * The only query allowed outside runAsOwner(): one that lifts the owner scope to
 * read whose the records are, and does nothing else.
 *
 * @param  array<string, ClassMethod>  $methods
 * @param  list<string>  $visiting
 * @return 'query'|'ids'|null A query still being built, the owner ids read from it, or neither.
 */
function unscopedLookup(Node $node, array $methods, array $visiting): ?string
{
    if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
        return null;
    }

    if (! $node->name instanceof Identifier || ! isAllowedOutsideOwner($node->args, $methods, $visiting)) {
        return null;
    }

    $name = $node->name->toString();

    if ($node instanceof StaticCall) {
        $isModel = $node->class instanceof Name && str_starts_with($node->class->toString(), 'App\\Models\\');

        return $isModel && in_array($name, ['query', 'withoutGlobalScopes'], true) ? 'query' : null;
    }

    $readsOwner = count($node->args) === 1 && $node->args[0]->value instanceof String_ && $node->args[0]->value->value === 'user_id';

    return match (unscopedLookup($node->var, $methods, $visiting)) {
        'query' => match (true) {
            in_array($name, ['withoutGlobalScopes', 'where', 'whereKey', 'whereIn', 'select', 'distinct'], true) => 'query',
            in_array($name, ['value', 'pluck'], true) && $readsOwner => 'ids',
            default => null,
        },
        'ids' => in_array($name, ['map', 'unique', 'values'], true) ? 'ids' : null,
        default => null,
    };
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

test('the entry points of every class using RunsAsOwner run as the owner', function () {
    $checked = collect(jobsAndCommands())
        ->filter(fn (string $class): bool => in_array(RunsAsOwner::class, class_uses_recursive($class), true))
        ->mapWithKeys(fn (string $class): array => [$class => entryPointsOutsideOwner(File::get((new ReflectionClass($class))->getFileName()))]);

    $unwrapped = $checked->flatMap(fn (array $methods, string $class): array => array_map(
        fn (string $method): string => "{$class}::{$method}()",
        array_keys(array_filter($methods)),
    ));
    $unchecked = $checked->reject(fn (array $methods): bool => array_key_exists('handle', $methods) || array_key_exists('__invoke', $methods))->keys();

    expect($checked)->not->toBeEmpty()
        ->and($unchecked->all())->toBe([], 'No handle() or __invoke() found to check in: '.$unchecked->implode(', ').'.')
        ->and($unwrapped->all())->toBe([], 'These would run unscoped: '.$unwrapped->implode(', ').'. Do the work inside App\Concerns\RunsAsOwner::runAsOwner() (outside it, only the unscoped lookup of the owner id, holding it in a variable and logging are allowed), or drop the concern and declare a cross-owner exception in $exceptions with its reason.');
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
        private function purge(): void { \$this->lead = Lead::withoutGlobalScopes()->first(); \$this->lead->delete(); }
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
    'unscoped delete' => ['Lead::withoutGlobalScopes()->delete(); $this->wrapped();', true],
    'unscoped record fetched by a helper, then deleted' => ['$this->purge(); $this->wrapped();', true],
    'new service' => ['(new CloseAction)->execute(); $this->wrapped();', true],
    'resolved service held in a variable' => ['$a = app(Action::class); $a->execute(); $this->wrapped();', true],
    'record held in a variable' => ['$l = $this->lead; $l->delete(); $this->wrapped();', true],
    'work as the owner argument' => ['$this->runAsOwner($this->send(), fn () => null);', true],
    'work passed instead of a closure' => ['$this->runAsOwner($this->ownerId(), $this->send());', true],
    'relation lazy loaded' => ['$leads = $this->campaign->leads; $this->wrapped();', true],
]);

test('work in __invoke() is checked like work in handle()', function () {
    $code = <<<'PHP'
    <?php
    namespace App\Jobs;
    use App\Models\Lead;
    class Example
    {
        public function __invoke(): void { Lead::query()->delete(); }
    }
    PHP;

    expect(entryPointsOutsideOwner($code))->toBe(['__invoke' => true]);
});
