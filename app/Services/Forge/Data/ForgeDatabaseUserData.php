<?php

declare(strict_types=1);

namespace App\Services\Forge\Data;

use App\Services\Forge\Api\Support\JsonApiData;

class ForgeDatabaseUserData
{
    public function __construct(
        public int|string $id,
        public string $name,
        public array $databaseIds = [],
        public ?string $status = null,
    ) {
        //
    }

    public static function fromResource(array $resource): self
    {
        $attributes = JsonApiData::attributes($resource);

        return new self(
            id: JsonApiData::id($resource),
            name: (string) ($attributes['name'] ?? ''),
            databaseIds: JsonApiData::relationshipIds($resource, 'databases'),
            status: $attributes['status'] ?? null,
        );
    }
}
