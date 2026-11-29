<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

/** Builds the JSON schema of tool parameters. */
final class Schema
{
    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    public static function object(array $properties = [], array $required = []): array
    {
        return ['type' => 'object', 'properties' => (object) $properties, 'required' => $required];
    }

    /** @return array{type:'string', description?:string} */
    public static function string(?string $description = null): array
    {
        return ['type' => 'string'] + ($description !== null ? ['description' => $description] : []);
    }

    /** @return array{type:'number', description:string} */
    public static function number(string $description): array
    {
        return ['type' => 'number', 'description' => $description];
    }

    /** @return array{type:'array', items:array{type:'string'}, description:string} */
    public static function strings(string $description): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $description];
    }
}
