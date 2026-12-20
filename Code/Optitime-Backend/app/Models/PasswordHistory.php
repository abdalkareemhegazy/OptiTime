<?php

namespace App\Models;

use App\Services\System\SettingsService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A password an account has used, kept so it cannot be chosen again.
 */
class PasswordHistory extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'password_hash',
    ];

    protected $hidden = [
        'password_hash',
    ];

    /** Records the account's current password and forgets all but the latest few. */
    public static function remember(User $user): void
    {
        self::query()->create([
            'user_id' => $user->id,
            'password_hash' => $user->password_hash,
        ]);

        $keep = self::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::size())
            ->pluck('id');

        self::query()
            ->where('user_id', $user->id)
            ->whereNotIn('id', $keep)
            ->delete();
    }

    public static function size(): int
    {
        // At least one row is kept, so the current password is always known.
        return max(1, (int) SettingsService::value('security.password_history'));
    }
}
