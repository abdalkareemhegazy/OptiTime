<?php

namespace App\Support\StateMachine;

use App\Exceptions\BusinessRuleException;

/**
 * The status changes a kind of record allows (plan: `Core\StateMachine`).
 *
 * A subclass lists, for each status, the statuses it may move to. Asking for
 * any other move is `GEN_INVALID_TRANSITION` (409), with the move and the
 * allowed ones in `details`.
 */
abstract class StateMachine
{
    /** @var array<string, list<string>> */
    protected array $transitions = [];

    public function can(?string $from, string $to): bool
    {
        if ($from === null) {
            return array_key_exists($to, $this->transitions);
        }

        return in_array($to, $this->transitions[$from] ?? [], true);
    }

    /** @return list<string> */
    public function allowedFrom(?string $from): array
    {
        return $from === null ? array_keys($this->transitions) : ($this->transitions[$from] ?? []);
    }

    /** @return list<string> */
    public function statuses(): array
    {
        return array_keys($this->transitions);
    }

    /** @throws BusinessRuleException GEN_INVALID_TRANSITION */
    public function assert(?string $from, string $to): void
    {
        if (! $this->can($from, $to)) {
            throw BusinessRuleException::of('GEN_INVALID_TRANSITION', 409, details: [
                'from' => $from,
                'to' => $to,
                'allowed' => $this->allowedFrom($from),
            ]);
        }
    }
}
