<?php

namespace App\Educora\Birthdays;

use App\Educora\WhatsApp\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Quem trabalha na rede e quem faz aniversário. Fonte: servidor_alocacao (vínculo),
 * servidor_funcao/funcao (função), funcionario_vinculo (categoria), cadastro.pessoa/fisica
 * (nome, nome social, nascimento) e cadastro.fone_pessoa (celular). Preferências Educora.
 *
 * Vínculo ativo na data D: ativo = 1, admissão <= D (ou vazia), saída >= D (ou vazia) e
 * ano letivo vazio ou >= ano(D) - 1 (lotações antigas, nunca encerradas, não contam).
 */
class Directory
{
    public function __construct(private int $institutionId, private string $feb29Rule = 'feb28')
    {
    }

    /** Vínculos ativos na data, nas escolas informadas. */
    public function activeBonds(CarbonImmutable $date, array $schoolIds, ?int $roleId = null): array
    {
        if ($schoolIds === []) {
            return [];
        }

        return DB::table('pmieducar.servidor_alocacao as a')
            ->leftJoin('pmieducar.servidor_funcao as sf', 'sf.cod_servidor_funcao', '=', 'a.ref_cod_servidor_funcao')
            ->leftJoin('pmieducar.funcao as f', 'f.cod_funcao', '=', 'sf.ref_cod_funcao')
            ->leftJoin('portal.funcionario_vinculo as v', 'v.cod_funcionario_vinculo', '=', 'a.ref_cod_funcionario_vinculo')
            ->where('a.ativo', 1)
            ->where('a.ref_ref_cod_instituicao', $this->institutionId)
            ->whereIn('a.ref_cod_escola', $schoolIds)
            ->where(fn ($q) => $q->whereNull('a.data_admissao')->orWhere('a.data_admissao', '<=', $date->toDateString()))
            ->where(fn ($q) => $q->whereNull('a.data_saida')->orWhere('a.data_saida', '>=', $date->toDateString()))
            ->where(fn ($q) => $q->whereNull('a.ano')->orWhere('a.ano', '>=', $date->year - 1))
            ->when($roleId, fn ($q) => $q->where('sf.ref_cod_funcao', $roleId))
            ->get(['a.ref_cod_servidor as person_id', 'a.ref_cod_escola as school_id', 'f.nm_funcao as role', 'f.cod_funcao as role_id', 'v.nm_vinculo as category'])
            ->all();
    }

    /** Dados pessoais das pessoas informadas (com preferências e celular). */
    public function people(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }
        $rows = DB::table('cadastro.pessoa as p')
            ->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->leftJoin('educora_person_preferences as pref', fn ($j) => $j->on('pref.person_id', '=', 'p.idpes')->where('pref.institution_id', $this->institutionId))
            ->whereIn('p.idpes', $personIds)
            ->get(['p.idpes', 'p.nome', 'f.nome_social', 'f.data_nasc', 'pref.show_in_birthday_list', 'pref.receive_birthday_whatsapp']);
        $phones = DB::table('cadastro.fone_pessoa')->whereIn('idpes', $personIds)->where('tipo', 3)->get(['idpes', 'ddd', 'fone'])->keyBy('idpes');

        $out = [];
        foreach ($rows as $r) {
            $phone = $phones[$r->idpes] ?? null;
            $out[(int) $r->idpes] = (object) [
                'id' => (int) $r->idpes,
                'name' => trim($r->nome),
                'preferred_name' => trim((string) ($r->nome_social ?: $r->nome)),
                'birth' => $r->data_nasc,
                'show_in_list' => $r->show_in_birthday_list === null ? true : (bool) $r->show_in_birthday_list,
                'receive_whatsapp' => (bool) $r->receive_birthday_whatsapp,
                'phone' => $phone ? Phone::normalize(['ddd' => $phone->ddd, 'numero' => $phone->fone]) : null,
            ];
        }

        return $out;
    }

    /** O aniversário (dia/mês) da pessoa cai nesta data? Inclui a regra de 29/02. */
    public function isBirthday(?string $birth, CarbonImmutable $date): bool
    {
        if (!$birth) {
            return false;
        }
        [, $m, $d] = array_map('intval', explode('-', substr($birth, 0, 10)));
        if ($m === $date->month && $d === $date->day) {
            return true;
        }
        if ($m === 2 && $d === 29 && !$date->isLeapYear()) {
            return ($this->feb29Rule === 'feb28' && $date->month === 2 && $date->day === 28)
                || ($this->feb29Rule === 'mar1' && $date->month === 3 && $date->day === 1);
        }

        return false;
    }

    /**
     * Aniversariantes entre $from e $to (inclusive), agrupados por pessoa + escola:
     * a mesma pessoa com duas funções na mesma escola aparece uma vez, com as duas funções.
     *
     * @return array<int, object> ordenados por data
     */
    public function birthdays(CarbonImmutable $from, CarbonImmutable $to, array $schoolIds, ?int $roleId = null, bool $respectPreference = true, ?CarbonImmutable $activeOn = null): array
    {
        $bonds = $this->activeBonds($activeOn ?? $from, $schoolIds, $roleId);
        $people = $this->people(array_values(array_unique(array_map(fn ($b) => (int) $b->person_id, $bonds))));
        $entries = [];

        foreach ($bonds as $bond) {
            $person = $people[(int) $bond->person_id] ?? null;
            if (!$person || !$person->birth || ($respectPreference && !$person->show_in_list)) {
                continue;
            }
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                if (!$this->isBirthday($person->birth, $day)) {
                    continue;
                }
                $key = $person->id . '-' . $bond->school_id . '-' . $day->toDateString();
                $entries[$key] ??= (object) [
                    'person' => $person, 'school_id' => (int) $bond->school_id, 'date' => $day,
                    'roles' => [], 'categories' => [],
                ];
                if ($bond->role && !in_array($bond->role, $entries[$key]->roles, true)) {
                    $entries[$key]->roles[] = $bond->role;
                }
                if ($bond->category && !in_array($bond->category, $entries[$key]->categories, true)) {
                    $entries[$key]->categories[] = $bond->category;
                }
            }
        }
        usort($entries, fn ($a, $b) => [$a->date->format('md'), $a->person->preferred_name] <=> [$b->date->format('md'), $b->person->preferred_name]);

        return array_values($entries);
    }

    /** Pendências cadastrais da equipe ativa (área restrita). */
    public function pending(CarbonImmutable $date, array $schoolIds): array
    {
        $bonds = $this->activeBonds($date, $schoolIds);
        $people = $this->people(array_values(array_unique(array_map(fn ($b) => (int) $b->person_id, $bonds))));
        $out = [];
        foreach ($bonds as $bond) {
            $p = $people[(int) $bond->person_id] ?? null;
            if (!$p) {
                continue;
            }
            $issues = [];
            if (!$p->birth) {
                $issues[] = 'sem data de nascimento';
            }
            if (!$p->phone) {
                $issues[] = 'sem celular válido';
            }
            if ($issues) {
                $out[$p->id . '-' . $bond->school_id] ??= (object) ['person' => $p, 'school_id' => (int) $bond->school_id, 'issues' => $issues];
            }
        }

        return array_values($out);
    }
}
