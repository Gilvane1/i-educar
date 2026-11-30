<?php

namespace App\Educora\Demo;

use App\Educora\Import\Context;
use App\Educora\Photos;
use App\Educora\Portaria\Cards;
use App\Educora\Portaria\Gate;
use App\Educora\Prontuario\Cases;
use App\Educora\Secretaria\Documents;
use App\Models\DocumentAbsenceReason;
use App\Models\LegacyIndividual;
use App\Models\LegacyIndividualPicture;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Preenche a plataforma com dados de TESTE (fictícios) a partir da rede importada pela planilha
 * "dados-teste-educora-completo.xlsx" (origem "dados-teste-educora"). Idempotente: rodar de novo não duplica.
 * Usa os serviços da Educora (carteirinha, portaria, apuração, secretaria) — WhatsApp segue em simulação.
 */
class Populate
{
    private const SOURCE = 'dados-teste-educora';

    private Context $ctx;

    private int $uid;

    private array $log = [];

    public function __construct(private User $user)
    {
        $this->ctx = new Context($user);
        $this->uid = (int) $user->getKey();
    }

    public function run(): array
    {
        if (config('educora.whatsapp.mode') !== 'simulation') {
            throw new \RuntimeException('Por segurança, o preenchimento de teste só roda com EDUCORA_WHATSAPP_MODE=simulation.');
        }
        $this->cpfReason();
        $this->teachers();
        $this->history();
        $this->gate();
        $this->records();
        $this->secretary();
        $this->avatars();

        return $this->log;
    }

    // ------------------------------------------------------------------ apoio

    private function person(string $code): ?int
    {
        return DB::table('educora_external_ids')->where('source_system', self::SOURCE)->where('external_id', $code)
            ->where('record_type', 'like', 'pessoa_%')->value('internal_id');
    }

    private function registration(string $studentCode): ?object
    {
        $person = $this->person($studentCode);

        return $person ? DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->where('a.ref_idpes', $person)->where('m.ativo', 1)->where('m.aprovado', 3)
            ->first(['m.cod_matricula', 'm.ref_ref_cod_escola as school', 'mt.ref_cod_turma as turma', 'a.cod_aluno', 'a.ref_idpes as person']) : null;
    }

    private function note(string $text): void
    {
        $this->log[] = $text;
    }

    // ------------------------------------------------------------------ 6. fotos ilustradas (avatares, não são rostos reais)

    private function avatars(): void
    {
        $codes = array_merge(array_map(fn ($i) => sprintf('EDU-P%02d', $i), range(1, 12)), array_map(fn ($i) => sprintf('EDU-A%02d', $i), range(1, 15)));
        $made = 0;
        foreach ($codes as $code) {
            $person = $this->person($code);
            if (!$person || LegacyIndividualPicture::query()->whereKey($person)->exists()) {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'avatar') . '.png';
            $this->drawAvatar($tmp, $person, str_starts_with($code, 'EDU-A'));
            Photos::save($person, $tmp);
            @unlink($tmp);
            $made++;
        }
        $this->note("Fotos: {$made} avatar(es) ilustrado(s) para as pessoas fictícias (troque por fotos reais com autorização).");
    }

    /** Ilustração simples (formas geométricas) 240x300, cores determinadas pela pessoa. */
    private function drawAvatar(string $file, int $seed, bool $child): void
    {
        $im = imagecreatetruecolor(240, 300);
        $pick = fn (array $list) => $list[$seed % count($list)];
        $color = fn (array $rgb) => imagecolorallocate($im, ...$rgb);
        $bg = $pick([[214, 238, 235], [225, 236, 250], [250, 236, 222], [236, 228, 248], [232, 244, 222], [250, 228, 232]]);
        $skin = $pick([[241, 200, 170], [224, 172, 135], [198, 140, 101], [160, 105, 72], [120, 78, 52], [234, 190, 160]]);
        $hair = [[40, 30, 25], [92, 58, 33], [150, 100, 50], [20, 20, 20], [180, 130, 70], [60, 40, 30]][intdiv($seed, 3) % 6];
        $shirt = [[5, 61, 73], [27, 179, 164], [14, 128, 116], [70, 90, 160], [200, 90, 60], [120, 70, 140]][intdiv($seed, 7) % 6];
        imagefill($im, 0, 0, $color($bg));
        $headW = $child ? 120 : 112;
        $headY = $child ? 128 : 118;
        imagefilledellipse($im, 120, 300, 230, 170, $color($shirt));             // ombros
        imagefilledrectangle($im, 104, 170, 136, 230, $color($skin));              // pescoço
        imagefilledellipse($im, 120, $headY - 30, $headW + 18, 100, $color($hair)); // cabelo (topo)
        if ($seed % 2 === 0) {                                                     // cabelo longo
            imagefilledrectangle($im, 120 - intdiv($headW, 2) - 8, $headY - 30, 120 + intdiv($headW, 2) + 8, $headY + 50, $color($hair));
        }
        imagefilledellipse($im, 120, $headY, $headW, 136, $color($skin));          // rosto
        $dark = $color([45, 35, 30]);
        imagefilledellipse($im, 98, $headY - 6, 12, 14, $dark);                    // olhos
        imagefilledellipse($im, 142, $headY - 6, 12, 14, $dark);
        imagesetthickness($im, 4);
        imagearc($im, 120, $headY + 22, 46, 30, 20, 160, $color([170, 70, 70]));  // sorriso
        imagepng($im, $file);
        imagedestroy($im);
    }

    // ------------------------------------------------------------------ 0. CPF: justificativa nas pessoas fictícias

    /**
     * As pessoas de teste não têm CPF (para não usar número de pessoa real). Registra o motivo
     * "Dados fictícios de demonstração" para o i-Educar não pedir o CPF na demonstração.
     * Só pessoas com "Fictício(a)" no nome, sem CPF e sem motivo informado.
     */
    private function cpfReason(): void
    {
        $reason = DocumentAbsenceReason::query()->firstOrCreate(
            ['name' => 'Dados fictícios de demonstração'], ['requires_observation' => false, 'from_system' => false]);
        $ids = DB::table('cadastro.pessoa as p')->join('cadastro.fisica as f', 'f.idpes', '=', 'p.idpes')
            ->where(fn ($q) => $q->where('p.nome', 'ilike', '%fictíci%')->orWhere('p.nome', 'ilike', '%ficticio%')->orWhere('p.nome', 'ilike', '%ficticia%'))
            ->whereNull('f.cpf')->where(fn ($q) => $q->whereNull('f.document_absence_reason_id')
            ->orWhereIn('f.document_absence_reason_id', DocumentAbsenceReason::withTrashed()->where('from_system', true)->pluck('id')))
            ->pluck('p.idpes');
        foreach ($ids as $id) {
            $individual = LegacyIndividual::query()->find($id);
            $individual->document_absence_reason_id = $reason->getKey();
            $individual->document_absence_observation = null;
            $individual->save();
        }
        $this->note('CPF: ' . count($ids) . ' pessoa(s) fictícia(s) com o motivo "Dados fictícios de demonstração".');
    }

    // ------------------------------------------------------------------ 1. professores nas turmas

    private function teachers(): void
    {
        // professor => [código de aluno de referência da turma, vínculo (1 concursado, 2 contratado)]
        $plan = ['EDU-P04' => ['EDU-A01', 1], 'EDU-P05' => ['EDU-A05', 2], 'EDU-P06' => ['EDU-A09', 1], 'EDU-P07' => ['EDU-A09', 1]];
        $plan['EDU-P06b'] = ['EDU-A13', 2];
        $made = 0;
        foreach ($plan as $code => [$studentCode, $bond]) {
            $teacher = $this->person(rtrim($code, 'b'));
            $reg = $this->registration($studentCode);
            if (!$teacher || !$reg) {
                continue;
            }
            $turma = DB::table('pmieducar.turma')->where('cod_turma', $reg->turma)->first(['cod_turma', 'ano', 'ref_ref_cod_escola', 'ref_ref_cod_serie', 'turma_turno_id']);
            $ptId = DB::table('modules.professor_turma')->where('turma_id', $turma->cod_turma)->where('servidor_id', $teacher)->value('id');
            if (!$ptId) {
                $ptId = DB::table('modules.professor_turma')->insertGetId([
                    'ano' => $turma->ano, 'instituicao_id' => $this->ctx->institutionId, 'turma_id' => $turma->cod_turma, 'servidor_id' => $teacher,
                    'funcao_exercida' => 1, 'tipo_vinculo' => $bond, 'permite_lancar_faltas_componente' => 0, 'turno_id' => $turma->turma_turno_id,
                    'data_inicial' => "{$turma->ano}-02-15", 'updated_at' => now(),
                ]);
                $made++;
            }
            $components = DB::table('pmieducar.escola_serie_disciplina')->where('ref_ref_cod_escola', $turma->ref_ref_cod_escola)
                ->where('ref_ref_cod_serie', $turma->ref_ref_cod_serie)->where('ativo', 1)->pluck('ref_cod_disciplina');
            foreach ($components as $c) {
                $exists = DB::table('modules.professor_turma_disciplina')->where('professor_turma_id', $ptId)->where('componente_curricular_id', $c)->exists();
                if (!$exists) {
                    DB::table('modules.professor_turma_disciplina')->insert(['professor_turma_id' => $ptId, 'componente_curricular_id' => $c]);
                }
            }
        }
        $this->note("Professores ligados às turmas: {$made} novo(s) (Juliana 1º ano, Ricardo 5º ano, Fernanda 9º ano e pré-escola, Paulo 9º ano).");
    }

    // ------------------------------------------------------------------ 2. histórico escolar (5º ano: 1º ao 4º ano)

    private function history(): void
    {
        $disciplines = [['Língua Portuguesa', 800], ['Matemática', 800], ['Ciências', 160], ['História', 160], ['Geografia', 160], ['Arte', 80], ['Educação Física', 80]];
        $made = 0;
        foreach (['EDU-A05', 'EDU-A06', 'EDU-A07', 'EDU-A08'] as $i => $code) {
            $reg = $this->registration($code);
            if (!$reg || DB::table('pmieducar.historico_escolar')->where('ref_cod_aluno', $reg->cod_aluno)->exists()) {
                continue;
            }
            $schoolName = DB::table('pmieducar.escola as e')->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')->where('e.cod_escola', $reg->school)->value('p.nome');
            for ($serie = 1; $serie <= 4; $serie++) {
                $year = 2021 + $serie; // 2022..2025
                $histId = DB::table('pmieducar.historico_escolar')->insertGetId([
                    'ref_cod_aluno' => $reg->cod_aluno, 'sequencial' => $serie, 'ref_usuario_cad' => $this->uid, 'ano' => $year,
                    'escola' => $schoolName, 'escola_cidade' => 'Modelópolis', 'escola_uf' => 'SP', 'nm_serie' => "{$serie}º ano",
                    'carga_horaria' => 800, 'dias_letivos' => 200, 'frequencia' => 95 - $i, 'aprovado' => 1, 'ativo' => 1,
                    'ref_cod_instituicao' => $this->ctx->institutionId, 'ref_cod_escola' => $reg->school, 'nm_curso' => 'Ensino Fundamental', 'data_cadastro' => now(), 'origem' => 1, 'extra_curricular' => 0,
                ]);
                foreach ($disciplines as $k => [$name, $hours]) {
                    $grade = number_format(min(10, 6.5 + (($serie + $k + $i) % 7) * 0.5), 1, ',', '');
                    DB::table('pmieducar.historico_disciplinas')->insert([
                        'sequencial' => $k + 1, 'ref_ref_cod_aluno' => $reg->cod_aluno, 'ref_sequencial' => $serie, 'nm_disciplina' => $name,
                        'nota' => $grade, 'faltas' => ($k + $serie + $i) % 4, 'carga_horaria_disciplina' => intdiv($hours, 4), 'tipo_base' => 1,
                        'ordenamento' => $k + 1, 'historico_escolar_id' => $histId,
                    ]);
                }
                $made++;
            }
        }
        $this->note("Histórico escolar: {$made} ano(s) lançado(s) (1º ao 4º ano de Pedro Henrique, Maria Eduarda, João Pedro e Alice).");
    }

    // ------------------------------------------------------------------ 3. portaria

    private function gate(): void
    {
        $tz = 'America/Sao_Paulo';
        $schools = [];
        $cards = 0;
        $people = 0;
        foreach (['EDU-A01', 'EDU-A02', 'EDU-A03', 'EDU-A04', 'EDU-A05', 'EDU-A06', 'EDU-A07', 'EDU-A08', 'EDU-A09', 'EDU-A10', 'EDU-A11', 'EDU-A12', 'EDU-A13', 'EDU-A14', 'EDU-A15'] as $code) {
            $reg = $this->registration($code);
            if (!$reg) {
                continue;
            }
            $schools[$reg->school] = true;
            if (!DB::table('educora_student_cards')->where('student_person_id', $reg->person)->where('status', 'active')->exists()) {
                Cards::issue($this->ctx->institutionId, (int) $reg->person, $this->uid, 'primeira via');
                $cards++;
            }
            if (DB::table('educora_pickup_people')->where('student_person_id', $reg->person)->exists()) {
                continue;
            }
            // Responsáveis do cadastro recebem aviso; mãe/pai podem retirar; vizinha como emergência.
            $f = DB::table('cadastro.fisica')->where('idpes', $reg->person)->first(['idpes_mae', 'idpes_pai', 'idpes_responsavel']);
            foreach (['mae' => 'mãe', 'pai' => 'pai', 'responsavel' => 'responsável'] as $col => $rel) {
                $pid = $f->{'idpes_' . $col} ?? null;
                if (!$pid) {
                    continue;
                }
                $name = DB::table('cadastro.pessoa')->where('idpes', $pid)->value('nome');
                $phone = DB::table('cadastro.fone_pessoa')->where('idpes', $pid)->whereNotNull('fone')->orderBy('tipo')->first(['ddd', 'fone']);
                $base = ['institution_id' => $this->ctx->institutionId, 'student_person_id' => $reg->person, 'name' => $name, 'relation' => $rel,
                    'created_by' => $this->uid, 'created_at' => now(), 'updated_at' => now(), 'restricted' => false, 'active' => true];
                if ($phone) {
                    DB::table('educora_pickup_people')->insert($base + ['kind' => 'aviso', 'phone' => '55' . $phone->ddd . $phone->fone]);
                    $people++;
                }
                DB::table('educora_pickup_people')->insert($base + ['kind' => 'retirada', 'document_hint' => (string) (1000 + $pid % 9000)]);
                $people++;
            }
            DB::table('educora_pickup_people')->insert(['institution_id' => $this->ctx->institutionId, 'student_person_id' => $reg->person,
                'kind' => 'emergencia', 'name' => 'Vizinha Fictícia', 'relation' => 'vizinha', 'phone' => '5511900003000', 'restricted' => false, 'active' => true,
                'created_by' => $this->uid, 'created_at' => now(), 'updated_at' => now()]);
            $people++;
            if (in_array($code, ['EDU-A09', 'EDU-A10', 'EDU-A11'], true)) { // 9º ano: autorização para sair sozinho
                DB::table('educora_pickup_people')->insert(['institution_id' => $this->ctx->institutionId, 'student_person_id' => $reg->person,
                    'kind' => 'sozinho', 'name' => null, 'relation' => null, 'restricted' => false, 'active' => true,
                    'valid_from' => now()->startOfYear()->toDateString(), 'valid_until' => now()->endOfYear()->toDateString(),
                    'created_by' => $this->uid, 'created_at' => now(), 'updated_at' => now()]);
                $people++;
            }
        }
        foreach (array_keys($schools) as $school) {
            DB::table('educora_gate_settings')->updateOrInsert(['school_id' => $school],
                ['institution_id' => $this->ctx->institutionId, 'notify_entry' => true, 'notify_exit' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Movimentações do dia letivo anterior (dia inteiro) e entradas de hoje que já passaram.
        $gate = new Gate($this->ctx, $this->uid);
        $now = CarbonImmutable::now($tz);
        $prev = $now->subDay();
        while ($prev->isWeekend()) {
            $prev = $prev->subDay();
        }
        $events = 0;
        $at = fn (CarbonImmutable $day, string $hm) => CarbonImmutable::parse($day->format('Y-m-d') . ' ' . $hm, $tz);
        foreach (['EDU-A01' => '07:05', 'EDU-A02' => '07:05', 'EDU-A03' => '07:12', 'EDU-A04' => '07:20', 'EDU-A05' => '07:02', 'EDU-A06' => '07:09',
            'EDU-A09' => '12:55', 'EDU-A10' => '13:01', 'EDU-A13' => '07:30', 'EDU-A14' => '07:41'] as $code => $hm) {
            $reg = $this->registration($code);
            if (!$reg || DB::table('educora_gate_events')->where('student_person_id', $reg->person)->exists()) {
                continue;
            }
            $vesp = $hm >= '12:00';
            $gate->record((int) $reg->school, (int) $reg->person, 'entrada', 'qr', [], $at($prev, $hm), "demo-e-{$code}");
            $retirada = DB::table('educora_pickup_people')->where('student_person_id', $reg->person)->where('kind', 'retirada')->value('id');
            $alone = DB::table('educora_pickup_people')->where('student_person_id', $reg->person)->where('kind', 'sozinho')->exists();
            $release = $alone ? ['modo' => 'sozinho'] : ['modo' => 'pessoa', 'pickup_id' => $retirada];
            if ($retirada || $alone) {
                $gate->record((int) $reg->school, (int) $reg->person, 'saida', 'qr', $release, $at($prev, $vesp ? '17:35' : '11:52'), "demo-s-{$code}");
                $events++;
            }
            $events++;
            $todayAt = $at($now, $hm);
            if ($todayAt->lessThan($now)) {
                $gate->record((int) $reg->school, (int) $reg->person, 'entrada', 'qr', [], $todayAt, "demo-h-{$code}");
                $events++;
            }
        }
        $attempts = 0;
        $reg = $this->registration('EDU-A03');
        if ($reg && !DB::table('educora_gate_attempts')->where('student_person_id', $reg->person)->exists()) {
            $gate->attempt((int) $reg->school, (int) $reg->person, 'Pessoa não cadastrada (fictícia)', 'Não consta como autorizada a retirar');
            $attempts = 1;
        }
        Gate::deliverPending(null, true); // simulação: registra os avisos como simulados
        $this->note("Portaria: {$cards} carteirinha(s), {$people} contato(s)/autorização(ões), {$events} movimentação(ões), {$attempts} tentativa(s) barrada(s).");
    }

    // ------------------------------------------------------------------ 4. prontuário e apuração

    private function records(): void
    {
        $notes = [
            ['EDU-A03', 'estrategia', 'Apoio de leitura', 'Sentar próximo ao quadro; leitura compartilhada com a dupla.', 'Juliana (professora)'],
            ['EDU-A08', 'atendimento', 'Conversa com a família', 'Família informou mudança de rotina; acompanhar frequência no bimestre.', 'Coordenação'],
            ['EDU-A11', 'pei', 'Plano de atendimento (AEE)', 'Atendimento no contraturno às terças; material ampliado.', 'Paulo (AEE)'],
            ['EDU-A06', 'conquista', 'Destaque na feira de ciências', 'Projeto sobre reciclagem apresentado com autonomia.', 'Ricardo (professor)'],
        ];
        $made = 0;
        foreach ($notes as [$code, $kind, $title, $guidance, $resp]) {
            $reg = $this->registration($code);
            if (!$reg || DB::table('educora_pedagogical_notes')->where('student_person_id', $reg->person)->where('title', $title)->exists()) {
                continue;
            }
            DB::table('educora_pedagogical_notes')->insert(['institution_id' => $this->ctx->institutionId, 'school_id' => $reg->school,
                'student_person_id' => $reg->person, 'kind' => $kind, 'title' => $title, 'guidance' => $guidance, 'responsible' => $resp,
                'author_id' => $this->uid, 'created_at' => now(), 'updated_at' => now()]);
            $made++;
        }

        $a = $this->registration('EDU-A10');
        $b = $this->registration('EDU-A12');
        $case = 0;
        if ($a && $b && !DB::table('educora_case_participants')->where('registration_id', $a->cod_matricula)->exists()) {
            $cases = new Cases($this->ctx, $this->uid, true);
            $c = $cases->register((int) $a->school, ['fact_date' => now()->subDays(3)->toDateString(), 'fact_time' => '15:10', 'place' => 'Quadra',
                'description' => 'Discussão durante a aula de Educação Física envolvendo dois estudantes do 9º ano (dados fictícios).',
                'observed_facts' => 'Troca de palavras ríspidas; professor interveio.', 'third_party_reports' => 'Colega relatou empurrão (não confirmado).'],
                [$a->cod_matricula, $b->cod_matricula]);
            $pid = DB::table('educora_case_participants')->where('case_id', $c->id)->where('registration_id', $a->cod_matricula)->value('id');
            $cases->addRecord($c, $pid, 'versao_estudante', 'estudante', 'Foi um mal-entendido sobre o jogo.', 'envolvido');
            $case = 1;
        }
        $this->note("Prontuário: {$made} acompanhamento(s). Apuração de ocorrências: {$case} registro novo (9º ano, em fase de registro).");
    }

    // ------------------------------------------------------------------ 5. secretaria

    private function secretary(): void
    {
        $svc = new Documents($this->ctx, $this->uid, true);
        $made = 0;
        foreach (['EDU-A01' => 'matricula', 'EDU-A05' => 'matricula', 'EDU-A09' => 'matricula'] as $code => $variant) {
            $reg = $this->registration($code);
            if (!$reg || DB::table('educora_documents')->where('subject_type', 'aluno')->where('subject_id', $reg->cod_matricula)->exists()) {
                continue;
            }
            $doc = $svc->create('declaracao', $variant, (int) $reg->cod_matricula, null);
            if ($variant === 'frequencia') {
                $doc = $svc->update($doc, ['periodo_inicio' => now()->startOfMonth()->toDateString(), 'periodo_fim' => now()->toDateString(), 'finalidade' => 'Programa social (fictício)']);
            }
            $svc->issue($svc->find($doc->uuid));
            $made++;
        }
        $this->note("Secretaria: {$made} declaração(ões) emitida(s) em PDF (matrícula e frequência).");
    }
}
