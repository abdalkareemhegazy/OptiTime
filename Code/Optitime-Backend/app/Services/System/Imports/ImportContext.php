<?php

namespace App\Services\System\Imports;

/**
 * What one import run shares between its rows: the reference data an
 * importer loaded once, the keys seen so far in the file (to catch a value
 * repeated in two rows), and the run's options.
 */
final class ImportContext
{
    /** @var array<string, array<string, mixed>> */
    private array $lookups = [];

    /** @var array<string, array<string, int>> */
    private array $seen = [];

    /**
     * @param  array{on_existing?: 'skip'|'update', mode?: 'valid_only'|'all_or_nothing'}  $options
     */
    public function __construct(public readonly array $options = []) {}

    public function updatesExisting(): bool
    {
        return ($this->options['on_existing'] ?? 'skip') === 'update';
    }

    /** @param  array<string, mixed>  $map */
    public function remember(string $name, array $map): void
    {
        $this->lookups[$name] = $map;
    }

    public function lookup(string $name, string $key): mixed
    {
        return $this->lookups[$name][$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function lookupAll(string $name): array
    {
        return $this->lookups[$name] ?? [];
    }

    /**
     * Records a key for a row; returns the earlier row that had the same key,
     * or null the first time it is seen.
     */
    public function seen(string $name, string $key, int $row): ?int
    {
        $key = mb_strtolower(trim($key));
        if ($key === '') {
            return null;
        }
        if (isset($this->seen[$name][$key])) {
            return $this->seen[$name][$key];
        }
        $this->seen[$name][$key] = $row;

        return null;
    }
}
