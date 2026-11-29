<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Exceptions\AccountRuleViolation;
use App\Models\AccessToken;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Issues and checks the access keys AI apps connect with (MCP).
 *
 * A key is `sfn_` and 40 random characters. Only its SHA-256 is stored – a
 * fast hash is enough for that much randomness, and it can be looked up.
 */
final readonly class AccessTokens
{
    public const PREFIX = 'sfn_';

    /** Keys per account – more than anyone connects, few enough to keep the list readable. */
    private const LIMIT = 20;

    /**
     * A new key for the account. The returned plain key is never shown again.
     *
     * @return array{0: AccessToken, 1: string}
     */
    public function issue(User $user, string $name, bool $canWrite): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new AccountRuleViolation(__('Gib dem Schlüssel einen Namen, etwa die App, die ihn nutzt.'));
        }
        if (mb_strlen($name) > 60) {
            throw new AccountRuleViolation(__('Der Name darf höchstens 60 Zeichen lang sein.'));
        }
        if ($user->accessTokens()->count() >= self::LIMIT) {
            throw new AccountRuleViolation(__('Mehr als :limit Schlüssel gehen nicht – entferne einen, den du nicht mehr brauchst.', ['limit' => self::LIMIT]));
        }

        $plain = self::PREFIX.Str::random(40);
        $token = $user->accessTokens()->forceCreate([
            'name' => $name,
            'hash' => hash('sha256', $plain),
            'hint' => substr($plain, -4),
            'can_write' => $canWrite && $user->canWrite(),
        ]);

        return [$token, $plain];
    }

    /** The key behind a plain key from a request, or null. */
    public function find(string $plain): ?AccessToken
    {
        if (! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        return AccessToken::query()->with('user')
            ->where('hash', hash('sha256', $plain))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
    }

    /** Notes the use – at most once a minute, so every call does not write. */
    public function touch(AccessToken $token): void
    {
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
