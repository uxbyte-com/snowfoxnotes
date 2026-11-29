<?php

declare(strict_types=1);

namespace App\Services\Assistant;

/** The arguments the model passed – typed access that never trusts the shape. */
final readonly class ToolArguments
{
    /** @param  array<string, mixed>  $values */
    public function __construct(private array $values) {}

    /** @return self|null null when the model wrote no valid JSON object */
    public static function fromJson(string $json): ?self
    {
        if (trim($json) === '') {
            return new self([]);
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? new self($decoded) : null;
    }

    /** The value as string; '' when missing or not a string. */
    public function string(string $key): string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /** The value as string; null when missing or not a string. */
    public function optionalString(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function int(string $key, int $default): int
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function hasNumber(string $key): bool
    {
        return is_numeric($this->values[$key] ?? null);
    }

    /**
     * The strings of a list; null when the key is missing or not a list.
     *
     * @return list<string>|null
     */
    public function strings(string $key): ?array
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : null;
    }
}
