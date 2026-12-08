<?php

namespace App\Services\System;

use App\Models\NumberSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hands out human-readable document numbers such as `INV-2026-000123`
 * (plan: `NumberSequenceService`).
 *
 * The sequence row is locked while the next number is taken, so two requests
 * at the same moment never get the same number. A number taken inside a
 * transaction that later rolls back is given back with it.
 */
final class NumberSequenceService
{
    /** The kinds of numbers and their prefixes (plan: `number_sequences.key`). */
    public const PREFIXES = [
        'invoice' => 'INV',
        'receipt' => 'RCP',
        'payment' => 'PAY',
        'application' => 'APP',
        'request' => 'REQ',
        'enrollment_batch' => 'ENR',
        'employee' => 'EMP',
        'transcript' => 'TR',
        'certificate' => 'CRT',
        'import' => 'IMP',
        'export' => 'EXP',
    ];

    public function next(string $key, ?string $period = null, int $padding = 6): string
    {
        $prefix = self::PREFIXES[$key] ?? throw new \InvalidArgumentException("Unknown number sequence [$key].");
        $period ??= now()->format('Y');

        return DB::transaction(function () use ($key, $period, $prefix, $padding) {
            $sequence = NumberSequence::query()->where('key', $key)->where('period', $period)->lockForUpdate()->first();
            if ($sequence === null) {
                // Two first-ever numbers at once: the unique index lets one
                // insert win; the other reads the row it made.
                NumberSequence::query()->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'key' => $key,
                    'period' => $period,
                    'prefix' => $prefix,
                    'last_value' => 0,
                    'padding' => $padding,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $sequence = NumberSequence::query()->where('key', $key)->where('period', $period)->lockForUpdate()->firstOrFail();
            }

            $sequence->last_value++;
            $sequence->save();

            return sprintf(
                '%s-%s%s',
                $sequence->prefix,
                $sequence->period === 'all' ? '' : $sequence->period.'-',
                str_pad((string) $sequence->last_value, max(1, (int) $sequence->padding), '0', STR_PAD_LEFT),
            );
        });
    }
}
