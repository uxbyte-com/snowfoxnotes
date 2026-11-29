<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPrefixedId;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An AI app that registered itself for OAuth (RFC 7591) – claude.ai, ChatGPT.
 * Registering grants nothing: a person still has to agree in the browser.
 *
 * @property string $id the client_id
 * @property string $name
 * @property list<string> $redirect_uris
 * @property string|null $secret_hash null for public clients (PKCE only)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'redirect_uris'])]
#[DateFormat('Y-m-d H:i:s.v')]
class OAuthClient extends Model
{
    use HasPrefixedId;

    public const ID_PREFIX = 'oc_';

    protected $table = 'oauth_clients';

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array'];
    }

    public function isConfidential(): bool
    {
        return $this->secret_hash !== null;
    }
}
