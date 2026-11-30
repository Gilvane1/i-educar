<?php

namespace App\Educora;

use Illuminate\Support\Facades\DB;

/** Dados para crachás da equipe e carteirinhas em lote (somente leitura do cadastro oficial). */
class Badges
{
    /** Equipe com alocação ativa na escola e no ano: pessoa, nome (social se houver), funções e matrícula. */
    public static function staff(int $schoolId, int $year): array
    {
        return DB::table('pmieducar.servidor_alocacao as a')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_cod_servidor')
            ->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'a.ref_cod_servidor')
            ->leftJoin('pmieducar.servidor_funcao as sf', 'sf.cod_servidor_funcao', '=', 'a.ref_cod_servidor_funcao')
            ->leftJoin('pmieducar.funcao as fu', 'fu.cod_funcao', '=', 'sf.ref_cod_funcao')
            ->where('a.ref_cod_escola', $schoolId)->where('a.ativo', 1)->where('a.ano', $year)
            ->groupBy('a.ref_cod_servidor', 'p.nome', 'f.nome_social')
            ->orderBy('p.nome')
            ->get([
                'a.ref_cod_servidor as person', 'p.nome', 'f.nome_social',
                DB::raw("string_agg(distinct fu.nm_funcao, ' · ') as funcoes"),
                DB::raw('max(sf.matricula) as matricula'),
            ])
            ->map(fn ($r) => (object) [
                'person' => (int) $r->person, 'nome' => $r->nome_social ?: $r->nome, 'funcoes' => $r->funcoes ?: 'Equipe escolar',
                'matricula' => $r->matricula,
            ])->all();
    }

    /** Turmas ativas da escola no ano (para impressão de carteirinhas por turma). */
    public static function classes(int $schoolId, int $year): array
    {
        return DB::table('pmieducar.turma')->where('ref_ref_cod_escola', $schoolId)->where('ano', $year)->where('ativo', 1)
            ->orderBy('nm_turma')->get(['cod_turma', 'nm_turma'])->all();
    }

    /** Alunos com enturmação ativa na turma. */
    public static function studentsOf(int $classId): array
    {
        return DB::table('pmieducar.matricula_turma as mt')
            ->join('pmieducar.matricula as m', 'm.cod_matricula', '=', 'mt.ref_cod_matricula')
            ->join('pmieducar.aluno as al', 'al.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'al.ref_idpes')
            ->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'al.ref_idpes')
            ->join('pmieducar.serie as se', 'se.cod_serie', '=', 'm.ref_ref_cod_serie')
            ->join('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
            ->where('mt.ref_cod_turma', $classId)->where('mt.ativo', 1)->where('m.ativo', 1)
            ->orderBy('p.nome')->get(['al.ref_idpes as person', 'p.nome', 'f.nome_social', 'f.data_nasc', 'm.cod_matricula', 'se.nm_serie', 't.nm_turma', 'm.ano'])
            ->map(fn ($r) => self::student($r))->all();
    }

    /** Aluno a partir da matrícula ativa (carteirinha individual). */
    public static function studentByPerson(int $personId, int $schoolId): ?object
    {
        $r = DB::table('pmieducar.matricula as m')
            ->join('pmieducar.aluno as al', 'al.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'al.ref_idpes')
            ->leftJoin('cadastro.fisica as f', 'f.idpes', '=', 'al.ref_idpes')
            ->join('pmieducar.serie as se', 'se.cod_serie', '=', 'm.ref_ref_cod_serie')
            ->join('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->join('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
            ->where('al.ref_idpes', $personId)->where('m.ref_ref_cod_escola', $schoolId)->where('m.ativo', 1)
            ->orderByDesc('m.ano')->first(['al.ref_idpes as person', 'p.nome', 'f.nome_social', 'f.data_nasc', 'm.cod_matricula', 'se.nm_serie', 't.nm_turma', 'm.ano']);

        return $r ? self::student($r) : null;
    }

    private static function student(object $r): object
    {
        return (object) ['person' => (int) $r->person, 'nome' => $r->nome_social ?: $r->nome,
            'nascimento' => $r->data_nasc ? date('d/m/Y', strtotime($r->data_nasc)) : null, 'matricula' => (string) $r->cod_matricula,
            'etapa' => $r->nm_serie, 'turma' => $r->nm_turma, 'ano' => (int) $r->ano];
    }

    /** Logo da Educora embutida (data:) para as páginas de impressão. */
    public static function logo(bool $light = false): string
    {
        $file = base_path('ieducar/intranet/imagens/' . ($light ? 'educora-logo-clara.png' : 'educora-logo.png'));

        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($file));
    }
}
