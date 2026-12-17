<?php

use App\Services\Forge\Api\SaloonForgeClient;

test('it picks the newest command with the same text when Forge answers without an id', function () {
    $resources = [
        ['id' => 10, 'attributes' => ['command' => 'php artisan db:seed']],
        ['id' => 12, 'attributes' => ['command' => 'echo other']],
        ['id' => 11, 'attributes' => ['command' => 'php artisan db:seed']],
    ];

    expect(SaloonForgeClient::newestCommandResource($resources, 'php artisan db:seed')['id'])->toBe(11);
});

test('it returns null when no command matches the text', function () {
    $resources = [['id' => 1, 'attributes' => ['command' => 'echo other']]];

    expect(SaloonForgeClient::newestCommandResource($resources, 'php artisan db:seed'))->toBeNull();
});
