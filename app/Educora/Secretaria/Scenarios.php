<?php

namespace App\Educora\Secretaria;

use App\Educora\Import\Context;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cenários de aceitação do Assistente de Secretaria. Dados fictícios em transação desfeita;
 * os PDFs gerados nos testes são apagados ao final.
 */
class Scenarios
{
    private array $results = [];

    private array $pdfs = [];

    public function __construct(private $out)
    {
    }

    public function run(): bool
    {
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')
            ->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        $user = User::query()->findOrFail($adminId);

        DB::beginTransaction();
        try {
            $this->scenarios($user);
        } catch (\Throwable $e) {
            $this->check('Execução sem erro inesperado: ' . class_basename($e) . ': ' . Str::limit($e->getMessage(), 400), false);
        } finally {
            DB::rollBack();
            foreach ($this->pdfs as $p) {
                Storage::disk('educora_private')->delete($p);
            }
        }

        ($this->out)('');
        ($this->out)('CENÁRIOS — Assistente de Secretaria (dados fictícios, transação desfeita)');
        ($this->out)(str_repeat('-', 72));
        foreach ($this->results as [$name, $ok]) {
            ($this->out)(($ok ? '[OK]    ' : '[FALHA] ') . $name);
        }
        $passed = count(array_filter($this->results, fn ($r) => $r[1]));
        ($this->out)(str_repeat('-', 72));
        ($this->out)("{$passed} de " . count($this->results) . ' cenários aprovados');

        return $passed === count($this->results);
    }

    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    private function scenarios(User $user): void
    {
        $ctx = new Context($user);
        $svc = new Documents($ctx, (int) $user->getKey(), true);

        // Matrícula ativa com turma, e outra turma da mesma escola e série para a troca.
        $reg = DB::table('pmieducar.matricula as m')->join('pmieducar.matricula_turma as mt', fn ($j) => $j->on('mt.ref_cod_matricula', '=', 'm.cod_matricula')->where('mt.ativo', 1))
            ->join('pmieducar.turma as t', 't.cod_turma', '=', 'mt.ref_cod_turma')
            ->where('m.ativo', 1)->orderBy('m.cod_matricula')->first(['m.cod_matricula', 'm.ref_ref_cod_escola', 'mt.ref_cod_turma', 't.ref_ref_cod_serie', 'mt.id as mt_id']);
        $other = DB::table('pmieducar.turma')->where('ref_ref_cod_escola', $reg->ref_ref_cod_escola)->where('cod_turma', '!=', $reg->ref_cod_turma)->where('ativo', 1)->value('cod_turma');

        // 1. declaração de matrícula + 2ª via após mudança de turma
        $decl = $svc->create('declaracao', 'matricula', (int) $reg->cod_matricula, null);
        $decl = $svc->issue($decl);
        $this->pdfs[] = $decl->pdf_path;
        $turmaAntes = Sources::student((int) $reg->cod_matricula)['turma'];
        DB::table('pmieducar.matricula_turma')->where('id', $reg->mt_id)->update(['ref_cod_turma' => $other]);
        $turmaDepois = Sources::student((int) $reg->cod_matricula)['turma'];
        $again = $svc->find($decl->uuid);
        $this->check('Declaração de matrícula emitida com número', $decl->status === 'issued' && $decl->number >= 1);
        $this->check('2ª via após mudança de turma: mostra a turma da emissão (cópia fiel)',
            $turmaAntes !== $turmaDepois && str_contains($again->issued_html, e($turmaAntes)) && !str_contains($again->issued_html, e($turmaDepois)));
        $this->check('2ª via: o PDF guardado é o mesmo arquivo emitido',
            hash('sha256', Storage::disk('educora_private')->get($again->pdf_path)) === $decl->pdf_hash);
        $this->check('PDF de declaração: uma página A4', $this->pages(Storage::disk('educora_private')->get($decl->pdf_path)) === 1);
        $this->check('Texto com acentuação preservado (UTF-8)', str_contains($again->issued_html, 'Declaramos') && str_contains($again->issued_html, 'matrícula'));

        // 2. frequência sem dados consolidados
        $freq = $svc->create('declaracao', 'frequencia', (int) $reg->cod_matricula, null);
        $svc->update($freq, ['periodo_inicio' => '2026-02-15', 'periodo_fim' => '2026-05-15']);
        $blocked = false;
        try {
            $svc->issue($svc->find($freq->uuid));
        } catch (\RuntimeException $e) {
            $blocked = str_contains($e->getMessage(), 'não há frequência consolidada para o período selecionado');
        }
        $this->check('Frequência sem dados consolidados: emissão recusada com a mensagem certa', $blocked);

        // 3. dois ofícios "ao mesmo tempo": numeração não se repete
        $o1 = $svc->create('oficio', null, null, (int) $reg->ref_ref_cod_escola);
        $o2 = $svc->create('oficio', null, null, (int) $reg->ref_ref_cod_escola);
        $fill = ['destinatario' => 'Conselho Tutelar (fictício)', 'cargo_destinatario' => 'Coordenação', 'assunto' => 'Teste', 'corpo' => 'Texto fictício.', 'signatario' => 'Direção'];
        $svc->update($o1, $fill);
        $svc->update($o2, $fill);
        $i1 = $svc->issue($svc->find($o1->uuid));
        $i2 = $svc->issue($svc->find($o2->uuid));
        $this->pdfs[] = $i1->pdf_path;
        $this->pdfs[] = $i2->pdf_path;
        $this->check('Dois ofícios emitidos em sequência recebem números diferentes', $i1->number !== $i2->number && abs($i1->number - $i2->number) === 1);
        $dupBlocked = false;
        try {
            DB::transaction(fn () => DB::table('educora_documents')->where('id', $i2->id)->update(['number' => $i1->number]));
        } catch (\Throwable) {
            $dupBlocked = true;
        }
        $this->check('Banco impede número repetido no mesmo tipo/ano/escola', $dupBlocked);

        // 4. ata em rascunho, retomada e emitida com várias páginas
        $ata = $svc->create('ata', 'conselho_classe', null, (int) $reg->ref_ref_cod_escola);
        $svc->update($ata, ['data' => '2026-11-30', 'pauta' => 'Pauta fictícia inicial']);
        $resumed = $svc->find($ata->uuid);
        $this->check('Ata salva como rascunho e retomada com o conteúdo', $resumed->status === 'draft' && (json_decode($resumed->fields, true)['pauta'] ?? '') === 'Pauta fictícia inicial');
        $long = implode("\n", array_map(fn ($i) => "{$i}. Deliberação fictícia de teste com acentuação: ação, atenção, conclusão e próximos passos para a coordenação pedagógica.", range(1, 80)));
        $svc->update($resumed, ['horario' => '14:00', 'local' => 'Sala de reuniões', 'participantes' => 'Participantes fictícios', 'deliberacoes' => $long]);
        $ataIssued = $svc->issue($svc->find($ata->uuid));
        $this->pdfs[] = $ataIssued->pdf_path;
        $this->check('Ata longa: PDF com várias páginas e espaço para assinaturas', $this->pages(Storage::disk('educora_private')->get($ataIssued->pdf_path)) > 1 && str_contains($ataIssued->issued_html, 'class="sig"'));

        // 5. autorização começa aguardando resposta
        $aut = $svc->create('autorizacao', null, (int) $reg->cod_matricula, null);
        $this->check('Autorização para passeio começa "aguardando resposta"', $aut->response_status === 'waiting');

        // 6. contracheque: outro servidor não acessa
        $servers = DB::table('pmieducar.servidor')->limit(2)->pluck('cod_servidor')->all();
        if (count($servers) < 2) {
            $servers = [100000001, 100000002];
        }
        $row = (object) ['person_id' => $servers[0]];
        $this->check('Contracheque: o próprio servidor acessa; outro servidor não', Documents::payslipVisible($row, (int) $servers[0], false) && !Documents::payslipVisible($row, (int) $servers[1], false));

        // 7. ocorrência com dois alunos: via de uma família não expõe o outro
        $regB = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'a.ref_idpes')->where('m.ativo', 1)->where('m.cod_matricula', '!=', $reg->cod_matricula)
            ->where('m.ref_ref_cod_escola', $reg->ref_ref_cod_escola)->first(['m.cod_matricula', 'p.nome']);
        $occ = $svc->create('ocorrencia', null, (int) $reg->cod_matricula, null);
        $svc->update($occ, [
            'data' => '2026-11-30', 'horario' => '10:15', 'local' => 'Pátio', 'outros_envolvidos' => $regB->nome,
            'fatos_observados' => 'Discussão observada no intervalo (fictício).', 'relato_envolvidos' => 'Relato reservado de ' . $regB->nome . ' (fictício).',
            'relato_terceiro' => '1', 'versao_aluno_pendente' => '1', 'providencias' => 'Conversa com a coordenação.',
            'descricao_familia' => 'Durante o intervalo houve um desentendimento verbal envolvendo seu(sua) filho(a).', 'providencia_familia' => 'Conversa orientativa.',
            'convite_familia' => 'Convidamos para uma conversa na escola.', 'contato_escola' => '(11) 0000-0000 (fictício)', '_enviar_revisao' => '1',
        ]);
        $this->check('Ocorrência vai para "Aguardando revisão"', $svc->find($occ->uuid)->status === 'review');
        $staffSvc = new Documents($ctx, (int) $user->getKey(), false);
        $deniedIssue = false;
        try {
            $staffSvc->issue($svc->find($occ->uuid));
        } catch (\Throwable) {
            $deniedIssue = true;
        }
        $this->check('Ocorrência só é emitida por quem pode revisar (coordenação/direção)', $deniedIssue);
        $occIssued = $svc->issue($svc->find($occ->uuid));
        $this->pdfs[] = $occIssued->pdf_path;
        $family = $svc->familyCopy($occIssued);
        $this->pdfs[] = $family->pdf_path;
        $firstNameB = explode(' ', trim($regB->nome))[0];
        $this->check('Via da família não expõe o outro aluno', !str_contains(mb_strtolower($family->issued_html), mb_strtolower(e($firstNameB))));
        $this->check('Via da família não inclui relatos reservados nem anotações internas',
            !str_contains($family->issued_html, 'Relato reservado') && !str_contains($family->issued_html, 'relatada por terceiro'));
        $this->check('Via da família é título "Comunicado ao responsável sobre ocorrência escolar"', str_contains($family->issued_html, 'Comunicado ao responsável sobre ocorrência escolar'));
        $occ2 = $svc->create('ocorrencia', null, (int) $reg->cod_matricula, null);
        $svc->update($occ2, ['data' => '2026-11-30', 'horario' => '10:15', 'local' => 'Pátio', 'outros_envolvidos' => $regB->nome,
            'fatos_observados' => 'Fato fictício.', 'descricao_familia' => 'O desentendimento foi com ' . $regB->nome . '.']);
        $occ2 = $svc->issue($svc->find($occ2->uuid));
        $this->pdfs[] = $occ2->pdf_path;
        $leakBlocked = false;
        try {
            $svc->familyCopy($occ2);
        } catch (\RuntimeException $e) {
            $leakBlocked = str_contains($e->getMessage(), 'menciona outro estudante');
        }
        $this->check('Bloqueia via da família que cite outro estudante', $leakBlocked);

        // 8. ciência da família: sem concordância e sem medida aplicada
        $svc->registerFamily($family, 'ciencia', '2026-12-01', 'Responsável (fictício)');
        $svc->registerFamily($svc->find($family->uuid), 'manifestacao', '2026-12-01', 'A família discorda do relato.');
        $resp = json_decode($svc->find($family->uuid)->response, true);
        $this->check('Ciência e manifestação registradas como eventos distintos', isset($resp['ciencia'], $resp['manifestacao']) && !isset($resp['concorda']));
        $this->check('Registro da ciência não aplica advertência', !str_contains(json_encode($resp, JSON_UNESCAPED_UNICODE), 'advert'));

        // 9. secretaria de outra escola não consulta documento restrito
        $otherSchool = collect($ctx->allowedSchoolIds)->first(fn ($id) => $id !== (int) $reg->ref_ref_cod_escola);
        $schoolCtx = new Context($user);
        $schoolCtx->canManageNetwork = false;
        $schoolCtx->allowedSchoolIds = [$otherSchool];
        $otherSvc = new Documents($schoolCtx, (int) $user->getKey(), true);
        $this->check('Secretaria de outra escola não consulta documentos (nem restritos) desta escola',
            !$otherSvc->canSee($occIssued) && !$otherSvc->canSee($decl));
        $sameSchoolNoRestricted = new Documents($ctx, (int) $user->getKey(), false);
        $this->check('Sem permissão restrita, nem a própria escola vê o registro interno', !$sameSchoolNoRestricted->canSee($occIssued) && $sameSchoolNoRestricted->canSee($family));

        // 10. cancelamento e substituição preservam histórico
        $svc->cancel($svc->find($i2->uuid), 'Emitido por engano (teste)');
        $rep = $svc->replace($svc->find($i1->uuid));
        $svc->update($rep, $fill);
        $repIssued = $svc->issue($svc->find($rep->uuid));
        $this->pdfs[] = $repIssued->pdf_path;
        $this->check('Cancelado mantém número e motivo; substituído aponta para o novo',
            $svc->find($i2->uuid)->status === 'canceled' && $svc->find($i1->uuid)->status === 'replaced' && (int) $svc->find($i1->uuid)->replaced_by_id === (int) $repIssued->id);
        $this->check('Histórico, boletim e ficha não têm versão própria: apontam o relatório oficial (ou o recurso faltante)',
            !empty(Catalog::get('historico')['availability']) && !empty(Catalog::get('boletim')['availability'])
            && (function () use ($svc, $reg) {
                try {
                    $svc->create('historico', null, (int) $reg->cod_matricula, null);
                } catch (\RuntimeException) {
                    return true;
                }

                return false;
            })()
            && (!Catalog::officialReportsInstalled() || (Catalog::get('historico')['official'] === '/module/Reports/SchoolHistory'
                && Catalog::get('boletim')['official'] === '/module/Reports/ReportCard' && Catalog::get('ficha_individual')['official'] === '/module/Reports/StudentSheet')));
    }

    private function check(string $name, bool $ok): void
    {
        $this->results[] = [$name, $ok];
    }
}
