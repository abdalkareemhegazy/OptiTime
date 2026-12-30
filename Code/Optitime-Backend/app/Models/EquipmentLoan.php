<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit of equipment handed to somebody (App\Services\Resources\EquipmentLoans):
 * a person with an account, or one without, by name. With a date it is due
 * back on it; with none it is theirs until it is asked for, as what an
 * employee works with is. Somebody with an account says from it that they
 * received the unit. The loan is open until the unit comes back, in good
 * order or broken, or is given up as lost.
 */
class EquipmentLoan extends Model
{
    use HasUuids;

    /** How it ended, which is the state its unit is in from then on. */
    public const RETURNED_AS = ['available', 'out_of_service', 'missing'];

    /** Or it ended as another's began: the unit went straight to somebody else. */
    public const PASSED_ON = 'passed_on';

    /** The holder of a unit marked in use before a unit said who has it. */
    private const NOT_RECORDED = ['غير مسجّل', 'Not recorded'];

    /** Days a borrower has to say they received it, before they are asked. */
    public const CONFIRM_WITHIN = 2;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'equipment_id', 'borrower_id', 'borrower_name', 'borrower_contact', 'purpose',
        'taken_at', 'confirmed_at', 'due_on', 'returned_at', 'returned_as', 'return_note', 'given_by', 'received_by', 'reminded_on',
    ];

    protected $casts = [
        'taken_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'due_on' => 'date:Y-m-d',
        'returned_at' => 'datetime',
        'reminded_on' => 'date:Y-m-d',
    ];

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'borrower_id');
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function isOverdue(): bool
    {
        return $this->returned_at === null && $this->due_on !== null && $this->due_on->toDateString() < now()->toDateString();
    }

    /** Who has it, as an English reader calls them; as it was written down, when that is all there is. */
    public function borrowerInEnglish(): string
    {
        [$ar, $en] = self::NOT_RECORDED;

        return (string) ($this->borrower?->name_en ?: $this->borrower?->full_name ?: ($this->borrower_name === $ar ? $en : $this->borrower_name));
    }

    /** With somebody who could have said days ago that they received it, and has not. */
    public function isUnconfirmed(): bool
    {
        return $this->returned_at === null && $this->borrower_id !== null && $this->confirmed_at === null
            && $this->taken_at->toDateString() <= now()->subDays(self::CONFIRM_WITHIN)->toDateString();
    }
}
