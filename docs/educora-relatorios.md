# Educora — Relatórios oficiais do i-Educar (histórico, boletim, ficha, atestados)

Os relatórios em PDF vêm do pacote oficial **portabilis/i-educar-reports-package** (JasperReports).
A Educora usa uma cópia com correções em **Gilvane1/i-educar-reports-package**, branch `educora`.

## Instalação (já feita neste PC)

```powershell
cd c:\Escolar\i-educar
git clone --branch educora https://github.com/Gilvane1/i-educar-reports-package.git packages/portabilis/i-educar-reports-package
docker compose build php fpm horizon     # a imagem já traz Java 8 + fontes (docker/php/Dockerfile)
docker compose up -d
docker compose exec php composer plug-and-play
docker compose exec php php artisan community:reports:install   # liga, compila 119 modelos e migra
docker compose exec php php artisan vendor:publish --tag=reports-assets --ansi
```

## Por que precisou de correções

O pacote (branch 2.11, sem mudanças desde 2024) ficou para trás do i-Educar atual, que em 2026 removeu
visões e funções antigas. A Educora as recria sem mexer no núcleo:

- `database/migrations/2022_11_06_191999_educora_restaurar_funcoes_relatorio.php`: 16 funções `relatorio.*`
  (texto original recuperado do histórico do i-Educar) e a extensão `hstore` no esquema `relatorio`.
- `database/migrations/2026_11_30_000011_educora_visoes_compat_relatorios.php`: visões de endereço
  (`public.municipio`, `cadastro.endereco_pessoa`...), de módulos, auditoria e históricos; visões **vazias**
  para módulos retirados (complemento da escola e transporte escolar).
- `database/migrations/2026_11_30_000012_...`: desativa o menu de "Distribuição de uniformes" (módulo retirado).
- No pacote (branch `educora`): `tipo_atendimento` da turma virou lista (`integer[]`) — corrigidos movimento
  mensal, professores por turma e histórico; relatório de ingresso passou a usar as datas informadas, com validação.

## Uso

- Menu **Relatórios** (51 relatórios ativos). O Assistente de Secretaria leva histórico, ficha e boletim direto
  ao relatório oficial (a Educora não gera versão própria para não existirem dois resultados diferentes).
- **Boletim:** a turma precisa ter **Tipo de boletim** no cadastro de turmas (as turmas de demonstração estão
  como "numérico").
- **Histórico escolar:** só sai com histórico lançado (Escola > Cadastros > Histórico escolar); sem lançamento,
  o PDF vem com a mensagem de "sem dados".

## Teste feito (30/11/2026)

Os 51 relatórios ativos geraram PDF com a turma de demonstração (ano 2026, escola 2, turma 3, matrícula 3).
Ficha do aluno, boletim, atestados de vaga/frequência/escolaridade/transferência, ata e mapas com conteúdo;
os demais respondem "sem dados" quando a base de demonstração não tem o lançamento correspondente.
