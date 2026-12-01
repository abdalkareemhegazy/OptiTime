<?php

namespace App\Http\Controllers\Api\Identity;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\SessionService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The devices an account is signed in on. Each Sanctum token is one device.
 */
class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(self::describe($user, self::tokensOf($user), SessionService::currentToken($user)));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $token = self::tokensQuery($user)->whereKey($id)->first();
        if (! $token) {
            throw BusinessRuleException::of('AUTH_SESSION_NOT_FOUND', 404);
        }

        $token->delete();

        AuditLogger::record(
            action: 'auth.session_ended',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['session_id' => (string) $id, 'device' => $token->name],
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        return response()->json(['ended' => true]);
    }

    /** @return Collection<int, AccessToken> */
    public static function tokensOf(User $user): Collection
    {
        return self::tokensQuery($user)->orderByDesc('last_used_at')->orderByDesc('id')->get();
    }

    public static function tokensQuery(User $user)
    {
        return AccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id);
    }

    /**
     * @param  Collection<int, AccessToken>  $tokens
     * @return array<int, array<string, mixed>>
     */
    public static function describe(User $user, Collection $tokens, ?AccessToken $current = null): array
    {
        $impersonators = User::query()
            ->whereIn('id', $tokens->pluck('impersonator_id')->filter()->unique()->all())
            ->get(['id', 'full_name', 'email'])
            ->keyBy('id');

        return $tokens->map(fn (AccessToken $token) => [
            'id' => (string) $token->getKey(),
            'device' => $token->name,
            'ip_address' => $token->ip_address,
            'user_agent' => $token->user_agent,
            'created_at' => $token->created_at,
            'last_used_at' => $token->last_used_at,
            'expires_at' => $token->expires_at,
            'is_current' => $current !== null && (string) $current->getKey() === (string) $token->getKey(),
            'impersonated_by' => $token->impersonator_id
                ? ($impersonators->get($token->impersonator_id)?->only(['id', 'full_name', 'email']))
                : null,
        ])->values()->all();
    }
}
