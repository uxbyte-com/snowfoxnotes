<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPrefixedId;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A connection of an AI app via MCP (App\Services\Mcp\AccessTokens). The
 * app acts as `user` – with that account's role, and only reading unless
 * `can_write` is set.
 *
 * Two kinds: a key the person copied into the app (no expiry), or a connection
 * made through OAuth (`client_id` set) whose key expires after an hour and is
 * renewed with the refresh key – both rotate in this same row.
 *
 * @property string $id
 * @property int $user_id
 * @property string $name
 * @property string $hash
 * @property string $hint
 * @property bool $can_write
 * @property string|null $client_id
 * @property Carbon|null $expires_at
 * @property string|null $refresh_hash
 * @property Carbon|null $refresh_expires_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['name'])]
#[DateFormat('Y-m-d H:i:s.v')]
class AccessToken extends Model
{
    use HasPrefixedId;

    public const ID_PREFIX = 'tk_';

    protected $hidden = ['hash', 'refresh_hash'];

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'refresh_expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Made through OAuth – the app signed in, nobody copied a key. */
    public function viaOAuth(): bool
    {
        return $this->client_id !== null;
    }

    /** May the AI change notes with this key? Only if the account itself may write. */
    public function mayWrite(): bool
    {
        return $this->can_write && $this->user->canWrite();
    }
}
