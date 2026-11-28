<?php

namespace App\Models\Concerns;

use App\Models\StatusTransition;
use App\Models\User;
use App\Support\StateMachine\StateMachine;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

/**
 * Status changes that are checked and remembered (plan: `HasStatusTransitions`).
 *
 * A model using this names its state machine and its status column; every
 * `transitionTo()` checks the move, saves it and writes one
 * `status_transitions` row, in one transaction.
 */
trait HasStatusTransitions
{
    abstract public function stateMachine(): StateMachine;

    public function statusColumn(): string
    {
        return 'status';
    }

    public function statusTransitions(): MorphMany
    {
        return $this->morphMany(StatusTransition::class, 'subject')->orderBy('created_at');
    }

    /**
     * @param  array<string, mixed>  $attributes  other columns to save with the move
     * @param  array<string, mixed>  $meta
     */
    public function transitionTo(string $to, string $action, ?User $actor = null, ?string $comment = null, array $attributes = [], array $meta = []): static
    {
        $column = $this->statusColumn();
        $from = $this->exists ? $this->getOriginal($column) : null;
        $this->stateMachine()->assert($from === null ? null : (string) $from, $to);

        DB::transaction(function () use ($column, $from, $to, $action, $actor, $comment, $attributes, $meta) {
            $this->forceFill($attributes + [$column => $to])->save();
            StatusTransition::query()->create([
                'subject_type' => $this->getMorphClass(),
                'subject_id' => $this->getKey(),
                'from_status' => $from,
                'to_status' => $to,
                'action' => $action,
                'actor_id' => $actor?->id,
                'comment' => $comment,
                'meta' => $meta ?: null,
                'created_at' => now(),
            ]);
        });

        return $this;
    }
}
