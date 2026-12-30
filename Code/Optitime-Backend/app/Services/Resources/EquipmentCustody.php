<?php

namespace App\Services\Resources;

use App\Models\EquipmentLoan;
use App\Models\User;

/**
 * What a person has in their hands of the institution's equipment, what is
 * due first first, and what they had before, the latest first
 * (`GET /me/equipment`).
 */
final class EquipmentCustody
{
    /** Loans that ended: the latest of them. */
    private const BEFORE = 100;

    /** @return array{now: list<array<string, mixed>>, before: list<array<string, mixed>>} */
    public function of(User $person): array
    {
        $loans = fn () => EquipmentLoan::query()->where('borrower_id', $person->id)
            ->with(['equipment:id,asset_tag,name_ar,name_en,category,manufacturer,model,serial_number', 'giver:id,full_name,name_en']);

        return [
            'now' => $loans()->open()
                ->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')
                ->orderBy('taken_at')->orderBy('id')
                ->get()->map($this->row(...))->all(),
            'before' => $loans()->whereNotNull('returned_at')
                ->orderByDesc('returned_at')->orderByDesc('id')->limit(self::BEFORE)
                ->get()->map($this->row(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(EquipmentLoan $loan): array
    {
        $giver = $loan->giver;

        return [
            'id' => $loan->id,
            'unit' => $loan->equipment->only(['id', 'asset_tag', 'name_ar', 'name_en', 'category', 'manufacturer', 'model', 'serial_number']),
            'purpose' => $loan->purpose,
            'given_by' => $giver ? ['name' => (string) $giver->full_name, 'name_en' => (string) ($giver->name_en ?: $giver->full_name)] : null,
            'taken_at' => $loan->taken_at?->toIso8601String(),
            'confirmed_at' => $loan->confirmed_at?->toIso8601String(),
            'due_on' => $loan->due_on?->toDateString(),
            'overdue' => $loan->isOverdue(),
            'returned_at' => $loan->returned_at?->toIso8601String(),
            'returned_as' => $loan->returned_as,
        ];
    }
}
