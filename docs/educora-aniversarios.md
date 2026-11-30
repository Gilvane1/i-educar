# Educora — Equipe e aniversariantes

## Onde ficam os dados (sem cadastro paralelo)

| Informação | Onde fica no i-Educar |
|---|---|
| Pessoa: nome, nome social/preferido, nascimento | `cadastro.pessoa`, `cadastro.fisica` |
| Celular | `cadastro.fone_pessoa` (tipo celular) |
| Vínculo: escola, função, categoria, início, término, situação | `pmieducar.servidor_alocacao` + `servidor_funcao` + `funcao` + `portal.funcionario_vinculo` |
| Preferências (aparece na lista / recebe WhatsApp) | `educora_person_preferences` (novo) |
| Configuração de horários, textos, 29/02, autorização | `educora_birthday_settings` (novo) |
| Mensagens enviadas/simuladas | `educora_whatsapp_messages` (novo) |

Merendeiras, porteiros, limpeza, vigilantes, monitores, cuidadores, estagiários e terceirizados são cadastrados como
**servidor com função e categoria de vínculo** — sem conta de acesso. Cadastro manual: Servidores > Cadastros >
Servidores. Em lote: Configurações > Ferramentas > Importação de dados (abas Profissionais e Vínculos).

Vínculo ativo na data: situação ativa, admissão até a data (ou vazia), saída depois da data (ou vazia) e ano letivo
vazio ou do ano atual/anterior.

## Telas

- **Servidores > Cadastros > Equipe e aniversariantes** — hoje, próximos 7 dias e mês, com filtro por escola e função.
  Mostra nome preferido, dia/mês, função(ões) e escola. Cada escola vê só a sua equipe.
- **Servidores > Cadastros > Aniversários: configurações e pendências** (permissão própria, restrita) — pendências
  (sem nascimento, sem celular), preferências de cada pessoa, resumo da direção (horário e destinatários),
  felicitação (texto com prévia, horário, nome da rede, fuso, regra de 29/02), autorização de envios reais
  (somente administrador) e histórico de mensagens com reenvio.

## As duas rotinas (independentes da grade das 6h)

- **A. Resumo da direção**: no horário da escola, se houver aniversariantes, mensagem aos destinatários autorizados.
  Uma por escola + destinatário + data.
- **B. Felicitação individual**: para quem tem vínculo ativo, celular válido e aceitou receber. **Uma por pessoa por
  rede e ano**, mesmo com várias escolas (aí assinada pela rede).

Modos: **Simulação** (padrão), **Teste controlado** (só o número de teste) e **Produção** — que exige
`EDUCORA_WHATSAPP_MODE=production` no servidor **e** autorização de administrador na tela.

## Comandos (PowerShell, Docker Desktop aberto)

```powershell
cd c:\Escolar\i-educar
# ver o que aconteceria em qualquer data (nada é gravado nem enviado)
docker compose exec php php artisan educora:aniversarios simular --data=28/02/2026
docker compose exec php php artisan educora:aniversarios simular --data=14/12/2026 --escola=3
# situação: modo, W-API, mensagens do dia
docker compose exec php php artisan educora:aniversarios status
# testes automáticos (dados fictícios, transação desfeita): 32 cenários
docker compose exec php php -d memory_limit=512M artisan educora:aniversarios cenarios
# conferir o agendador (roda a cada minuto no contêiner ieducar-scheduler)
docker logs ieducar-scheduler --tail 20
```

### Testar no seu WhatsApp

1. No `c:\Escolar\i-educar\.env`: `EDUCORA_WHATSAPP_MODE=test`, `EDUCORA_WHATSAPP_TEST_PHONE=<seu celular com DDD>`,
   `WAPI_INSTANCE_ID` e `WAPI_TOKEN` da sua instância.
2. `docker compose up -d --force-recreate fpm scheduler` e `docker compose exec php php artisan optimize`.
3. Na área restrita, marque "Recebe felicitação" para uma pessoa fictícia, ative "Enviar felicitações" com horário já
   passado e aguarde 1 minuto (ou rode `educora:aniversarios executar`). A mensagem vai só para o seu número.

### Ativar de verdade (quando decidir)

`.env` com `EDUCORA_WHATSAPP_MODE=production` + credenciais, recriar os contêineres e, como administrador, clicar em
**Autorizar envios reais**. Só recebem as pessoas com a preferência marcada.

## Pendente de validação real

- Envio pela W-API com credenciais reais; confirmação de entrega (webhook) ainda não configurada.
- Fuso por escola: hoje é um fuso por rede (escolas da mesma rede no mesmo fuso).
