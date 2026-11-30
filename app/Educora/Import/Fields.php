<?php

namespace App\Educora\Import;

use Illuminate\Support\Str;

/**
 * Catálogo dos tipos de dado importáveis, seus campos e nomes alternativos de coluna.
 * "writable" indica se esta versão grava o tipo; os demais são apenas validados e
 * ficam como pendência explícita.
 */
class Fields
{
    public const CATEGORIES = [
        'escolas' => [
            'label' => 'Escolas',
            'sheet' => 'Escolas',
            'writable' => true,
            'help' => 'Associa as escolas da planilha às escolas já cadastradas no i-Educar (não cria escolas novas).',
            'fields' => [
                'codigo_origem' => ['Código da escola na origem', true, ['codigo escola', 'cod escola', 'id escola', 'codigo', 'codigo origem']],
                'nome' => ['Nome da escola', true, ['nome', 'escola', 'unidade', 'nome da escola', 'unidade escolar']],
                'municipio' => ['Município', false, ['municipio', 'cidade']],
                'codigo_inep' => ['Código INEP', false, ['inep', 'codigo inep', 'cod inep']],
            ],
        ],
        'profissionais' => [
            'label' => 'Profissionais e colaboradores',
            'sheet' => 'Profissionais',
            'writable' => true,
            'help' => 'Pessoas que trabalham na rede: professores, gestão, secretaria, merendeiras, porteiros, limpeza, vigilantes, monitores, cuidadores, estagiários e terceirizados. Não cria conta de acesso.',
            'fields' => [
                'codigo_origem' => ['Código do profissional na origem', true, ['codigo', 'codigo profissional', 'cod servidor', 'codigo servidor', 'id', 'codigo colaborador', 'matricula sistema']],
                'nome' => ['Nome completo', true, ['nome', 'nome completo', 'servidor', 'profissional', 'colaborador', 'funcionario', 'nome do servidor']],
                'nome_social' => ['Nome social ou preferido', false, ['nome social', 'nome preferido', 'apelido']],
                'data_nascimento' => ['Data de nascimento', false, ['nascimento', 'data nascimento', 'data de nascimento', 'dt nasc', 'aniversario']],
                'sexo' => ['Sexo (F ou M)', false, ['sexo', 'genero']],
                'cpf' => ['CPF', false, ['cpf']],
                'telefone' => ['Celular (com DDD)', false, ['telefone', 'celular', 'whatsapp', 'fone', 'contato']],
                'matricula_funcional' => ['Matrícula funcional', false, ['matricula funcional', 'matricula', 'registro funcional']],
            ],
        ],
        'vinculos' => [
            'label' => 'Vínculos (lotação e função)',
            'sheet' => 'Vínculos',
            'writable' => true,
            'help' => 'Onde e em que função cada profissional atua. Uma pessoa pode ter vários vínculos (escolas ou funções diferentes).',
            'fields' => [
                'codigo_profissional' => ['Código do profissional', true, ['codigo profissional', 'codigo servidor', 'codigo', 'profissional']],
                'escola' => ['Escola (código INEP, código i-Educar ou código da aba Escolas)', true, ['escola', 'codigo escola', 'unidade', 'inep escola', 'lotacao']],
                'funcao' => ['Função', true, ['funcao', 'cargo', 'funcao exercida', 'atividade']],
                'categoria' => ['Categoria do vínculo (efetivo, contratado, terceirizado, estagiário...)', false, ['vinculo', 'tipo vinculo', 'categoria', 'regime']],
                'ano' => ['Ano letivo', false, ['ano', 'ano letivo']],
                'data_inicio' => ['Início', false, ['inicio', 'data inicio', 'admissao', 'data admissao', 'entrada']],
                'data_termino' => ['Término', false, ['termino', 'data termino', 'saida', 'data saida', 'fim']],
                'situacao' => ['Situação (ativo ou encerrado)', false, ['situacao', 'status', 'ativo']],
                'carga_horaria' => ['Carga horária semanal (horas)', false, ['carga horaria', 'ch', 'horas']],
                'turno' => ['Turno (matutino, vespertino, noturno, integral)', false, ['turno', 'periodo']],
            ],
        ],
        'alunos' => [
            'label' => 'Alunos',
            'sheet' => 'Alunos',
            'writable' => true,
            'help' => 'Cadastro do aluno (pessoa + aluno). A matrícula é tratada em outra aba.',
            'fields' => [
                'codigo_origem' => ['Código do aluno na origem', true, ['codigo', 'codigo aluno', 'cod aluno', 'id aluno', 'matricula aluno', 'ra']],
                'nome' => ['Nome completo', true, ['nome', 'nome completo', 'educando', 'nome do estudante', 'nome do aluno', 'aluno', 'estudante']],
                'data_nascimento' => ['Data de nascimento', true, ['nascimento', 'data nascimento', 'data de nascimento', 'dt nasc']],
                'nome_social' => ['Nome social', false, ['nome social']],
                'sexo' => ['Sexo (F ou M)', false, ['sexo', 'genero']],
                'cpf' => ['CPF', false, ['cpf']],
            ],
        ],
        'responsaveis' => [
            'label' => 'Responsáveis',
            'sheet' => 'Responsáveis',
            'writable' => true,
            'help' => 'Responsáveis vinculados ao aluno. Importar um telefone não ativa nenhum envio automático.',
            'fields' => [
                'codigo_aluno' => ['Código do aluno', true, ['codigo aluno', 'cod aluno', 'aluno', 'educando']],
                'codigo_responsavel' => ['Código do responsável na origem', true, ['codigo responsavel', 'cod responsavel', 'id responsavel']],
                'nome' => ['Nome do responsável', true, ['nome', 'nome responsavel', 'responsavel', 'nome do responsavel']],
                'parentesco' => ['Vínculo com o aluno (mãe, pai ou outro)', true, ['parentesco', 'vinculo', 'tipo vinculo', 'relacao']],
                'telefone' => ['Celular (com DDD)', false, ['telefone', 'celular', 'whatsapp', 'fone']],
                'cpf' => ['CPF', false, ['cpf']],
                'data_nascimento' => ['Data de nascimento', false, ['nascimento', 'data nascimento']],
            ],
        ],
        'turmas' => [
            'label' => 'Turmas',
            'sheet' => 'Turmas',
            'writable' => true,
            'help' => 'Associa cada turma da planilha a uma turma já cadastrada no i-Educar (mesma escola, ano e nome). Não cria turmas: cadastre-as no i-Educar.',
            'fields' => [
                'codigo_escola' => ['Código da escola', true, ['codigo escola', 'escola']],
                'ano' => ['Ano letivo', true, ['ano', 'ano letivo']],
                'codigo_turma' => ['Código da turma na origem', true, ['codigo turma', 'turma codigo', 'cod turma']],
                'serie' => ['Etapa/série', true, ['serie', 'etapa', 'ano escolar']],
                'nome' => ['Nome da turma', true, ['nome', 'turma', 'nome turma']],
                'turno' => ['Turno', true, ['turno', 'periodo']],
            ],
        ],
        'matriculas' => [
            'label' => 'Matrículas',
            'sheet' => 'Matrículas',
            'writable' => true,
            'help' => 'Cria matrícula em curso e enturmação para alunos sem matrícula em curso no ano (regras do i-Educar: ano letivo e vaga). Transferência, remanejamento e outras situações: pela tela de matrícula.',
            'fields' => [
                'codigo_aluno' => ['Código do aluno', true, ['codigo aluno', 'aluno']],
                'codigo_escola' => ['Escola', true, ['escola', 'codigo escola']],
                'ano' => ['Ano letivo', true, ['ano', 'ano letivo']],
                'turma' => ['Turma', true, ['turma', 'codigo turma']],
                'numero_matricula' => ['Número da matrícula', false, ['numero matricula', 'matricula']],
                'situacao' => ['Situação', false, ['situacao', 'status']],
                'data_ingresso' => ['Data de ingresso', false, ['data ingresso', 'ingresso', 'data matricula']],
            ],
        ],
    ];

    /** Ordem de processamento (dependências primeiro). */
    public const ORDER = ['escolas', 'profissionais', 'vinculos', 'alunos', 'turmas', 'matriculas', 'responsaveis'];

    public static function category(string $key): array
    {
        return self::CATEGORIES[$key] ?? throw new \InvalidArgumentException("Tipo de dado desconhecido: {$key}");
    }

    public static function fields(string $category): array
    {
        return self::category($category)['fields'];
    }

    public static function required(string $category): array
    {
        return array_keys(array_filter(self::fields($category), fn ($f) => $f[1]));
    }

    public static function normalizeHeader(?string $header): string
    {
        $h = Str::lower(Str::ascii((string) $header));
        $h = preg_replace('/\(.*?\)|\*/', ' ', $h);
        $h = preg_replace('/[^a-z0-9]+/', ' ', $h);

        return trim(preg_replace('/\s+/', ' ', $h));
    }

    /** Descobre o tipo de dado pelo nome da aba (modelo Educora ou parecido). */
    public static function categoryForSheet(string $sheet): ?string
    {
        $n = self::normalizeHeader($sheet);
        foreach (self::CATEGORIES as $key => $def) {
            if ($n === self::normalizeHeader($def['sheet']) || $n === $key) {
                return $key;
            }
        }

        return null;
    }

    /** Sugere o mapeamento coluna do arquivo -> campo, pelo nome do cabeçalho. */
    public static function suggest(string $category, array $headers): array
    {
        $mapping = [];
        $used = [];
        foreach (self::fields($category) as $field => [$label, $required, $synonyms]) {
            $candidates = array_merge([$field, self::normalizeHeader($label)], $synonyms);
            foreach ($headers as $index => $header) {
                if (isset($used[$index])) {
                    continue;
                }
                $n = self::normalizeHeader($header);
                if ($n !== '' && in_array($n, array_map([self::class, 'normalizeHeader'], $candidates), true)) {
                    $mapping[$field] = $index;
                    $used[$index] = true;
                    break;
                }
            }
        }

        return $mapping;
    }
}
