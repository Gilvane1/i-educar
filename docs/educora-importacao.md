# Educora — Importação de dados escolares (Excel e CSV)

Menu: **Configurações → Ferramentas → Importação de dados** (endereço `/educora/importacao`).

## Etapas na tela

1. **Escolher escola, ano, origem e arquivo.** A escola só aparece se o seu usuário puder operá-la.
   Gestão municipal (administrador/institucional) pode importar para a rede toda.
2. **Associar colunas.** Cada coluna do seu arquivo é ligada a um campo da Educora. A Educora já sugere
   pelo nome (ex.: "Educando", "Nome do estudante" → Nome completo). Marque "Salvar esta associação" para
   reutilizar na próxima vez (por rede e origem). As amostras mostram se acentos e colunas foram lidos certo.
3. **Conferir a prévia.** Contadores: Novos, Atualizações, Sem alteração, Revisar correspondência, Linhas com
   pendência, Não gravadas nesta versão e Exemplos ignorados. Atualizações mostram valor **atual → proposto**.
4. **Confirmar.** Só aqui algo é gravado. Se houver pendências, marque **"Importar apenas registros válidos"**.
5. **Resultado e pendências.** Baixe o relatório (Excel) com aba, linha, campo e orientação. Corrija e importe
   de novo: reimportar é seguro.

## O que é gravado nesta versão

| Aba | Gravação | Observação |
|---|---|---|
| Escolas | associa a escolas **já cadastradas** (INEP ou nome) | não cria escola nova |
| Profissionais | pessoa + servidor | inclui merendeiras, porteiros, limpeza, vigilantes, terceirizados etc. **Não cria conta de acesso** |
| Vínculos | lotação (servidor_alocacao) + função | uma linha por escola/função; funções e categorias novas são criadas pela gestão municipal |
| Alunos | pessoa + aluno | |
| Responsáveis | pessoa + vínculo mãe/pai/responsável do aluno | telefone importado **não** ativa envio |
| Turmas | associação a turma **já cadastrada** (escola + ano + nome) | não cria turma: cadastre no i-Educar |
| Matrículas | **cria** matrícula em curso + enturmação (rotinas oficiais: ano letivo, vaga) | só para aluno sem matrícula em curso no ano; transferência/remanejamento pela tela |

PDF: extração ainda não disponível (sem leitor de PDF/OCR local nesta instalação). Use o modelo Excel.
Nenhum documento é enviado a serviço externo.

## Proteções

- Reconhecimento por **rede + origem + tipo + código de origem** (`educora_external_ids`). O mesmo código em
  outra rede ou origem é outro registro.
- Nunca une pessoas só pelo nome: mesmo nome (e nascimento) sem código/CPF vai para **revisão humana**.
- CPF válido e já cadastrado associa a pessoa existente (avisado na prévia).
- Célula vazia preserva o valor existente. Ausência de um aluno/vínculo na planilha nova **não** apaga nada.
- Reimportar o mesmo arquivo (mesmo com outro nome) não duplica; o sistema avisa que o conteúdo já foi importado.
- Duplo clique em "Confirmar" e reinício do processamento não duplicam (trava no banco + linhas marcadas).
- Se os cadastros mudarem entre a prévia e a confirmação, a prévia é refeita e pede nova confirmação.
- Operador de escola: linha de outra unidade vira pendência (nunca é redirecionada).
- Arquivos ficam em `storage/app/educora-private` (fora da pasta pública, sem endereço web). Limite: 10 MB e
  5.000 linhas por aba. Relatórios gravam tudo como texto (nada vira fórmula no Excel).

## Comandos (PowerShell, Docker Desktop aberto)

```powershell
cd c:\Escolar\i-educar
# testes automáticos (dados fictícios, nada fica gravado)
docker compose exec php php -d memory_limit=512M artisan educora:importacao cenarios
# planilha fictícia preenchida (Ana em duas escolas, homônimos, terceirizados...)
docker compose exec php php artisan educora:importacao modelo-ficticio --destino=/var/www/ieducar/storage/app/educora-private/modelo-educora-ficticio.xlsx
```

## Pendências conhecidas

- **Criação de turmas** por planilha (exige curso, série, turno, regra e componentes) e transferência/remanejamento por planilha.
- Extração de **PDF** (precisa de ferramenta local de leitura de PDF/OCR).
- O processamento roda na hora (fila `sync` no `.env`); em servidor com muitos dados, usar `QUEUE_CONNECTION=redis` com o Horizon.
