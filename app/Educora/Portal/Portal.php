<?php

namespace App\Educora\Portal;

use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Entrada única da Educora (modelo: entrar -> escolher perfil -> lista de escolas -> ABRIR).
 * Identifica pelas credenciais se a pessoa é COLABORADOR (usuário do i-Educar = Gestão) e/ou PROFESSOR
 * (usuário do i-Diário com turmas). A senha é conferida no sistema dono dela; nada é guardado.
 */
class Portal
{
    /**
     * @return array{nome: ?string, gestao: ?User, gestao_escolas: int[], diario_token: ?string, diario_escolas: int[]}
     */
    public static function identify(string $login, string $password): array
    {
        $out = ['nome' => null, 'gestao' => null, 'gestao_escolas' => [], 'diario_token' => null, 'diario_escolas' => []];

        // Gestão (i-Educar): matrícula + senha, conta ativa.
        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['login' => $login]);
        if ($user instanceof User && $provider->validateCredentials($user, ['password' => $password]) && $user->isActive() && !$user->isExpired()) {
            $schools = ($user->isAdmin() || $user->isInstitutional())
                ? DB::table('pmieducar.escola')->where('ativo', 1)->pluck('cod_escola')->all()
                : $user->schools()->pluck('cod_escola')->all();
            if ($schools || $user->isAdmin()) {
                $out['gestao'] = $user;
                $out['gestao_escolas'] = array_map('intval', $schools);
                $out['nome'] = $user->name;
            }
        }

        // Diário (i-Diário): usuário, e-mail ou CPF + senha, conferidos pelo próprio diário.
        $diario = self::checkDiario($login, $password);
        if ($diario && ($diario['ok'] ?? false) && ($diario['professor'] ?? false) && !empty($diario['escolas'])) {
            $out['diario_token'] = (string) $diario['token'];
            $out['diario_escolas'] = array_map('intval', (array) $diario['escolas']);
            $out['nome'] ??= $diario['nome'] ?? null;
        }

        return $out;
    }

    /** Cartões das escolas: nome, telefone, e-mail e endereço (cadastro da escola no i-Educar). */
    public static function schoolCards(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return DB::table('pmieducar.escola as e')->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')
            ->leftJoin('cadastro.juridica as j', 'j.idpes', '=', 'e.ref_idpes')
            ->whereIn('e.cod_escola', $ids)->where('e.ativo', 1)
            ->orderBy(DB::raw('coalesce(j.fantasia, p.nome)'))
            ->get([
                'e.cod_escola as id', DB::raw('coalesce(j.fantasia, p.nome) as nome'), 'p.email',
                DB::raw("(select '(' || f.ddd || ') ' || f.fone from cadastro.fone_pessoa f where f.idpes = e.ref_idpes and f.fone is not null order by f.tipo limit 1) as telefone"),
                DB::raw("(select concat_ws(', ', a.address, nullif(a.number, ''), nullif(a.neighborhood, ''), a.city) from person_has_place ph join addresses a on a.id = ph.place_id where ph.person_id = e.ref_idpes order by ph.type limit 1) as endereco"),
            ])->all();
    }

    private static function checkDiario(string $login, string $password): ?array
    {
        $cfg = config('educora.portal');
        if (empty($cfg['secret'])) {
            return null;
        }
        $ts = time();
        $sig = hash_hmac('sha256', implode('|', [$login, $ts]), $cfg['secret']);
        try {
            $resp = Http::timeout(8)->acceptJson()->withHeaders(['Host' => $cfg['idiario_host']])
                ->post(rtrim($cfg['idiario_internal_url'], '/') . '/educora/portal/verificar',
                    ['credentials' => $login, 'password' => $password, 'ts' => $ts, 'sig' => $sig]);

            return $resp->successful() ? (array) $resp->json() : null;
        } catch (\Throwable $e) {
            Log::warning('educora.portal.diario_indisponivel', ['erro' => class_basename($e)]);

            return null;
        }
    }

    /** Endereço que leva o navegador ao diário já autenticado, na escola escolhida (código de uso único). */
    public static function diarioUrl(string $token, int $schoolId): string
    {
        return rtrim(config('educora.portal.idiario_public_url'), '/') . '/educora/portal/entrar?' . http_build_query(['token' => $token, 'escola' => $schoolId]);
    }
}
