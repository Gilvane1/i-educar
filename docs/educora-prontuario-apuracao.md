# Educora — Prontuário do aluno e Apuração de ocorrências

Menus: **Escola > Documentos > Prontuário do aluno** (`/educora/prontuario`) e **Apuração de ocorrências**
(`/educora/apuracao`, acesso restrito).

## Prontuário (8 abas)

| Aba | Fonte | Observação |
|---|---|---|
| Identificação e responsáveis | cadastro i-Educar | o i-Educar não distingue "contato de emergência" de "autorizado a receber documentos": aparece como não informado |
| Trajetória escolar | matrículas e enturmações (inclusive encerradas, transferências, remanejamentos) | histórico preservado ao mudar de escola |
| Vida acadêmica | notas e faltas do i-Educar (lançadas no i-Diário e sincronizadas) | sem lançamentos: "dados pendentes de atualização" — nunca zero/ausência |
| Acompanhamento pedagógico | `educora_pedagogical_notes` (novo) | orientação visível ao professor da turma; relatório reservado e anexos só no perfil restrito |
| Família e atendimentos | Assistente de Secretaria | convocação enviada ≠ atendimento realizado |
| Documentos | Assistente de Secretaria | versão emitida, cancelados e substituídos |
| Ocorrências e encaminhamentos | Apuração | só com permissão restrita e só da escola de origem do caso |
| Linha do tempo | todas as anteriores | filtros por ano e tipo; inclui conquistas e apoios; sem rótulos de comportamento |

**Extrato**: finalidade, período e seções (identificação, trajetória, vida acadêmica, documentos) → prévia → PDF.
Ocorrências, anotações reservadas e anexos nunca entram no extrato.

**Papéis**: secretaria/escola (escola atual do aluno), restrito (permissão de apuração), professor com vínculo ativo
na turma (`modules.professor_turma`) — este vê só as orientações pedagógicas.

## Apuração (fluxo)

1. Registro inicial (observado / relato de terceiros / não confirmado), correções com histórico.
2. Triagem: solicitar informações, corrigir identificação, acompanhamento, arquivar (com justificativa) ou propor apuração.
   Proteção imediata conforme o protocolo da rede, sem esperar o fim.
3. Abertura formal com protocolo **somente** quando a Secretaria Municipal configurou o rito (nome, norma, prazos).
4. Comunicação individual; envio, entrega, ciência e manifestação são registros distintos. Ciência ≠ concordância.
5. Instrução com autoria, data e origem; vista/cópia por envolvido com nomes de outros estudantes ocultos.
6. Decisão humana por estudante (inclui "fato não confirmado", "sem atribuição", "arquivamento", "identificação incorreta");
   revisão preserva a versão anterior (restrita); recurso quando previsto.
7. Encerramento e acompanhamento. Nada disso altera nota, frequência ou matrícula. Trilha de quem consultou/exportou/alterou.

## Configurações que a Secretaria Municipal precisa definir

Nome oficial do procedimento, norma/regimento e versão, prazo de manifestação, previsão e prazo de recurso,
autoridade revisora, protocolo de proteção imediata, regras de guarda e destinação dos registros, e quem recebe
as permissões "Prontuário do aluno" e "Apuração de ocorrências".

## Testes

```powershell
cd c:\Escolar\i-educar
docker compose exec php php -d memory_limit=512M artisan educora:prontuario cenarios   # 21 cenários (A–F)
```

Pendente: o PEI e outros registros pedagógicos do i-Diário não são trazidos (não há integração para isso);
a guarda/destinação automática de registros ainda não é aplicada (só registrada na configuração).
