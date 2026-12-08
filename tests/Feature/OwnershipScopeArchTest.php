<?php

use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Lives in Feature because which models are user-owned is read from the real
 * schema: a hand-kept list would not catch the next model someone adds.
 */
test('every model with a user_id column is scoped by an owner scope', function () {
    $ownedModels = collect(File::allFiles(app_path('Models')))
        ->map(fn (SplFileInfo $file): string => 'App\\Models\\'.Str::of($file->getRelativePathname())->beforeLast('.php')->replace('/', '\\'))
        ->filter(fn (string $class): bool => is_subclass_of($class, Model::class))
        ->filter(fn (string $class): bool => Schema::hasColumn((new $class)->getTable(), 'user_id'))
        ->values();

    $unscoped = $ownedModels->reject(fn (string $class): bool => collect((new ReflectionClass($class))->getAttributes(ScopedBy::class))
        ->flatMap(fn (ReflectionAttribute $attribute): array => (array) $attribute->getArguments()[0])
        ->contains(fn (string $scope): bool => str_ends_with($scope, 'OwnerScope')));

    expect($ownedModels)->not->toBeEmpty()
        ->and($unscoped->all())->toBe([]);
});
