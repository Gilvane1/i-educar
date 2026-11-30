<?php

namespace App\Educora\Secretaria;

use App\Educora\Import\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Regras do Assistente de Secretaria: rascunho, revisão, emissão (número só na emissão,
 * protegido contra emissão simultânea), cópia fiel da versão emitida, cancelamento,
 * substituição, resposta (autorização) e ciência (ocorrência) como eventos distintos.
 */
class Documents
{
    public const STATUS = [
        'draft' => 'Rascunho', 'review' => 'Aguardando revisão', 'issued' => 'Emitido',
        'canceled' => 'Cancelado', 'replaced' => 'Substituído',
    ];

    public function __construct(private Context $ctx, private int $userId, private bool $restricted)
    {
    }

    // ------------------------------------------------------------------ acesso

    public function canSee(object $doc): bool
    {
        if ((int) $doc->institution_id !== $this->ctx->institutionId) {
            return false;
        }
        if ($doc->restricted && !$this->restricted) {
            return false;
        }
        if ($doc->school_id === null) {
            return $this->ctx->canManageNetwork || (int) $doc->author_id === $this->userId;
        }

        return in_array((int) $doc->school_id, $this->ctx->allowedSchoolIds, true);
    }

    public function find(string $uuid): object
    {
        $doc = DB::table('educora_documents')->where('uuid', $uuid)->first();
        if (!$doc || !$this->canSee($doc)) {
            abort(404); // não revela se o documento existe em outra escola
        }
        $this->event((int) $doc->id, 'consultado');

        return $doc;
    }

    // ------------------------------------------------------------------ rascunho

    public function create(string $key, ?string $variant, ?int $registrationId, ?int $schoolId, ?int $parentId = null): object
    {
        $tpl = Catalog::get($key);
        if (!empty($tpl['availability']) || !empty($tpl['special'])) {
            throw new RuntimeException($tpl['availability'] ?? 'Este documento tem fluxo próprio.');
        }
        if (!empty($tpl['restricted']) && !$this->restricted) {
            throw new RuntimeException('Você não tem permissão para este documento restrito.');
        }
        $variants = $tpl['variants'] ?? [];
        if ($variants && !isset($variants[$variant])) {
            $variant = array_key_first($variants);
        }

        $fields = [];
        $subjectLabel = null;
        if ($tpl['subject'] === 'aluno' && empty($tpl['parent'])) {
            $student = $registrationId ? Sources::student($registrationId) : null;
            if (!$student) {
                throw new RuntimeException('Selecione um aluno com matrícula ativa.');
            }
            if (!in_array($student['school_id'], $this->ctx->allowedSchoolIds, true)) {
                throw new RuntimeException('O aluno não está matriculado em escola que você opera.');
            }
            $schoolId = $student['school_id'];
            $subjectLabel = $student['nome_aluno'];
        } elseif ($schoolId !== null && !in_array($schoolId, $this->ctx->allowedSchoolIds, true)) {
            throw new RuntimeException('Escola fora do seu acesso.');
        }

        if (!empty($tpl['parent'])) {
            $parent = DB::table('educora_documents')->where('id', $parentId)->first();
            if (!$parent || !$this->canSee($parent) || $parent->template_key !== $tpl['parent'] || $parent->status !== 'issued') {
                throw new RuntimeException('O comprovante precisa estar ligado a um requerimento emitido.');
            }
            $schoolId = $parent->school_id ? (int) $parent->school_id : null;
            $registrationId = $parent->subject_id ? (int) $parent->subject_id : null;
            $subjectLabel = $parent->subject_label;
        }

        $id = DB::table('educora_documents')->insertGetId([
            'uuid' => (string) Str::uuid(), 'institution_id' => $this->ctx->institutionId, 'school_id' => $schoolId,
            'template_key' => $key, 'variant' => $variant, 'template_version' => $tpl['version'], 'status' => 'draft',
            'restricted' => (bool) ($tpl['restricted'] ?? false), 'subject_type' => $registrationId ? 'aluno' : ($tpl['subject'] === 'livre' ? 'setor' : $tpl['subject']),
            'subject_id' => $registrationId, 'subject_label' => $subjectLabel, 'fields' => json_encode($fields),
            'parent_id' => $parentId, 'response_status' => !empty($tpl['response']) ? 'waiting' : null,
            'author_id' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event($id, 'rascunho criado');

        return DB::table('educora_documents')->find($id);
    }

    public function update(object $doc, array $input): object
    {
        if (!in_array($doc->status, ['draft', 'review'], true)) {
            throw new RuntimeException('Documento emitido não pode ser alterado. Use "Substituir".');
        }
        $fields = json_decode($doc->fields, true) ?: [];
        foreach (Catalog::fieldsFor($doc->template_key, $doc->variant) as $key => $def) {
            if (in_array($def['type'], ['auto', 'parent'], true)) {
                continue; // dados do i-Educar não são redigitados
            }
            if ($def['type'] === 'checkbox') {
                $fields[$key] = !empty($input[$key]);
            } elseif (array_key_exists($key, $input)) {
                $fields[$key] = mb_substr(trim((string) $input[$key]), 0, 20000);
            }
        }
        $tpl = Catalog::get($doc->template_key);
        $status = $doc->status;
        if (!empty($tpl['review']) && !empty($input['_enviar_revisao'])) {
            $status = 'review';
        }
        DB::table('educora_documents')->where('id', $doc->id)->update(['fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'status' => $status, 'updated_at' => now()]);
        $this->event((int) $doc->id, $status === 'review' && $doc->status !== 'review' ? 'enviado para revisão' : 'rascunho salvo');

        return DB::table('educora_documents')->find($doc->id);
    }

    // ------------------------------------------------------------------ valores e pendências

    /** Valores atuais: dados do i-Educar + campos digitados + frases auxiliares. */
    public function values(object $doc): array
    {
        $tpl = Catalog::get($doc->template_key);
        $values = json_decode($doc->fields, true) ?: [];
        if ($doc->subject_type === 'aluno' && $doc->subject_id && empty($tpl['parent'])) {
            $student = Sources::student((int) $doc->subject_id) ?? [];
            foreach (Catalog::STUDENT_AUTO as $k) {
                $values[$k] = $student[$k] ?? null;
            }
            if ($doc->template_key === 'declaracao' && $doc->variant === 'frequencia') {
                $values['frequencia_percentual'] = Sources::consolidatedAttendance((int) $doc->subject_id);
            }
        }
        if (!empty($tpl['parent']) && $doc->parent_id) {
            $parent = DB::table('educora_documents')->find($doc->parent_id);
            $values['numero_requerimento'] = $parent?->number ? str_pad((string) $parent->number, 3, '0', STR_PAD_LEFT) . '/' . $parent->number_year : null;
            $values['assunto'] = $parent ? (Catalog::get($parent->template_key)['variants'][$parent->variant] ?? 'requerimento') : null;
        }
        foreach (['data', 'data_atendimento', 'data_atividade', 'periodo_inicio', 'periodo_fim', 'prazo_retorno'] as $dateField) {
            if (!empty($values[$dateField]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $values[$dateField])) {
                $values[$dateField] = date('d/m/Y', strtotime($values[$dateField]));
            }
        }
        $values['variante'] = isset($tpl['variants'][$doc->variant]) ? mb_strtolower($tpl['variants'][$doc->variant]) : '';
        $values['finalidade_frase'] = !empty($values['finalidade']) ? ' Esta declaração destina-se a: ' . $values['finalidade'] . '.' : '';
        $values['anexos_frase'] = !empty($values['anexos']) ? 'Anexos: ' . $values['anexos'] . "\n\n" : '';
        $values['destino_frase'] = !empty($values['escola_destino']) ? 'para a ' . $values['escola_destino'] : 'sem escola de destino informada';
        $values['relato_terceiro_frase'] = !empty($values['relato_terceiro']) ? "(Informação relatada por terceiro.)\n" : '';
        $values['versao_pendente_frase'] = !empty($values['versao_aluno_pendente']) ? "(A versão do aluno ainda está pendente.)\n" : '';

        return $values;
    }

    /** Lista do que falta, com onde corrigir. Nunca completa lacunas com dados fictícios. */
    public function missing(object $doc): array
    {
        $values = $this->values($doc);
        $out = [];
        foreach (Catalog::fieldsFor($doc->template_key, $doc->variant) as $key => $def) {
            $required = $def['type'] === 'auto' || $def['type'] === 'parent' || !empty($def['required']);
            if ($required && ($values[$key] ?? null) === null || ($required && ($values[$key] ?? '') === '')) {
                $where = $def['type'] === 'auto' ? (Sources::FIX_HINTS[$key] ?? 'corrija o cadastro no i-Educar') : 'preencha no formulário';
                $out[] = "{$def['label']}: não informado — {$where}.";
            }
        }
        if ($doc->template_key === 'declaracao' && $doc->variant === 'frequencia' && $values['frequencia_percentual'] === null) {
            $out[] = 'Não foi possível emitir a declaração de frequência: não há frequência consolidada para o período selecionado.';
        }

        return $out;
    }

    public function previewHtml(object $doc): string
    {
        $tpl = Catalog::get($doc->template_key);
        $body = is_array($tpl['body']) ? ($tpl['body'][$doc->variant] ?? reset($tpl['body'])) : $tpl['body'];
        $title = $tpl['name'] . (isset($tpl['variants'][$doc->variant]) && $doc->template_key === 'declaracao' ? ' de ' . mb_strtolower($tpl['variants'][$doc->variant]) : '');
        if ($doc->template_key === 'ocorrencia_familia') {
            $title = 'Comunicado ao responsável sobre ocorrência escolar';
        }

        return Renderer::html($doc, $this->values($doc), $body, preg_replace('/ — registro interno$/', '', $title) . ($doc->template_key === 'ocorrencia' ? ' (registro interno)' : ''), $tpl['signature'] ?? []);
    }

    // ------------------------------------------------------------------ emissão

    public function issue(object $doc): object
    {
        $tpl = Catalog::get($doc->template_key);
        if (!empty($tpl['review']) && !$this->restricted) {
            throw new RuntimeException('Este documento precisa ser revisado e emitido pela coordenação ou direção.');
        }

        return DB::transaction(function () use ($doc, $tpl) {
            $locked = DB::table('educora_documents')->where('id', $doc->id)->lockForUpdate()->first();
            if (!in_array($locked->status, ['draft', 'review'], true)) {
                throw new RuntimeException('Este documento já foi emitido ou cancelado.');
            }
            $missing = $this->missing($locked);
            if ($missing) {
                throw new RuntimeException(implode(' ', $missing));
            }

            $values = $this->values($locked);
            $number = null;
            $year = (int) now()->year;
            if (!empty($tpl['numbered'])) {
                $number = $this->nextNumber($locked->template_key, $locked->school_id ? (int) $locked->school_id : 0, $year);
            }
            // Snapshot: valores do i-Educar no momento da emissão (mudanças futuras não alteram o emitido).
            $snapshot = array_merge(json_decode($locked->fields, true) ?: [], array_intersect_key($values, array_flip(array_merge(Catalog::STUDENT_AUTO, ['frequencia_percentual', 'numero_requerimento', 'assunto']))));
            DB::table('educora_documents')->where('id', $locked->id)->update([
                'status' => 'issued', 'number' => $number, 'number_year' => $number ? $year : null,
                'fields' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'issued_by' => $this->userId, 'issued_at' => now(), 'reviewed_by' => !empty($tpl['review']) ? $this->userId : $locked->reviewed_by,
                'updated_at' => now(),
            ]);
            $issued = DB::table('educora_documents')->find($locked->id);
            $html = $this->previewHtmlFrozen($issued, $values);
            $pdf = Renderer::pdf($html);
            $path = 'documentos/' . date('Y/m') . '/' . $issued->uuid . '.pdf';
            Storage::disk('educora_private')->put($path, $pdf);
            DB::table('educora_documents')->where('id', $issued->id)->update(['issued_html' => $html, 'pdf_path' => $path, 'pdf_hash' => hash('sha256', $pdf)]);
            $this->event((int) $issued->id, 'emitido', $number ? 'nº ' . $number . '/' . $year : null);
            if ($issued->replaces_id) {
                DB::table('educora_documents')->where('id', $issued->replaces_id)->update(['status' => 'replaced', 'replaced_by_id' => $issued->id, 'updated_at' => now()]);
                $this->event((int) $issued->replaces_id, 'substituído', 'por ' . $issued->uuid);
            }

            return DB::table('educora_documents')->find($issued->id);
        });
    }

    private function previewHtmlFrozen(object $issued, array $values): string
    {
        return $this->previewHtml($issued);
    }

    /** Número sequencial com trava de linha: duas emissões simultâneas nunca repetem o número. */
    public function nextNumber(string $key, int $schoolId, int $year): int
    {
        DB::statement(
            'INSERT INTO educora_doc_sequences (institution_id, school_id, template_key, year, last_number) VALUES (?, ?, ?, ?, 0)
             ON CONFLICT (institution_id, school_id, template_key, year) DO NOTHING',
            [$this->ctx->institutionId, $schoolId, $key, $year]
        );
        $row = DB::selectOne(
            'UPDATE educora_doc_sequences SET last_number = last_number + 1
             WHERE institution_id = ? AND school_id = ? AND template_key = ? AND year = ? RETURNING last_number',
            [$this->ctx->institutionId, $schoolId, $key, $year]
        );

        return (int) $row->last_number;
    }

    // ------------------------------------------------------------------ depois da emissão

    public function cancel(object $doc, string $reason): void
    {
        if ($doc->status !== 'issued' && $doc->status !== 'draft') {
            throw new RuntimeException('Somente rascunhos ou documentos emitidos podem ser cancelados.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Informe o motivo do cancelamento.');
        }
        DB::table('educora_documents')->where('id', $doc->id)->update([
            'status' => 'canceled', 'canceled_by' => $this->userId, 'canceled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now(),
        ]);
        $this->event((int) $doc->id, 'cancelado', $reason);
    }

    /** Novo rascunho que, ao ser emitido, marca o original como substituído. */
    public function replace(object $doc): object
    {
        if ($doc->status !== 'issued') {
            throw new RuntimeException('Somente documentos emitidos podem ser substituídos.');
        }
        $copy = (array) $doc;
        unset($copy['id']);
        $fields = json_decode($doc->fields, true) ?: [];
        foreach (Catalog::STUDENT_AUTO as $k) {
            unset($fields[$k]); // a substituição recalcula os dados atuais do i-Educar
        }
        $copy = array_merge($copy, [
            'uuid' => (string) Str::uuid(), 'status' => 'draft', 'number' => null, 'number_year' => null, 'issued_html' => null,
            'pdf_path' => null, 'pdf_hash' => null, 'issued_by' => null, 'issued_at' => null, 'replaces_id' => $doc->id,
            'replaced_by_id' => null, 'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'author_id' => $this->userId,
            'template_version' => Catalog::get($doc->template_key)['version'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('educora_documents')->insertGetId($copy);
        $this->event($id, 'rascunho de substituição', 'substitui ' . $doc->uuid);

        return DB::table('educora_documents')->find($id);
    }

    /** Autorização: resposta recebida, registrada à parte da emissão. */
    public function registerResponse(object $doc, string $answer, ?string $date, ?string $note): void
    {
        if ($doc->template_key !== 'autorizacao' || $doc->status !== 'issued') {
            throw new RuntimeException('Resposta só se registra em autorização emitida.');
        }
        $status = $answer === 'authorized' ? 'authorized' : 'denied';
        DB::table('educora_documents')->where('id', $doc->id)->update([
            'response_status' => $status,
            'response' => json_encode(['resposta' => $status, 'data' => $date, 'observacao' => $note, 'registrado_por' => $this->userId], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $this->event((int) $doc->id, $status === 'authorized' ? 'resposta: autorizado' : 'resposta: não autorizado', $note);
    }

    /** Via da família de uma ocorrência: só dados do próprio aluno, revisados. */
    public function familyCopy(object $occurrence): object
    {
        if ($occurrence->template_key !== 'ocorrencia' || $occurrence->status !== 'issued') {
            throw new RuntimeException('A via da família é gerada a partir do registro interno emitido (revisado).');
        }
        $src = json_decode($occurrence->fields, true) ?: [];
        if (empty($src['descricao_familia'])) {
            throw new RuntimeException('Preencha a descrição objetiva para a família antes de gerar a via.');
        }
        // Proteção: a descrição para a família não pode citar outros estudantes envolvidos.
        foreach (preg_split('/[\n,;]+/', (string) ($src['outros_envolvidos'] ?? '')) as $other) {
            $other = trim($other);
            if (mb_strlen($other) >= 4 && mb_stripos((string) $src['descricao_familia'], explode(' ', $other)[0]) !== false) {
                throw new RuntimeException('A descrição para a família menciona outro estudante envolvido. Revise o texto.');
            }
        }
        $fields = array_intersect_key($src, array_flip(['nome_aluno', 'turma', 'data', 'descricao_familia', 'providencia_familia', 'convite_familia', 'contato_escola']));
        $id = DB::table('educora_documents')->insertGetId([
            'uuid' => (string) Str::uuid(), 'institution_id' => $occurrence->institution_id, 'school_id' => $occurrence->school_id,
            'template_key' => 'ocorrencia_familia', 'variant' => null, 'template_version' => 1, 'status' => 'issued', 'restricted' => false,
            'subject_type' => 'aluno', 'subject_id' => $occurrence->subject_id, 'subject_label' => $occurrence->subject_label,
            'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'parent_id' => $occurrence->id,
            'author_id' => $this->userId, 'issued_by' => $this->userId, 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $doc = DB::table('educora_documents')->find($id);
        $html = Renderer::html($doc, $fields + ['convite_familia' => $fields['convite_familia'] ?? ''], Catalog::get('ocorrencia')['family_body'], 'Comunicado ao responsável sobre ocorrência escolar', ['Direção']);
        $pdf = Renderer::pdf($html);
        $path = 'documentos/' . date('Y/m') . '/' . $doc->uuid . '.pdf';
        Storage::disk('educora_private')->put($path, $pdf);
        DB::table('educora_documents')->where('id', $id)->update(['issued_html' => $html, 'pdf_path' => $path, 'pdf_hash' => hash('sha256', $pdf)]);
        $this->event($id, 'via da família emitida');

        return DB::table('educora_documents')->find($id);
    }

    /** Entrega, ciência e manifestação da família: eventos distintos. Ciência != concordância. */
    public function registerFamily(object $familyDoc, string $event, ?string $date, ?string $note): void
    {
        if ($familyDoc->template_key !== 'ocorrencia_familia') {
            throw new RuntimeException('Registro disponível somente na via da família.');
        }
        if (!in_array($event, ['entregue', 'ciencia', 'manifestacao'], true)) {
            throw new RuntimeException('Evento inválido.');
        }
        $response = json_decode($familyDoc->response ?? '{}', true) ?: [];
        $response[$event] = ['data' => $date, 'texto' => $note ? mb_substr($note, 0, 2000) : null, 'registrado_por' => $this->userId];
        DB::table('educora_documents')->where('id', $familyDoc->id)->update(['response' => json_encode($response, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->event((int) $familyDoc->id, ['entregue' => 'entregue à família', 'ciencia' => 'ciência registrada', 'manifestacao' => 'manifestação da família'][$event], $note ? mb_substr($note, 0, 200) : null);
    }

    /** Contracheque: setor autorizado da rede ou o próprio servidor (autoatendimento). */
    public static function payslipVisible(object $row, int $userPersonId, bool $manage): bool
    {
        return $manage || (int) $row->person_id === $userPersonId;
    }

    public function event(int $documentId, string $event, ?string $note = null): void
    {
        DB::table('educora_doc_events')->insert(['document_id' => $documentId, 'event' => $event, 'user_id' => $this->userId, 'note' => $note ? mb_substr($note, 0, 500) : null, 'created_at' => now()]);
    }
}
