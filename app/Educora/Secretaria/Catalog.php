<?php

namespace App\Educora\Secretaria;

use iEducar\Community\Reports\Providers\ReportsServiceProvider;

/**
 * Catálogo dos 16 documentos. Campos "auto" vêm do i-Educar (não são redigitados);
 * campos "manual" são preenchidos no formulário. {{campo}} no texto é substituído na emissão.
 * "availability" != null: o modelo não é gerado pela Educora (recurso faltante ou relatório oficial em "official").
 */
class Catalog
{
    public const STUDENT_AUTO = ['nome_aluno', 'data_nascimento', 'codigo_aluno', 'matricula', 'turma', 'serie', 'curso', 'turno', 'ano_letivo', 'situacao_matricula', 'data_matricula', 'nome_responsavel'];

    public static function all(): array
    {
        $a = fn (string $label) => ['label' => $label, 'type' => 'auto'];
        $t = fn (string $label, bool $req = true, string $type = 'text') => ['label' => $label, 'type' => $type, 'required' => $req];
        // Histórico, ficha e boletim saem SEMPRE do relatório oficial do i-Educar (pacote de relatórios),
        // nunca de uma versão própria da Educora. Instalado: o catálogo leva direto ao relatório oficial.
        $oficial = self::officialReportsInstalled();
        $dep = fn (string $relatorio, string $semPacote) => $oficial
            ? "Emitido pelo relatório oficial do i-Educar ({$relatorio}), que respeita a regra de avaliação da rede. A Educora não gera uma versão própria."
            : $semPacote;

        return [
            'declaracao' => [
                'code' => '01', 'name' => 'Declaração escolar', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'recipient' => 'Família, empregador, órgão público ou quem a solicitar', 'issuer' => 'Secretaria escolar',
                'signature' => ['Secretário(a) escolar', 'Diretor(a)'],
                'variants' => ['matricula' => 'Matrícula', 'frequencia' => 'Frequência', 'comparecimento' => 'Comparecimento'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'data_nascimento' => $a('Nascimento'), 'matricula' => $a('Matrícula'),
                    'serie' => $a('Etapa/série'), 'turma' => $a('Turma'), 'turno' => $a('Turno'), 'ano_letivo' => $a('Ano letivo'),
                    'finalidade' => $t('Finalidade (opcional)', false),
                    'periodo_inicio' => $t('Período: de', true, 'date') + ['variants' => ['frequencia']],
                    'periodo_fim' => $t('Período: até', true, 'date') + ['variants' => ['frequencia']],
                    'data_atendimento' => $t('Data do comparecimento', true, 'date') + ['variants' => ['comparecimento']],
                    'horario_inicio' => $t('Chegada', true, 'time') + ['variants' => ['comparecimento']],
                    'horario_fim' => $t('Saída', true, 'time') + ['variants' => ['comparecimento']],
                    'nome_comparecente' => $t('Quem compareceu', true) + ['variants' => ['comparecimento']],
                    'finalidade_atendimento' => $t('Finalidade do atendimento', true) + ['variants' => ['comparecimento']],
                ],
                'body' => [
                    'matricula' => 'Declaramos, para os devidos fins, que {{nome_aluno}}, nascido(a) em {{data_nascimento}}, está regularmente matriculado(a) nesta unidade escolar no ano letivo de {{ano_letivo}}, cursando {{serie}}, turma {{turma}}, turno {{turno}}, sob a matrícula nº {{matricula}}.{{finalidade_frase}}',
                    'frequencia' => 'Declaramos, para os devidos fins, que {{nome_aluno}}, matrícula nº {{matricula}}, cursando {{serie}}, turma {{turma}}, no ano letivo de {{ano_letivo}}, registrou frequência de {{frequencia_percentual}} no período de {{periodo_inicio}} a {{periodo_fim}}, conforme registros consolidados desta unidade escolar.{{finalidade_frase}}',
                    'comparecimento' => 'Declaramos que {{nome_comparecente}} compareceu a esta unidade escolar em {{data_atendimento}}, das {{horario_inicio}} às {{horario_fim}}, para {{finalidade_atendimento}}, referente ao(à) aluno(a) {{nome_aluno}}, matrícula nº {{matricula}}.',
                ],
            ],
            'oficio' => [
                'code' => '02', 'name' => 'Ofício', 'version' => 1, 'subject' => 'livre', 'numbered' => true,
                'recipient' => 'Órgão ou autoridade externa', 'issuer' => 'Direção', 'signature' => ['Signatário'],
                'fields' => [
                    'destinatario' => $t('Destinatário'), 'cargo_destinatario' => $t('Cargo do destinatário'), 'assunto' => $t('Assunto'),
                    'corpo' => $t('Texto do ofício', true, 'textarea'), 'anexos' => $t('Anexos (opcional)', false), 'signatario' => $t('Signatário (nome e cargo)'),
                ],
                'body' => "A(o) Sr(a). {{destinatario}}\n{{cargo_destinatario}}\n\nAssunto: {{assunto}}\n\n{{corpo}}\n\n{{anexos_frase}}Atenciosamente,",
            ],
            'contracheque' => [
                'code' => '03', 'name' => 'Contracheque (2ª via)', 'version' => 1, 'subject' => 'servidor', 'numbered' => false, 'restricted' => true,
                'recipient' => 'Próprio servidor', 'issuer' => 'Setor de pessoal (fonte oficial da folha)', 'signature' => [],
                'special' => 'payslip', 'fields' => [], 'body' => '',
            ],
            'ata' => [
                'code' => '04', 'name' => 'Ata', 'version' => 1, 'subject' => 'livre', 'numbered' => true,
                'recipient' => 'Registro da unidade escolar', 'issuer' => 'Secretário(a) da reunião', 'signature' => ['Presidente da reunião', 'Secretário(a) da reunião'],
                'variants' => ['reuniao_pedagogica' => 'Reunião pedagógica', 'conselho_escolar' => 'Conselho escolar', 'conselho_classe' => 'Conselho de classe'],
                'fields' => [
                    'data' => $t('Data', true, 'date'), 'horario' => $t('Horário', true, 'time'), 'local' => $t('Local'),
                    'pauta' => $t('Pauta', true, 'textarea'), 'participantes' => $t('Participantes', true, 'textarea'),
                    'deliberacoes' => $t('Deliberações', true, 'textarea'), 'encaminhamentos' => $t('Encaminhamentos', false, 'textarea'),
                ],
                'body' => "Aos {{data}}, às {{horario}}, em {{local}}, realizou-se a {{variante}}, com a presença de: {{participantes}}.\n\nPauta:\n{{pauta}}\n\nDeliberações:\n{{deliberacoes}}\n\nEncaminhamentos:\n{{encaminhamentos}}\n\nNada mais havendo a tratar, encerrou-se a reunião, da qual se lavrou a presente ata, que vai assinada pelos presentes.",
            ],
            'memorando' => [
                'code' => '05', 'name' => 'Memorando', 'version' => 1, 'subject' => 'livre', 'numbered' => true,
                'recipient' => 'Setor interno', 'issuer' => 'Setor de origem', 'signature' => ['Responsável'],
                'fields' => [
                    'setor_origem' => $t('Setor de origem'), 'setor_destino' => $t('Setor de destino'), 'assunto' => $t('Assunto'),
                    'texto' => $t('Texto', true, 'textarea'), 'data' => $t('Data', true, 'date'), 'responsavel' => $t('Responsável'),
                ],
                'body' => "De: {{setor_origem}}\nPara: {{setor_destino}}\nData: {{data}}\nAssunto: {{assunto}}\n\n{{texto}}\n\n{{responsavel}}",
            ],
            'historico' => [
                'code' => '06', 'name' => 'Histórico escolar', 'version' => 1, 'subject' => 'aluno', 'numbered' => false,
                'recipient' => 'Família e escola de destino', 'issuer' => 'Secretaria escolar', 'signature' => [],
                'availability' => $dep('Histórico escolar', 'Usa o relatório OFICIAL de histórico do i-Educar, que não está instalado nesta instalação (pacote de relatórios). Para evitar duas versões com resultados diferentes, a Educora não gera um histórico próprio.'),
                'official' => $oficial ? '/module/Reports/SchoolHistory' : null,
                'fields' => [], 'body' => '',
            ],
            'ficha_individual' => [
                'code' => '07', 'name' => 'Ficha individual do aluno', 'version' => 1, 'subject' => 'aluno', 'numbered' => false,
                'recipient' => 'Uso escolar', 'issuer' => 'Secretaria escolar', 'signature' => [],
                'availability' => $dep('Ficha do aluno', 'Usa o relatório oficial de ficha individual do i-Educar (pacote de relatórios não instalado).'),
                'official' => $oficial ? '/module/Reports/StudentSheet' : null,
                'fields' => [], 'body' => '',
            ],
            'boletim' => [
                'code' => '08', 'name' => 'Boletim escolar', 'version' => 1, 'subject' => 'aluno', 'numbered' => false,
                'recipient' => 'Família', 'issuer' => 'Secretaria escolar', 'signature' => [],
                'availability' => $dep('Boletim escolar', 'Usa o relatório oficial de boletim do i-Educar (pacote de relatórios não instalado), que respeita a regra de avaliação da rede.'),
                'official' => $oficial ? '/module/Reports/ReportCard' : null,
                'fields' => [], 'body' => '',
            ],
            'guia_transferencia' => [
                'code' => '09', 'name' => 'Guia de transferência escolar', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'recipient' => 'Escola de destino e família', 'issuer' => 'Secretaria escolar', 'signature' => ['Secretário(a) escolar', 'Diretor(a)'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'data_nascimento' => $a('Nascimento'), 'matricula' => $a('Matrícula'), 'serie' => $a('Etapa/série'),
                    'turma' => $a('Turma'), 'ano_letivo' => $a('Ano letivo'), 'nome_responsavel' => $a('Responsável'),
                    'escola_destino' => $t('Escola de destino (se conhecida)', false), 'documentos_entregues' => $t('Documentos entregues', true, 'textarea'),
                ],
                'body' => "Encaminhamos o(a) aluno(a) {{nome_aluno}}, nascido(a) em {{data_nascimento}}, matrícula nº {{matricula}}, que cursava {{serie}}, turma {{turma}}, no ano letivo de {{ano_letivo}}, {{destino_frase}}.\n\nResponsável: {{nome_responsavel}}.\n\nDocumentos entregues: {{documentos_entregues}}.\n\nEsta guia não encerra a matrícula: a movimentação é registrada no i-Educar.",
            ],
            'requerimento' => [
                'code' => '10', 'name' => 'Requerimento escolar', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'recipient' => 'Direção da unidade', 'issuer' => 'Solicitante (registrado pela secretaria)', 'signature' => ['Solicitante', 'Recebido por'],
                'variants' => ['matricula' => 'Matrícula', 'transferencia' => 'Transferência', 'segunda_via' => 'Segunda via', 'outro' => 'Outro'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'matricula' => $a('Matrícula'),
                    'solicitante' => $t('Quem solicita'), 'vinculo_solicitante' => $t('Vínculo com o aluno'), 'descricao' => $t('Descrição do pedido', true, 'textarea'),
                ],
                'body' => "{{solicitante}}, {{vinculo_solicitante}} do(a) aluno(a) {{nome_aluno}} (matrícula nº {{matricula}}), vem requerer: {{variante}}.\n\n{{descricao}}\n\nNestes termos, pede deferimento.",
            ],
            'protocolo' => [
                'code' => '11', 'name' => 'Comprovante de protocolo', 'version' => 1, 'subject' => 'aluno', 'numbered' => true, 'parent' => 'requerimento',
                'recipient' => 'Solicitante', 'issuer' => 'Secretaria escolar', 'signature' => ['Recebido por'],
                'fields' => [
                    'numero_requerimento' => ['label' => 'Requerimento', 'type' => 'parent'], 'assunto' => ['label' => 'Assunto', 'type' => 'parent'],
                    'forma_acompanhamento' => $t('Como acompanhar o pedido'),
                ],
                'body' => "Protocolamos nesta data o requerimento nº {{numero_requerimento}}, assunto: {{assunto}}, recebido nesta unidade escolar.\n\nAcompanhamento: {{forma_acompanhamento}}.",
            ],
            'termo_responsabilidade' => [
                'code' => '12', 'name' => 'Termo de responsabilidade', 'version' => 1, 'subject' => 'livre', 'numbered' => true,
                'recipient' => 'Partes do termo', 'issuer' => 'Secretaria escolar', 'signature' => ['Responsável pelo bem', 'Representante da escola'],
                'variants' => ['livro' => 'Empréstimo de livro', 'equipamento' => 'Empréstimo de equipamento', 'material' => 'Material escolar'],
                'fields' => [
                    'responsavel_nome' => $t('Quem recebe'), 'objeto' => $t('Objeto', true, 'textarea'),
                    'periodo_inicio' => $t('Período: de', true, 'date'), 'periodo_fim' => $t('Período: até', true, 'date'), 'condicoes' => $t('Condições', false, 'textarea'),
                ],
                'body' => "Eu, {{responsavel_nome}}, declaro ter recebido desta unidade escolar, a título de {{variante}}, o seguinte: {{objeto}}, pelo período de {{periodo_inicio}} a {{periodo_fim}}, comprometendo-me a devolvê-lo nas mesmas condições.\n\n{{condicoes}}\n\nDevolução: ____/____/______  Recebido por: ______________________",
            ],
            'autorizacao' => [
                'code' => '13', 'name' => 'Autorização do responsável', 'version' => 1, 'subject' => 'aluno', 'numbered' => true, 'response' => true,
                'recipient' => 'Responsável pelo aluno', 'issuer' => 'Escola', 'signature' => ['Responsável'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'turma' => $a('Turma'), 'nome_responsavel' => $a('Responsável'),
                    'atividade' => $t('Atividade'), 'local' => $t('Local'), 'data_atividade' => $t('Data', true, 'date'),
                ],
                'body' => "Solicitamos autorização para que o(a) aluno(a) {{nome_aluno}}, da turma {{turma}}, participe da atividade \"{{atividade}}\", em {{local}}, no dia {{data_atividade}}.\n\n(  ) AUTORIZO     (  ) NÃO AUTORIZO\n\nNome do responsável: {{nome_responsavel}}\n\nA simples emissão deste formulário não equivale à autorização: vale a resposta assinada e registrada pela escola.",
            ],
            'convocacao' => [
                'code' => '14', 'name' => 'Convocação para reunião', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'recipient' => 'Responsável pelo aluno (via individual)', 'issuer' => 'Direção ou coordenação', 'signature' => ['Direção'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'turma' => $a('Turma'), 'nome_responsavel' => $a('Responsável'),
                    'finalidade' => $t('Finalidade'), 'data' => $t('Data', true, 'date'), 'horario' => $t('Horário', true, 'time'), 'local' => $t('Local'),
                    'contato_escola' => $t('Contato da escola'),
                ],
                'body' => "Prezado(a) {{nome_responsavel}},\n\nConvidamos para comparecer à reunião sobre {{finalidade}}, referente ao(à) aluno(a) {{nome_aluno}}, turma {{turma}}, no dia {{data}}, às {{horario}}, em {{local}}.\n\nEm caso de impossibilidade, entre em contato: {{contato_escola}}.",
            ],
            'ficha_atendimento' => [
                'code' => '15', 'name' => 'Ficha de atendimento ao responsável', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'recipient' => 'Registro interno', 'issuer' => 'Quem atendeu', 'signature' => ['Responsável atendido', 'Profissional da escola'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'turma' => $a('Turma'), 'data' => $t('Data', true, 'date'), 'participantes' => $t('Participantes', true, 'textarea'),
                    'motivo' => $t('Motivo do atendimento'), 'resumo' => $t('Resumo', true, 'textarea'), 'providencias' => $t('Providências', false, 'textarea'),
                    'encaminhamentos' => $t('Encaminhamentos', false, 'textarea'), 'responsavel_retorno' => $t('Responsável pelo retorno', false), 'prazo_retorno' => $t('Prazo para retorno', false, 'date'),
                ],
                'body' => "Atendimento em {{data}} referente ao(à) aluno(a) {{nome_aluno}}, turma {{turma}}.\n\nParticipantes: {{participantes}}\nMotivo: {{motivo}}\n\nResumo:\n{{resumo}}\n\nProvidências:\n{{providencias}}\n\nEncaminhamentos:\n{{encaminhamentos}}\n\nRetorno: {{responsavel_retorno}} até {{prazo_retorno}}.",
            ],
            'ocorrencia' => [
                'code' => '16', 'name' => 'Notificação de ocorrência disciplinar — registro interno', 'version' => 1, 'subject' => 'aluno', 'numbered' => true,
                'restricted' => true, 'review' => true,
                'recipient' => 'Coordenação/direção (uso interno)', 'issuer' => 'Profissional que presenciou', 'signature' => ['Quem registrou', 'Coordenação/Direção'],
                'fields' => [
                    'nome_aluno' => $a('Aluno'), 'turma' => $a('Turma'), 'data' => $t('Data', true, 'date'), 'horario' => $t('Horário', true, 'time'), 'local' => $t('Local'),
                    'outros_envolvidos' => $t('Outros estudantes envolvidos (somente no registro interno)', false, 'textarea'),
                    'fatos_observados' => $t('Fatos observados diretamente', true, 'textarea'),
                    'relato_envolvidos' => $t('Relato do aluno ou dos envolvidos', false, 'textarea'),
                    'relato_terceiro' => ['label' => 'Informação relatada por terceiro', 'type' => 'checkbox'],
                    'versao_aluno_pendente' => ['label' => 'Versão do aluno ainda pendente', 'type' => 'checkbox'],
                    'providencias' => $t('Providências adotadas', false, 'textarea'),
                    'encaminhamento_pedagogico' => $t('Encaminhamento pedagógico', false, 'textarea'),
                    // Via da família (revisada): só dados do próprio aluno.
                    'descricao_familia' => $t('Descrição objetiva para a família (revisada)', false, 'textarea'),
                    'providencia_familia' => $t('Providência informada à família', false, 'textarea'),
                    'convite_familia' => $t('Convite para conversar (opcional)', false),
                    'contato_escola' => $t('Contato da escola', false),
                ],
                'body' => "Registro interno — {{data}}, {{horario}}, {{local}}.\nAluno(a): {{nome_aluno}} — turma {{turma}}.\nOutros envolvidos: {{outros_envolvidos}}\n\nFatos observados:\n{{fatos_observados}}\n\nRelato do aluno ou dos envolvidos:\n{{relato_envolvidos}}\n{{relato_terceiro_frase}}{{versao_pendente_frase}}\nProvidências adotadas:\n{{providencias}}\n\nEncaminhamento pedagógico:\n{{encaminhamento_pedagogico}}\n\nO registro da ocorrência, por si só, não aplica penalidade. Qualquer medida prevista no regimento depende de decisão humana registrada à parte.",
                'family_body' => "Comunicado ao responsável sobre ocorrência escolar\n\nAluno(a): {{nome_aluno}} — turma {{turma}}.\nData: {{data}}.\n\n{{descricao_familia}}\n\nProvidência adotada: {{providencia_familia}}\n\n{{convite_familia}}\n\nContato da escola: {{contato_escola}}\n\nCiência significa recebimento desta comunicação; não significa concordância.",
            ],
        ];
    }

    /** Pacote oficial de relatórios (portabilis/i-educar-reports-package) instalado e ligado. */
    public static function officialReportsInstalled(): bool
    {
        return class_exists(ReportsServiceProvider::class)
            && is_dir(base_path('ieducar/modules/Reports'));
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? abort(404, 'Modelo de documento inexistente.');
    }

    /** Campos que valem para a variante escolhida. */
    public static function fieldsFor(string $key, ?string $variant): array
    {
        return array_filter(self::get($key)['fields'], fn ($f) => !isset($f['variants']) || in_array($variant, $f['variants'], true));
    }
}
