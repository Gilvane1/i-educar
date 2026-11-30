<?php

namespace App\Educora;

use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Informativo da barra superior: escola do acesso, município e UF da rede. */
class HeaderContext
{
    public static function for(?User $user): array
    {
        $inst = Cache::remember('educora.header.instituicao', 600, fn () => DB::table('pmieducar.instituicao')
            ->where('ativo', 1)->orderBy('cod_instituicao')->first(['nm_instituicao', 'cidade', 'ref_sigla_uf']));

        $escola = null;
        $chosen = (int) session('educora_escola_atual');
        if ($chosen) {
            $escola = self::schoolName($chosen);
        }
        if (!$escola && $user) {
            $ids = ($user->isAdmin() || $user->isInstitutional()) ? [] : $user->schools()->pluck('cod_escola')->all();
            $escola = count($ids) === 1 ? self::schoolName((int) $ids[0]) : 'Todas as escolas da rede';
        }

        return [
            'rede' => $inst->nm_instituicao ?? null,
            'municipio' => $inst ? trim(($inst->cidade ?? '') . ($inst->ref_sigla_uf ? '/' . $inst->ref_sigla_uf : ''), '/') : null,
            'escola' => $escola,
        ];
    }

    private static function schoolName(int $id): ?string
    {
        return Cache::remember("educora.header.escola.$id", 600, fn () => DB::table('pmieducar.escola as e')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')->leftJoin('cadastro.juridica as j', 'j.idpes', '=', 'e.ref_idpes')
            ->where('e.cod_escola', $id)->value(DB::raw('coalesce(j.fantasia, p.nome)')));
    }
}
