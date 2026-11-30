<?php

namespace App\Educora\Import;

use App\Models\LegacyBondType;
use App\Models\LegacyRole;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * O que o usuário pode fazer nesta importação: rede (instituição), escolas permitidas,
 * escola escolhida e índices de escolas, funções e categorias de vínculo.
 */
class Context
{
    public int $institutionId;

    /** @var array<int, array{id:int, name:string, inep:?string}> */
    public array $schools = [];

    /** @var int[] */
    public array $allowedSchoolIds = [];

    public ?int $selectedSchoolId;

    public bool $canManageNetwork;

    private array $schoolByKey = [];

    private ?array $roles = null;

    private ?array $bonds = null;

    public function __construct(public User $user, ?int $selectedSchoolId = null, ?int $institutionId = null)
    {
        $this->institutionId = $institutionId
            ?? (int) (DB::table('pmieducar.usuario')->where('cod_usuario', $user->getKey())->value('ref_cod_instituicao')
                ?: DB::table('pmieducar.instituicao')->where('ativo', 1)->orderBy('cod_instituicao')->value('cod_instituicao'));
        $this->canManageNetwork = $user->isAdmin() || $user->isInstitutional();

        $rows = DB::table('pmieducar.escola as e')
            ->leftJoin('modules.educacenso_cod_escola as i', 'i.cod_escola', '=', 'e.cod_escola')
            ->where('e.ref_cod_instituicao', $this->institutionId)
            ->where('e.ativo', 1)
            ->selectRaw('e.cod_escola as id, relatorio.get_nome_escola(e.cod_escola) as name, i.cod_escola_inep::text as inep')
            ->orderBy('name')
            ->get();

        foreach ($rows as $row) {
            $this->schools[(int) $row->id] = ['id' => (int) $row->id, 'name' => (string) $row->name, 'inep' => $row->inep];
            $this->schoolByKey['id:' . $row->id] = (int) $row->id;
            if ($row->inep) {
                $this->schoolByKey['inep:' . $row->inep] = (int) $row->id;
            }
            $this->schoolByKey['nome:' . Values::key($row->name)] = (int) $row->id;
        }

        $this->allowedSchoolIds = $this->canManageNetwork
            ? array_keys($this->schools)
            : $user->schools()->pluck('cod_escola')->map(fn ($id) => (int) $id)->intersect(array_keys($this->schools))->values()->all();

        $this->selectedSchoolId = $selectedSchoolId && in_array($selectedSchoolId, $this->allowedSchoolIds, true)
            ? $selectedSchoolId
            : null;
    }

    private array $ownsCache = [];

    /**
     * A pessoa "pertence" ao usuário quando tem vínculo de trabalho, matrícula ou é responsável
     * de aluno matriculado em escola que ele opera; ou foi importada por lote dessas escolas.
     * Gestão municipal: basta pertencer à rede (servidor da instituição ou importada pela rede).
     */
    public function ownsPerson(int $personId): bool
    {
        if (array_key_exists($personId, $this->ownsCache)) {
            return $this->ownsCache[$personId];
        }
        $schools = $this->allowedSchoolIds ?: [0];

        $owned = DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', $personId)->whereIn('ref_cod_escola', $schools)->exists()
            || DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
                ->where('a.ref_idpes', $personId)->whereIn('m.ref_ref_cod_escola', $schools)->exists()
            || DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
                ->join('cadastro.fisica as f', 'f.idpes', '=', 'a.ref_idpes')->whereIn('m.ref_ref_cod_escola', $schools)
                ->where(fn ($q) => $q->where('f.idpes_mae', $personId)->orWhere('f.idpes_pai', $personId)->orWhere('f.idpes_responsavel', $personId))
                ->exists()
            || DB::table('educora_external_ids as x')->join('educora_import_batches as b', 'b.id', '=', 'x.batch_id')
                ->where('x.institution_id', $this->institutionId)->where('x.internal_id', $personId)
                ->where('x.record_type', 'like', 'pessoa_%')
                ->when(!$this->canManageNetwork, fn ($q) => $q->whereIn('b.school_id', $schools))
                ->exists();

        if (!$owned && $this->canManageNetwork) {
            $owned = DB::table('pmieducar.servidor')->where('cod_servidor', $personId)->where('ref_cod_instituicao', $this->institutionId)->exists();
        }

        return $this->ownsCache[$personId] = $owned;
    }

    public function canUseSchool(int $schoolId): bool
    {
        if (!in_array($schoolId, $this->allowedSchoolIds, true)) {
            return false;
        }

        return $this->selectedSchoolId === null || $this->selectedSchoolId === $schoolId;
    }

    /** Resolve código INEP, código do i-Educar ou nome exato. */
    public function findSchool(?string $value): ?int
    {
        $v = Values::text($value);
        if ($v === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $v);
        if ($digits !== '' && $digits === $v) {
            return $this->schoolByKey['inep:' . $v] ?? $this->schoolByKey['id:' . (int) $v] ?? null;
        }

        return $this->schoolByKey['nome:' . Values::key($v)] ?? null;
    }

    public function schoolName(int $id): string
    {
        return $this->schools[$id]['name'] ?? "escola {$id}";
    }

    public function findRole(?string $value): ?int
    {
        $this->roles ??= $this->loadIndex(
            LegacyRole::query()->where('ref_cod_instituicao', $this->institutionId)->where('ativo', 1)->orderBy('cod_funcao')->get(['cod_funcao', 'nm_funcao', 'abreviatura']),
            'cod_funcao',
            ['nm_funcao', 'abreviatura']
        );

        return $this->roles[Values::key($value)] ?? null;
    }

    public function findBond(?string $value): ?int
    {
        $this->bonds ??= $this->loadIndex(LegacyBondType::query()->orderBy('cod_funcionario_vinculo')->get(['cod_funcionario_vinculo', 'nm_vinculo', 'abreviatura']), 'cod_funcionario_vinculo', ['nm_vinculo', 'abreviatura']);

        return $this->bonds[Values::key($value)] ?? null;
    }

    public function forgetIndexes(): void
    {
        $this->roles = null;
        $this->bonds = null;
    }

    private function loadIndex($items, string $idField, array $nameFields): array
    {
        $index = [];
        foreach ($items as $item) {
            foreach ($nameFields as $field) {
                $key = Values::key($item->{$field});
                if ($key !== '') {
                    // "Diretor(a) Escolar" vira "diretor escolar"; aceita também "diretora escolar",
                    // "diretor" e "diretora" (primeira palavra sozinha).
                    $words = explode(' ', $key);
                    $rest = implode(' ', array_slice($words, 1));
                    $shortOk = in_array($rest, ['', 'escolar', 'pedagogico', 'educacional'], true);
                    $feminine = preg_match('/(or|eiro|ario|ico|ogo)$/', $words[0])
                        ? preg_replace(['/or$/', '/o$/'], ['ora', 'a'], $words[0])
                        : null;
                    $variants = [$key];
                    if ($feminine) {
                        $variants[] = trim($feminine . ' ' . $rest);
                    }
                    if ($shortOk) {
                        $variants[] = $words[0];
                        if ($feminine) {
                            $variants[] = $feminine;
                        }
                    }
                    foreach ($variants as $variant) {
                        $index[$variant] ??= (int) $item->{$idField};
                    }
                }
            }
        }

        return $index;
    }
}
