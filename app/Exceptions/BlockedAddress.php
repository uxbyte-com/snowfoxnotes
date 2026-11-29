<?php

declare(strict_types=1);

namespace App\Exceptions;

/** An address the server will not send a request to (App\Support\Network\OutboundAddress). */
final class BlockedAddress extends UserFacingException
{
    public static function invalid(): self
    {
        return new self(__('Das ist keine gültige Adresse mit http:// oder https://.'));
    }

    public static function unresolved(string $host): self
    {
        return new self(__('Den Namen „:host“ kennt kein Namensserver.', ['host' => $host]));
    }

    public static function blocked(string $host): self
    {
        return new self(__('„:host“ führt in ein Netz, in das dieser Server keine Anfragen schickt.', ['host' => $host]));
    }
}
