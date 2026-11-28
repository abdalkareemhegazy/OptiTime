<?php

namespace App\Enums;

/**
 * The states an account can be in.
 *
 * Only `inactive` and `suspended` take access away from a token already issued.
 * A lock is about sign-in: somebody else guessing at the password must not
 * throw the real owner out of the session they already have.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Locked = 'locked';
    case Suspended = 'suspended';
    case PendingActivation = 'pending_activation';

    /** Whether a token the account already holds keeps working. */
    public function allowsAccess(): bool
    {
        return ! in_array($this, [self::Inactive, self::Suspended], true);
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}
