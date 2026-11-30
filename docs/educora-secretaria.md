# Educora — Assistente de Secretaria

Menu: **Escola > Documentos > Assistente de Secretaria** (`/educora/secretaria`). Documentos restritos
(registro interno de ocorrência, revisão, contracheques) exigem a permissão "Assistente de Secretaria:
documentos restritos".

Fluxo: escolher documento → selecionar aluno (só das suas escolas) ou unidade → preencher → ver pendências
(o que falta e onde corrigir) → pré-visualizar → **Emitir PDF** (A4). Rascunhos podem ser retomados
("Meus rascunhos"); ocorrências passam por "Aguardando revisão".

## Catálogo

| Nº | Documento | Situação nesta instalação |
|---|---|---|
| 01 | Declaração escolar (matrícula, frequência, comparecimento) | funcional; frequência exige faltas consolidadas no i-Educar |
| 02 | Ofício (numerado) | funcional |
| 03 | Contracheque (2ª via) | importação do PDF **oficial** da folha; sem fonte: "Fonte de folha não configurada" |
| 04 | Ata (reunião pedagógica, conselho escolar, conselho de classe) | funcional, rascunho durante a reunião, várias páginas |
| 05 | Memorando (numerado) | funcional |
| 06 | Histórico escolar | **depende do pacote oficial de relatórios do i-Educar (não instalado)** |
| 07 | Ficha individual | **depende do pacote oficial de relatórios** |
| 08 | Boletim | **depende do pacote oficial de relatórios** |
| 09 | Guia de transferência | funcional; não encerra a matrícula |
| 10 | Requerimento (matrícula, transferência, 2ª via, outro) | funcional |
| 11 | Comprovante de protocolo | funcional, ligado ao requerimento |
| 12 | Termo de responsabilidade (livro, equipamento, material) | funcional, com espaço de devolução |
| 13 | Autorização do responsável | funcional; começa "aguardando resposta"; resposta registrada à parte |
| 14 | Convocação para reunião (via individual) | funcional |
| 15 | Ficha de atendimento ao responsável | funcional |
| 16 | Ocorrência: registro interno + "Comunicado ao responsável sobre ocorrência escolar" | funcional; via da família só com dados do próprio aluno; entrega, ciência e manifestação separadas |

## Regras

- Dados do aluno vêm da matrícula no i-Educar (nome, nascimento, série, turma, turno, ano, responsável).
  Nada é preenchido com dado fictício: o que faltar aparece como pendência com o local de correção.
- Número só na emissão, por escola/tipo/ano, com trava no banco (duas emissões simultâneas não repetem).
- A versão emitida (HTML e PDF) fica guardada: mudar turma, diretor ou modelo não altera o documento.
  Segunda via = o mesmo PDF emitido. Cancelamento exige motivo; substituição gera novo documento ligado.
- Ocorrência: registrar não aplica penalidade; medida disciplinar depende de decisão humana registrada à parte.
  A via da família é bloqueada se citar outro estudante envolvido.
- Sem IA: não há integração de IA autorizada; nenhum dado pessoal é enviado a serviço externo.
- Arquivos em `storage/app/educora-private` (sem endereço público). PDF gerado sem buscar recursos externos.

## Comandos

```powershell
cd c:\Escolar\i-educar
docker compose exec php php -d memory_limit=512M artisan educora:secretaria cenarios   # 24 cenários
```

## Pendências

- Instalar o pacote de relatórios oficiais do i-Educar (histórico, ficha individual, boletim).
- Integração da folha de pagamento (hoje: importação manual do PDF oficial).
- Assinatura digital: não integrada (o documento não afirma assinatura digital).
