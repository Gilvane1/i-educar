<?php

namespace App\Educora\Secretaria;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Dados vindos do i-Educar. Nada é inventado: o que faltar volta vazio e vira pendência. */
class Sources
{
    public const SITUATIONS = [
        1 => 'Aprovado', 2 => 'Reprovado', 3 => 'Cursando', 4 => 'Transferido', 5 => 'Reclassificado', 6 => 'Abandono',
        7 => 'Em exame', 12 => 'Aprovado com dependência', 13 => 'Aprovado pelo conselho', 14 => 'Reprovado por faltas', 15 => 'Falecido',
    ];

    /** Dados do aluno pela matrícula (escola, turma e ano vêm dela). */
    public static function student(int $registrationId): ?array
    {
        $r = DB::table('pmieducar.matricula as m')
            ->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_idpes')
            ->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->leftJoin('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->leftJoin('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
            ->leftJoin('pmieducar.turma_turno as tt', 'tt.id', '=', 't.turma_turno_id')
            ->leftJoin('pmieducar.serie as s', 's.cod_serie', '=', 'm.ref_ref_cod_serie')
            ->leftJoin('pmieducar.curso as c', 'c.cod_curso', '=', 'm.ref_cod_curso')
            ->leftJoin('cadastro.pessoa as pm', 'pm.idpes', '=', 'f.idpes_mae')
            ->leftJoin('cadastro.pessoa as pp', 'pp.idpes', '=', 'f.idpes_pai')
            ->leftJoin('cadastro.pessoa as pr', 'pr.idpes', '=', 'f.idpes_responsavel')
            ->where('m.cod_matricula', $registrationId)->where('m.ativo', 1)
            ->first([
                'm.cod_matricula', 'm.ano', 'm.aprovado', 'm.data_matricula', 'm.ref_ref_cod_escola as school_id', 'a.cod_aluno', 'a.ref_idpes',
                'p.nome', 'f.nome_social', 'f.data_nasc', 't.nm_turma', 'tt.nome as turno', 's.nm_serie', 'c.nm_curso',
                'pm.nome as mae', 'pp.nome as pai', 'pr.nome as responsavel',
            ]);
        if (!$r) {
            return null;
        }
        $fmt = fn ($d) => $d ? date('d/m/Y', strtotime($d)) : null;

        return [
            'school_id' => (int) $r->school_id,
            'person_id' => (int) $r->ref_idpes,
            'nome_aluno' => trim((string) ($r->nome_social ?: $r->nome)),
            'data_nascimento' => $fmt($r->data_nasc),
            'codigo_aluno' => (string) $r->cod_aluno,
            'matricula' => (string) $r->cod_matricula,
            'turma' => $r->nm_turma ? trim($r->nm_turma) : null,
            'serie' => $r->nm_serie ? trim($r->nm_serie) : null,
            'curso' => $r->nm_curso ? trim($r->nm_curso) : null,
            'turno' => $r->turno ? trim($r->turno) : null,
            'ano_letivo' => (string) $r->ano,
            'situacao_matricula' => self::SITUATIONS[(int) $r->aprovado] ?? null,
            'data_matricula' => $fmt($r->data_matricula),
            'nome_responsavel' => trim((string) ($r->responsavel ?: ($r->mae ?: $r->pai))) ?: null,
        ];
    }

    /** Onde corrigir cada dado do aluno que estiver faltando. */
    public const FIX_HINTS = [
        'turma' => 'enturme o aluno em Escola > Movimentações > Matrícula (enturmação)',
        'turno' => 'informe o turno da turma em Escola > Cadastros > Turmas',
        'data_nascimento' => 'complete o cadastro em Pessoas > Pessoa física',
        'nome_responsavel' => 'informe mãe, pai ou responsável no cadastro do aluno',
        'serie' => 'confira a série da matrícula',
    ];

    /**
     * Frequência consolidada do período: só existe se houver lançamentos de faltas do i-Educar
     * para a matrícula. Sem eles, devolve null (a declaração é recusada, nunca estimada).
     */
    public static function consolidatedAttendance(int $registrationId): ?string
    {
        $absence = DB::table('modules.falta_aluno as fa')->join('modules.falta_geral as fg', 'fg.falta_aluno_id', '=', 'fa.id')
            ->where('fa.matricula_id', $registrationId)->selectRaw('count(*) as etapas, coalesce(sum(fg.quantidade), 0) as faltas')->first();
        if (!$absence || (int) $absence->etapas === 0) {
            return null;
        }
        $days = (int) DB::table('pmieducar.matricula as m')->join('pmieducar.serie as s', 's.cod_serie', '=', 'm.ref_ref_cod_serie')
            ->where('m.cod_matricula', $registrationId)->value('s.dias_letivos');
        if ($days <= 0) {
            return null;
        }

        return number_format(max(0, 100 * ($days - (int) $absence->faltas) / $days), 1, ',', '') . '%';
    }

    /** Busca de alunos com matrícula ativa nas escolas permitidas. */
    public static function searchStudents(string $term, array $schoolIds, int $limit = 20): array
    {
        if ($schoolIds === [] || mb_strlen(trim($term)) < 2) {
            return [];
        }
        $q = DB::table('pmieducar.matricula as m')
            ->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_idpes')
            ->leftJoin('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->leftJoin('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
            ->where('m.ativo', 1)->whereIn('m.ref_ref_cod_escola', $schoolIds);
        $digits = preg_replace('/\D/', '', $term);
        if ($digits !== '' && $digits === trim($term)) {
            $q->where(fn ($w) => $w->where('m.cod_matricula', (int) $digits)->orWhere('a.cod_aluno', (int) $digits));
        } else {
            $q->where('p.slug', 'ilike', '%' . mb_strtolower(Str::slug($term, ' ')) . '%');
        }

        return $q->orderByDesc('m.ano')->orderBy('p.nome')->limit($limit)
            ->get(['m.cod_matricula', 'm.ano', 'm.ref_ref_cod_escola as school_id', 'p.nome', 't.nm_turma'])->all();
    }
}
