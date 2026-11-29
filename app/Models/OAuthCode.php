<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The code an app gets after the person agreed – exchanged once for a
 * connection, within ten minutes. Only its hash is stored.
 *
 * @property string $hash
 * @property string $client_id
 * @property int $user_id
 * @property string $redirect_uri
 * @property string $code_challenge
 * @property bool $can_write
 * @property Carbon $expires_at
 */
#[DateFormat('Y-m-d H:i:s.v')]
class OAuthCode extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'oauth_codes';

    protected $primaryKey = 'hash';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'expires_at' => 'datetime'];
    }
}
