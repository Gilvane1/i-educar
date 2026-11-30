<?php

namespace App\Educora\Import;

use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Models\ImportRow;
use App\Models\Employee;
use App\Models\EmployeeAllocation;
use App\Models\LegacyBondType;
use App\Models\LegacyEmployeeRole;
use App\Models\LegacyIndividual;
use App\Models\LegacyPerson;
use App\Models\LegacyPhone;
use App\Models\LegacyRegistration;
use App\Models\LegacyRole;
use App\Models\LegacySchoolClass;
use App\Models\LegacyStudent;
use App\Services\EnrollmentService;
use App_Model_MatriculaSituacao;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Grava as linhas confirmadas usando os modelos do i-Educar (com seus eventos e auditoria).
 * Cada linha é uma transação. Linhas já gravadas (result=done) são puladas: a retomada
 * após uma falha não duplica nada. A ligação código de origem -> registro é feita na
 * mesma transação da gravação.
 */
class Writer
{
    private ExternalIds $ids;

    public function __construct(private Context $ctx, private ImportBatch $batch)
    {
        $this->ids = new ExternalIds($ctx->institutionId, $batch->source_system);
    }

    public function run(): array
    {
        $summary = ['done' => 0, 'error' => 0, 'skipped' => 0];

        foreach (Fields::ORDER as $category) {
            if (!(Fields::CATEGORIES[$category]['writable'] ?? false)) {
                continue;
            }
            $rows = ImportRow::query()->where('batch_id', $this->batch->id)->where('category', $category)
                ->whereNull('result')->orderBy('sheet')->orderBy('row_number')->get();

            foreach ($rows as $row) {
                if (!$this->shouldWrite($row)) {
                    continue;
                }
                try {
                    DB::transaction(function () use ($row) {
                        $locked = ImportRow::query()->whereKey($row->id)->whereNull('result')->lockForUpdate()->first();
                        if (!$locked) {
                            return; // outra execução já gravou esta linha
                        }
                        $target = $this->write($locked);
                        $locked->update(['result' => 'done', 'target_id' => $target, 'processed_at' => now(), 'result_message' => null]);
                    });
                    $summary['done']++;
                } catch (Throwable $e) {
                    report($e);
                    $row->update(['result' => 'error', 'processed_at' => now(), 'result_message' => mb_substr($this->friendly($e), 0, 500)]);
                    $summary['error']++;
                }
            }
        }

        return $summary;
    }

    private function shouldWrite(ImportRow $row): bool
    {
        if (in_array($row->action, ['create', 'update'], true)) {
            return true;
        }

        return $row->action === 'review' && in_array($row->decision, ['link', 'create'], true);
    }

    private function write(ImportRow $row): ?int
    {
        $d = $row->data;

        return match ($row->category) {
            'escolas' => $this->ids->link('escola', $d['codigo_origem'], (int) $d['school_id'], $this->batch->id),
            'profissionais' => $this->writePerson($row, 'pessoa_profissional'),
            'alunos' => $this->writePerson($row, 'pessoa_aluno'),
            'vinculos' => $this->writeBond($row),
            'responsaveis' => $this->writeGuardian($row),
            'turmas' => $this->ids->link('turma', $row->external_id, (int) $d['turma_id'], $this->batch->id),
            'matriculas' => $this->writeRegistration($row),
        };
    }

    // ------------------------------------------------------------------ pessoa

    private function writePerson(ImportRow $row, string $type): int
    {
        $d = $row->data;
        $personId = $this->ids->find($type, $d['codigo_origem']);

        if (!$personId && $row->action === 'review' && $row->decision === 'link') {
            $personId = (int) $row->target_id;
        }
        if (!$personId && $row->action === 'update') {
            $personId = (int) $row->target_id; // associado pelo CPF na validação
        }

        // Defesa em profundidade: operador de escola só altera pessoas da(s) sua(s) escola(s).
        if ($personId && !$this->ctx->canManageNetwork && !$this->ctx->ownsPerson($personId)) {
            throw new \RuntimeException('pessoa vinculada a outra unidade: alteração não permitida para o seu perfil');
        }

        if (!$personId) {
            $person = LegacyPerson::query()->create([
                'nome' => $d['nome'], 'tipo' => 'F', 'situacao' => 'A', 'idpes_cad' => $this->ctx->user->getKey(),
            ]);
            $personId = (int) $person->getKey();
            $individual = new LegacyIndividual(['idpes' => $personId, 'idpes_cad' => $this->ctx->user->getKey()]);
            $this->fillIndividual($individual, $d);
            $individual->save();
        } else {
            $person = LegacyPerson::query()->findOrFail($personId);
            if (!empty($d['nome']) && $person->nome !== $d['nome']) {
                $person->nome = $d['nome'];
                $person->idpes_rev = $this->ctx->user->getKey();
                $person->operacao = 'A';
                $person->save();
            }
            $individual = LegacyIndividual::query()->find($personId)
                ?? new LegacyIndividual(['idpes' => $personId, 'idpes_cad' => $this->ctx->user->getKey()]);
            $this->fillIndividual($individual, $d);
            if ($individual->isDirty()) {
                if ($individual->exists) {
                    $individual->idpes_rev = $this->ctx->user->getKey();
                    $individual->data_rev = now();
                    $individual->operacao = 'A';
                }
                $individual->save();
            }
        }

        if (!empty($d['telefone'])) {
            $this->savePhone($personId, $d['telefone']);
        }

        if ($type === 'pessoa_profissional') {
            $this->ensureEmployee($personId);
        }
        if ($type === 'pessoa_aluno' && !LegacyStudent::query()->where('ref_idpes', $personId)->exists()) {
            LegacyStudent::query()->create(['ref_idpes' => $personId, 'ativo' => 1, 'ref_usuario_cad' => $this->ctx->user->getKey()]);
        }

        if (!empty($d['codigo_origem'])) {
            $linked = $this->ids->link($type, $d['codigo_origem'], $personId, $this->batch->id);
            if ($linked !== $personId) {
                throw new \RuntimeException("o código {$d['codigo_origem']} já está ligado a outra pessoa nesta rede");
            }
        }

        return $personId;
    }

    /** Só preenche o que veio na planilha: célula vazia preserva o valor existente. */
    private function fillIndividual(LegacyIndividual $individual, array $d): void
    {
        foreach (['data_nascimento' => 'data_nasc', 'sexo' => 'sexo', 'nome_social' => 'nome_social'] as $from => $to) {
            if (!empty($d[$from])) {
                $individual->{$to} = $d[$from];
            }
        }
        if (!empty($d['cpf'])) {
            $individual->cpf = (int) $d['cpf'];
        }
    }

    private function savePhone(int $personId, array $phone): void
    {
        $existing = LegacyPhone::query()->where('idpes', $personId)->where('tipo', 3)->first();
        if (!$existing) {
            LegacyPhone::query()->create([
                'idpes' => $personId, 'tipo' => 3, 'ddd' => $phone['ddd'], 'fone' => $phone['numero'],
                'idpes_cad' => $this->ctx->user->getKey(),
            ]);

            return;
        }
        if ((int) $existing->ddd !== $phone['ddd'] || (int) $existing->fone !== $phone['numero']) {
            // chave composta (idpes, tipo): atualiza pela consulta para não depender da chave do modelo
            LegacyPhone::query()->where('idpes', $personId)->where('tipo', 3)->update([
                'ddd' => $phone['ddd'], 'fone' => $phone['numero'], 'idpes_rev' => $this->ctx->user->getKey(),
                'data_rev' => now(), 'operacao' => 'A',
            ]);
        }
    }

    private function ensureEmployee(int $personId): void
    {
        $exists = DB::table('pmieducar.servidor')->where('cod_servidor', $personId)->where('ref_cod_instituicao', $this->ctx->institutionId)->exists();
        if (!$exists) {
            // Cadastro administrativo do servidor: NÃO cria conta de acesso (portal.funcionario).
            $employee = new Employee;
            $employee->forceFill([
                'cod_servidor' => $personId, 'ref_cod_instituicao' => $this->ctx->institutionId,
                'carga_horaria' => 0, 'ativo' => 1,
            ])->save();
        }
    }

    // ------------------------------------------------------------------ vínculo

    private function writeBond(ImportRow $row): int
    {
        $d = $row->data;
        $personId = $this->ids->find('pessoa_profissional', $d['codigo_profissional']);
        if (!$personId) {
            throw new \RuntimeException("o profissional {$d['codigo_profissional']} ainda não foi gravado");
        }
        $this->ensureEmployee($personId);

        $schoolId = (int) $d['school_id'];
        if (!in_array($schoolId, $this->ctx->allowedSchoolIds, true)) {
            throw new \RuntimeException('sem permissão para a escola desta linha');
        }

        $roleId = $d['role_id'] ?: $this->ctx->findRole($d['funcao']);
        if (!$roleId) {
            if (!$this->ctx->canManageNetwork) {
                throw new \RuntimeException("função {$d['funcao']} inexistente");
            }
            $role = new LegacyRole;
            $role->forceFill([
                'nm_funcao' => mb_substr($d['funcao'], 0, 255), 'abreviatura' => mb_substr($d['funcao'], 0, 30),
                'professor' => str_contains(Values::key($d['funcao']), 'professor') ? 1 : 0, 'ativo' => 1,
                'ref_cod_instituicao' => $this->ctx->institutionId, 'ref_usuario_cad' => $this->ctx->user->getKey(),
            ])->save();
            $roleId = (int) $role->getKey();
            $this->ctx->forgetIndexes();
        }

        $bondId = $d['bond_id'] ?: ($d['categoria'] ? $this->ctx->findBond($d['categoria']) : null);
        if (!$bondId && $d['categoria']) {
            if (!$this->ctx->canManageNetwork) {
                throw new \RuntimeException("categoria {$d['categoria']} inexistente");
            }
            $bond = LegacyBondType::query()->create(['nm_vinculo' => mb_substr($d['categoria'], 0, 255), 'abreviatura' => mb_substr($d['categoria'], 0, 16)]);
            $bondId = (int) $bond->getKey();
            $this->ctx->forgetIndexes();
        }

        $employeeRole = LegacyEmployeeRole::query()->firstOrCreate(
            ['ref_cod_servidor' => $personId, 'ref_cod_funcao' => $roleId, 'ref_ref_cod_instituicao' => $this->ctx->institutionId],
        );
        $registration = $this->ids->find('pessoa_profissional', $d['codigo_profissional']) ? $this->registrationFor($d['codigo_profissional']) : null;
        if ($registration && $employeeRole->matricula !== $registration) {
            LegacyEmployeeRole::query()->whereKey($employeeRole->getKey())->update(['matricula' => $registration]);
        }

        $allocationId = $this->ids->find('vinculo', $row->external_id) ?? ($row->target_id ? (int) $row->target_id : null);
        $values = array_filter([
            'ano' => $d['ano'], 'data_admissao' => $d['data_inicio'], 'data_saida' => $d['data_termino'],
            'ref_cod_funcionario_vinculo' => $bondId, 'carga_horaria' => $d['carga_horaria'], 'periodo' => $d['turno'],
        ], fn ($v) => $v !== null);
        $values['ativo'] = $d['ativo'] ? 1 : 0;

        if ($allocationId && ($allocation = EmployeeAllocation::query()->find($allocationId))) {
            $allocation->fill($values);
            if ($allocation->isDirty()) {
                $allocation->save();
            }
        } else {
            $allocation = EmployeeAllocation::query()->create($values + [
                'ref_cod_servidor' => $personId, 'ref_cod_escola' => $schoolId,
                'ref_ref_cod_instituicao' => $this->ctx->institutionId, 'ref_cod_servidor_funcao' => $employeeRole->getKey(),
                'ref_usuario_cad' => $this->ctx->user->getKey(),
            ]);
        }

        $this->ids->link('vinculo', $row->external_id, (int) $allocation->getKey(), $this->batch->id);

        return (int) $allocation->getKey();
    }

    private function registrationFor(string $code): ?string
    {
        $row = ImportRow::query()->where('batch_id', $this->batch->id)->where('category', 'profissionais')
            ->where('external_id', $code)->first();

        return $row?->data['matricula_funcional'] ?? null;
    }

    // ------------------------------------------------------------------ matrícula

    /**
     * Matrícula em curso + enturmação pelas rotinas oficiais do i-Educar (as mesmas da tela):
     * clsPmieducarMatricula::cadastra() e EnrollmentService::enroll() (vaga, datas do ano letivo).
     * Antes de gravar, confere de novo (com trava) que o aluno não tem matrícula em curso no ano.
     */
    private function writeRegistration(ImportRow $row): int
    {
        $d = $row->data;
        if ($row->action === 'unchanged' && $row->target_id) {
            return (int) $row->target_id;
        }
        $personId = $this->ids->find('pessoa_aluno', $d['codigo_aluno']);
        if (!$personId) {
            throw new \RuntimeException("o aluno {$d['codigo_aluno']} ainda não foi gravado");
        }
        if (!in_array((int) $d['school_id'], $this->ctx->allowedSchoolIds, true)) {
            throw new \RuntimeException('escola fora do seu perfil');
        }
        $student = LegacyStudent::query()->where('ref_idpes', $personId)->lockForUpdate()->firstOrFail();
        $class = LegacySchoolClass::query()->findOrFail((int) $d['turma_id']);
        if ((int) $class->ref_ref_cod_escola !== (int) $d['school_id'] || (int) $class->ano !== (int) $d['ano']) {
            throw new \RuntimeException('a turma não pertence à escola/ano da linha');
        }
        $active = LegacyRegistration::query()->where('ref_cod_aluno', $student->getKey())->where('ano', $d['ano'])
            ->where('ativo', 1)->where('aprovado', App_Model_MatriculaSituacao::EM_ANDAMENTO)->first();
        if ($active) {
            if ($active->enrollments()->where('ativo', 1)->where('ref_cod_turma', $class->getKey())->exists()) {
                return (int) $active->getKey();
            }
            throw new \RuntimeException('o aluno já tem matrícula em curso neste ano; remanejamento/transferência pela tela de matrícula');
        }

        $legacy = new \clsPmieducarMatricula(
            ref_ref_cod_escola: (int) $class->ref_ref_cod_escola,
            ref_ref_cod_serie: (int) $class->ref_ref_cod_serie,
            ref_usuario_cad: (int) $this->ctx->user->getKey(),
            ref_cod_aluno: (int) $student->getKey(),
            aprovado: App_Model_MatriculaSituacao::EM_ANDAMENTO,
            ativo: 1,
            ano: (int) $d['ano'],
            ultima_matricula: 1,
            ref_cod_curso: (int) $class->ref_cod_curso,
            data_matricula: $d['data_ingresso'],
        );
        $registrationId = $legacy->cadastra();
        if (!$registrationId) {
            throw new \RuntimeException('o i-Educar recusou a matrícula');
        }
        $registration = LegacyRegistration::query()->findOrFail($registrationId);
        (new EnrollmentService($this->ctx->user))->enroll($registration, $class, new \DateTime($d['data_ingresso']));

        $linked = $this->ids->link('matricula', $row->external_id, (int) $registrationId, $this->batch->id);
        if ($linked !== (int) $registrationId) {
            throw new \RuntimeException("o número de matrícula {$row->external_id} já está ligado a outra matrícula");
        }

        return (int) $registrationId;
    }

    // ------------------------------------------------------------------ responsável

    private function writeGuardian(ImportRow $row): int
    {
        $d = $row->data;
        $studentPerson = $this->ids->find('pessoa_aluno', $d['codigo_aluno']);
        if (!$studentPerson) {
            throw new \RuntimeException("o aluno {$d['codigo_aluno']} ainda não foi gravado");
        }
        if (!$this->ctx->canManageNetwork && !$this->ctx->ownsPerson($studentPerson)) {
            throw new \RuntimeException('o aluno não está matriculado em escola que você opera');
        }
        $guardianId = $this->writePerson($row, 'pessoa_responsavel');

        if ($d['parentesco']) {
            $column = ['mae' => 'idpes_mae', 'pai' => 'idpes_pai', 'responsavel' => 'idpes_responsavel'][$d['parentesco']];
            $individual = LegacyIndividual::query()->findOrFail($studentPerson);
            if ((int) $individual->{$column} !== $guardianId) {
                $individual->{$column} = $guardianId;
                $individual->idpes_rev = $this->ctx->user->getKey();
                $individual->data_rev = now();
                $individual->operacao = 'A';
                $individual->save();
            }
            $type = ['mae' => 'm', 'pai' => 'p', 'responsavel' => 'r'][$d['parentesco']];
            LegacyStudent::query()->where('ref_idpes', $studentPerson)->whereNull('tipo_responsavel')->update(['tipo_responsavel' => $type]);
        }

        return $guardianId;
    }

    private function friendly(Throwable $e): string
    {
        $message = $e->getMessage();
        if (str_contains($message, 'SQLSTATE')) {
            return 'erro ao gravar no banco (detalhe técnico registrado no log). Revise a linha e tente novamente.';
        }

        return $message;
    }
}
