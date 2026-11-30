<?php

namespace App\Educora\Birthdays;

use App\Educora\Import\Context;

/** Cada escola só consulta a própria equipe; a gestão municipal consulta a rede. */
class Access
{
    /** Escolas que podem ser consultadas para o pedido (vazio = acesso negado). */
    public static function schools(Context $ctx, ?int $requested): array
    {
        if ($requested === null) {
            return $ctx->allowedSchoolIds;
        }

        return in_array($requested, $ctx->allowedSchoolIds, true) ? [$requested] : [];
    }
}
