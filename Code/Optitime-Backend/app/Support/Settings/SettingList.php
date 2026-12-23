<?php

namespace App\Support\Settings;

use App\Models\SystemSetting;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A list an installation keeps as one of its settings (`system_settings`, as
 * the ERD keeps what an installation sets): the kinds of window a term is
 * given, the ready-made sets of grade components.
 *
 * Read whole; changed whole, inside a transaction that holds the row, so two
 * people saving at once do not lose each other's change. A list never saved
 * is empty.
 */
final class SettingList
{
    public function __construct(
        private readonly string $key,
        private readonly string $group,
    ) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $value = SystemSetting::query()->whereKey($this->key)->value('value');

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * Changes the list: the closure is given it and returns it changed, with
     * what the caller wants back.
     *
     * @template T
     *
     * @param  Closure(list<array<string, mixed>>): array{0: list<array<string, mixed>>, 1: T}  $change
     * @return T
     */
    public function change(Closure $change, ?string $by = null): mixed
    {
        return DB::transaction(function () use ($change, $by) {
            $row = SystemSetting::query()->whereKey($this->key)->lockForUpdate()->first();
            [$list, $answer] = $change(is_array($row?->value) ? array_values($row->value) : []);
            SystemSetting::query()->updateOrCreate(['key' => $this->key], [
                'group' => $this->group,
                'type' => 'list',
                'value' => array_values($list),
                'is_public' => false,
                'updated_by' => $by,
            ]);

            return $answer;
        });
    }
}
