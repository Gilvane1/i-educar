<?php

namespace App\Educora\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rede de teste COMPLETA e fictícia para o modelo de importação: escolas, equipe (com casos de
 * aniversário, duas escolas, duas funções, terceirizados e vínculo encerrado), turmas, alunos
 * (irmãos, homônimos, nome social, aniversariante), matrículas e responsáveis.
 * Todos os nomes têm "Fictício(a)"; telefones na faixa (11) 90000-xxxx; sem CPF.
 * As turmas e escolas são as JÁ cadastradas no i-Educar (a planilha não cria escola nem turma).
 */
class DemoNetwork
{
    /** @return array{rows: array, notes: array} */
    public static function build(int $year): array
    {
        $today = CarbonImmutable::now(config('app.timezone'));
        $bday = fn (int $birthYear, int $plusDays = 0) => $today->addDays($plusDays)->format('d/m') . "/{$birthYear}";

        $schools = DB::table('pmieducar.escola as e')->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')
            ->leftJoin('cadastro.juridica as j', 'j.idpes', '=', 'e.ref_idpes')->where('e.ativo', 1)->orderBy('e.cod_escola')
            ->get(['e.cod_escola', DB::raw('coalesce(j.fantasia, p.nome) as nome')]);
        $classes = DB::table('pmieducar.turma as t')->join('pmieducar.serie as s', 's.cod_serie', '=', 't.ref_ref_cod_serie')
            ->where('t.ano', $year)->where('t.ativo', 1)->orderBy('t.cod_turma')
            ->get(['t.cod_turma', 't.nm_turma', 't.ref_ref_cod_escola', 's.nm_serie']);

        // Escola principal (mais turmas) e segunda escola.
        $bySchool = $classes->groupBy('ref_ref_cod_escola')->sortByDesc(fn ($c) => $c->count());
        $mainId = (int) $bySchool->keys()->first();
        $secondId = (int) ($schools->pluck('cod_escola')->first(fn ($id) => (int) $id !== $mainId) ?? $mainId);
        $main = $schools->firstWhere('cod_escola', $mainId);
        $second = $schools->firstWhere('cod_escola', $secondId);
        $pick = function (int $school, array $hints) use ($classes) {
            foreach ($hints as $hint) {
                $found = $classes->first(fn ($c) => (int) $c->ref_ref_cod_escola === $school && str_contains(Values::key($c->nm_turma), Values::key($hint)));
                if ($found) {
                    return $found;
                }
            }

            return $classes->firstWhere('ref_ref_cod_escola', $school);
        };
        $t1 = $pick($mainId, ['1º ano (1º ano) matutino', '1º ano']);
        $t5 = $pick($mainId, ['5º ano (5º ano) matutino', '5º ano']);
        $t9 = $pick($mainId, ['9º ano (9º ano) vespertino', '9º ano']);
        $tPre = $pick($secondId, ['pre-escolar', 'pré-escolar', 'maternal']);

        $esc1 = 'ESC-01';
        $esc2 = 'ESC-02';
        $turma = fn ($t, string $code, string $esc, string $turno) => [$esc, (string) $year, $code, $t->nm_serie, $t->nm_turma, $turno];

        $rows = [
            'escolas' => [
                [$esc1, $main->nome, 'Modelópolis', ''],
                [$esc2, $second->nome, 'Modelópolis', ''],
            ],
            'profissionais' => [
                ['EDU-P01', 'Helena Duarte Fictícia', '', '12/03/1972', 'F', '', '(11) 90000-1001', '000101'],
                ['EDU-P02', 'Ana Paula Ribeiro Fictícia', 'Ana', '29/02/1988', 'F', '', '(11) 90000-1002', '000102'],
                ['EDU-P03', 'Marcos Vieira Fictício', '', '07/07/1980', 'M', '', '(11) 90000-1003', '000103'],
                ['EDU-P04', 'Juliana Castro Fictícia', 'Ju', '18/09/1990', 'F', '', '(11) 90000-1004', '000104'],
                ['EDU-P05', 'Ricardo Alves Fictício', '', '02/01/1985', 'M', '', '(11) 90000-1005', '000105'],
                ['EDU-P06', 'Fernanda Nunes Fictícia', '', '25/05/1983', 'F', '', '(11) 90000-1006', '000106'],
                ['EDU-P07', 'Paulo Mendes Fictício', '', '11/11/1978', 'M', '', '(11) 90000-1007', '000107'],
                ['EDU-P08', 'Rosa Lima Fictícia', 'Dona Rosa', $bday(1975), 'F', '', '(11) 90000-1008', ''],
                ['EDU-P09', 'José Carlos Fictício', '', '15/08/1969', 'M', '', '(11) 90000-1009', ''],
                ['EDU-P10', 'Sandra Oliveira Fictícia', '', '03/04/1992', 'F', '', '', ''],
                ['EDU-P11', 'Tiago Moraes Fictício', '', $bday(1995, 1), 'M', '', '(11) 90000-1011', ''],
                ['EDU-P12', 'Luana Prado Fictícia', '', '30/10/2003', 'F', '', '(11) 90000-1012', ''],
            ],
            'vinculos' => [
                ['EDU-P01', $esc1, 'Diretor(a) Escolar', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '40', 'integral'],
                ['EDU-P02', $esc1, 'Secretário(a) Escolar', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'matutino'],
                ['EDU-P02', $esc2, 'Secretário(a) Escolar', 'Contratado', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'vespertino'],
                ['EDU-P03', $esc1, 'Coordenador(a) Pedagógico', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '40', 'integral'],
                ['EDU-P04', $esc1, 'Professor(a)', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'matutino'],
                ['EDU-P05', $esc1, 'Professor(a)', 'Contratado', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'matutino'],
                ['EDU-P06', $esc1, 'Professor(a)', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'vespertino'],
                ['EDU-P06', $esc2, 'Professor(a)', 'Contratado', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'matutino'],
                ['EDU-P07', $esc1, 'Professor(a) de AEE', 'Efetivo', (string) $year, "01/02/{$year}", '', 'ativo', '20', 'vespertino'],
                ['EDU-P08', $esc1, 'Merendeira', 'Terceirizado', (string) $year, "01/02/{$year}", '', 'ativo', '44', 'integral'],
                ['EDU-P09', $esc1, 'Porteiro', 'Terceirizado', (string) $year, "01/02/{$year}", '', 'ativo', '44', 'integral'],
                ['EDU-P09', $esc1, 'Zelador(a)', 'Terceirizado', (string) $year, "01/02/{$year}", '', 'ativo', '4', 'noturno'],
                ['EDU-P10', $esc2, 'Auxiliar de Serviços Gerais', 'Terceirizado', (string) $year, "01/02/{$year}", "30/06/{$year}", 'encerrado', '44', 'integral'],
                ['EDU-P11', $esc2, 'Auxiliar Administrativo', 'Contratado', (string) $year, "01/03/{$year}", '', 'ativo', '30', 'matutino'],
                ['EDU-P12', $esc1, 'Técnico de Informática / Monitor de Laboratório', 'Estagiário', (string) $year, "01/03/{$year}", '', 'ativo', '20', 'vespertino'],
            ],
            'alunos' => [
                // 1º ano
                ['EDU-A01', 'Lucas Ferreira Fictício', $bday($year - 7), '', 'M', ''],
                ['EDU-A02', 'Sofia Ferreira Fictícia', $bday($year - 7), '', 'F', ''],          // gêmea do Lucas
                ['EDU-A03', 'Miguel Santos Fictício', '14/06/' . ($year - 7), '', 'M', ''],
                ['EDU-A04', 'Valentina Rocha Fictícia', '02/09/' . ($year - 7), '', 'F', ''],
                // 5º ano
                ['EDU-A05', 'Pedro Henrique Costa Fictício', '21/03/' . ($year - 11), '', 'M', ''],
                ['EDU-A06', 'Maria Eduarda Silva Fictícia', '05/12/' . ($year - 11), '', 'F', ''],
                ['EDU-A07', 'João Pedro Souza Fictício', '10/10/' . ($year - 11), '', 'M', ''],
                ['EDU-A08', 'Alice Martins Fictícia', '17/01/' . ($year - 11), 'Alice', 'F', ''],
                // 9º ano
                ['EDU-A09', 'Gabriel Lima Fictício', '08/08/' . ($year - 15), '', 'M', ''],
                ['EDU-A10', 'Laura Gomes Fictícia', '19/02/' . ($year - 15), '', 'F', ''],
                ['EDU-A11', 'Rafael Teixeira Fictício', '30/04/' . ($year - 15), '', 'M', ''],
                ['EDU-A12', 'João Pedro Souza Fictício', '22/07/' . ($year - 15), '', 'M', ''], // homônimo do A07 (outro nascimento)
                // Pré-escola (segunda escola)
                ['EDU-A13', 'Helena Ferreira Fictícia', '12/05/' . ($year - 5), '', 'F', ''],    // irmã dos gêmeos
                ['EDU-A14', 'Theo Barbosa Fictício', '27/11/' . ($year - 5), '', 'M', ''],
                ['EDU-A15', 'Cecília Ramos Fictícia', '03/03/' . ($year - 5), '', 'F', ''],
            ],
            'turmas' => [
                $turma($t1, 'T-1A', $esc1, 'Matutino'),
                $turma($t5, 'T-5A', $esc1, 'Matutino'),
                $turma($t9, 'T-9B', $esc1, 'Vespertino'),
                $turma($tPre, 'T-PRE', $esc2, 'Integral'),
            ],
            'matriculas' => [],
            'responsaveis' => [
                ['EDU-A01', 'EDU-R01', 'Patrícia Ferreira Fictícia', 'mãe', '(11) 90000-2001', '', '14/02/1988'],
                ['EDU-A01', 'EDU-R02', 'André Ferreira Fictício', 'pai', '(11) 90000-2002', '', '09/09/1986'],
                ['EDU-A02', 'EDU-R01', 'Patrícia Ferreira Fictícia', 'mãe', '(11) 90000-2001', '', '14/02/1988'],
                ['EDU-A02', 'EDU-R02', 'André Ferreira Fictício', 'pai', '(11) 90000-2002', '', '09/09/1986'],
                ['EDU-A13', 'EDU-R01', 'Patrícia Ferreira Fictícia', 'mãe', '(11) 90000-2001', '', '14/02/1988'],
                ['EDU-A03', 'EDU-R03', 'Cláudia Santos Fictícia', 'mãe', '(11) 90000-2003', '', ''],
                ['EDU-A04', 'EDU-R04', 'Roberto Rocha Fictício', 'pai', '(11) 90000-2004', '', ''],
                ['EDU-A05', 'EDU-R05', 'Vera Costa Fictícia', 'avó', '(11) 90000-2005', '', '01/06/1960'],
                ['EDU-A06', 'EDU-R06', 'Daniela Silva Fictícia', 'mãe', '(11) 90000-2006', '', ''],
                ['EDU-A07', 'EDU-R07', 'Sérgio Souza Fictício', 'pai', '(11) 90000-2007', '', ''],
                ['EDU-A08', 'EDU-R08', 'Mônica Martins Fictícia', 'mãe', '', '', ''],
                ['EDU-A09', 'EDU-R09', 'Eliane Lima Fictícia', 'mãe', '(11) 90000-2009', '', ''],
                ['EDU-A10', 'EDU-R10', 'Fábio Gomes Fictício', 'pai', '(11) 90000-2010', '', ''],
                ['EDU-A11', 'EDU-R11', 'Renata Teixeira Fictícia', 'mãe', '(11) 90000-2011', '', ''],
                ['EDU-A12', 'EDU-R12', 'Márcia Souza Fictícia', 'mãe', '(11) 90000-2012', '', ''],
                ['EDU-A14', 'EDU-R13', 'Carla Barbosa Fictícia', 'mãe', '(11) 90000-2013', '', ''],
                ['EDU-A15', 'EDU-R14', 'Jorge Ramos Fictício', 'tio', '(11) 90000-2014', '', ''],
            ],
        ];
        $mat = function (string $aluno, string $esc, string $turma, int $n) use ($year) {
            return [$aluno, $esc, (string) $year, $turma, sprintf('%d-%04d', $year, $n), 'cursando', "03/03/{$year}"];
        };
        $plan = ['T-1A' => ['EDU-A01', 'EDU-A02', 'EDU-A03', 'EDU-A04'], 'T-5A' => ['EDU-A05', 'EDU-A06', 'EDU-A07', 'EDU-A08'],
            'T-9B' => ['EDU-A09', 'EDU-A10', 'EDU-A11', 'EDU-A12'], 'T-PRE' => ['EDU-A13', 'EDU-A14', 'EDU-A15']];
        $n = 1;
        foreach ($plan as $code => $students) {
            foreach ($students as $s) {
                $rows['matriculas'][] = $mat($s, $code === 'T-PRE' ? $esc2 : $esc1, $code, $n++);
            }
        }

        $notes = [
            "Escolas: {$esc1} = {$main->nome} (i-Educar {$mainId}); {$esc2} = {$second->nome} (i-Educar {$secondId}).",
            "Turmas usadas ({$year}): {$t1->nm_turma}, {$t5->nm_turma}, {$t9->nm_turma} e {$tPre->nm_turma}.",
            'Casos de teste incluídos:',
            '- Ana Paula: mesma pessoa em DUAS escolas (dois vínculos, uma felicitação). Nasceu em 29/02.',
            "- Rosa (merendeira) e os gêmeos Lucas e Sofia fazem aniversário HOJE ({$today->format('d/m')}); Tiago, amanhã.",
            '- José Carlos: duas funções na mesma escola (porteiro e zelador) = uma pessoa, dois vínculos.',
            '- Sandra: terceirizada com vínculo ENCERRADO em 30/06 (não deve aparecer como ativa).',
            '- Fernanda: professora em duas escolas. Paulo: professor de AEE.',
            '- Dois alunos "João Pedro Souza Fictício" com nascimentos diferentes (homônimos = duas pessoas).',
            '- Patrícia é mãe de 3 alunos (gêmeos no 1º ano e Helena na pré-escola): um único cadastro de responsável.',
            '- Alice tem nome social; Mônica (mãe da Alice) está sem telefone; Jorge é tio (responsável "outro").',
            '- Telefones fictícios (11) 90000-xxxx. Importar telefone NÃO liga WhatsApp (tudo segue em simulação).',
        ];

        return ['rows' => $rows, 'notes' => $notes];
    }
}
