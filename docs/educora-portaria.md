# Educora — Portaria escolar (entrada e saída)

Menus: **Escola > Movimentações > Portaria: entrada e saída** (`/educora/portaria`) e
**Portaria: gestão** (`/educora/portaria/gestao`, direção).

## O que já existia e o que foi criado

- Não existia carteirinha, QR Code, controle de acesso nem movimentação de portaria no i-Educar/i-Diário.
- Reaproveitado: matrícula e turma (i-Educar), restrição judicial de mãe/pai/responsável (`cadastro.fisica`),
  camada de WhatsApp da Educora (W-API, modos, chave única, telefone mascarado).
- Criado: carteirinha com token aleatório revogável (QR sem dados pessoais), avisos por escola, cadastro separado
  de "recebe avisos", "pode retirar", "sai desacompanhado" e "contato de emergência" (este nunca recebe aviso
  automático), eventos com hora real x hora de digitação, tentativas de retirada, correções preservadas, painel do
  dia e aba "Entrada e saída" no prontuário. A movimentação **não** marca presença/falta nas disciplinas.

## Uso no dia a dia

1. Abrir **Portaria**, escolher a escola e o modo **ENTRADA** ou **SAÍDA** (fica em destaque o tempo todo).
2. Ler o QR pela câmera, usar leitor USB (digita o código + Enter) ou buscar por nome/matrícula/turma
   (mostra turma e escola para distinguir homônimos).
3. Conferir e confirmar. Na saída aparece a modalidade vigente: pessoas autorizadas (nome, vínculo, final do
   documento) ou "sai desacompanhado". Restrição, autorização vencida ou divergência → **acionar a direção**
   (tentativa registrada; nada de saída nem aviso).
4. Confirmação visível e a tela volta para o próximo aluno. Se a conexão cair: "registro NÃO confirmado";
   a direção faz **lançamento posterior** (hora real + hora de digitação).

Ler o mesmo QR de novo (ou dois operadores juntos) não duplica nem inverte o modo. Painel do dia: movimentações,
"alunos com entrada registrada e sem saída registrada", tentativas e situação dos avisos; correção de horário com
justificativa e, se preciso, mensagem de retificação ligada ao evento original.

## Avisos pelo WhatsApp

Habilitados separadamente para entrada e saída (Portaria: gestão). Uma mensagem por evento e por telefone.
Sempre com a **hora da movimentação**, mesmo se enviada depois. W-API fora do ar: o registro fica e o aviso aparece
como falhou/pendente; o agendador reenvia a cada minuto (resultado incerto nunca é repetido).
Simulação é o padrão; teste controlado envia só ao número de teste; produção exige autorização do administrador.

## Primeira carteirinha

Portaria: gestão → buscar aluno → **Emitir nova carteirinha** (revoga a anterior) → **imprimir** (86 × 54 mm).

## Testes

```powershell
cd c:\Escolar\i-educar
docker compose exec php php -d memory_limit=512M artisan educora:portaria cenarios   # 20 cenários
docker compose exec php php artisan educora:portaria reenviar                        # reenvio manual de avisos
```

Pendente de validação real: leitura por câmera depende do navegador (BarcodeDetector: Chrome/Android); foto do
aluno não é exibida (não há foto padronizada no cadastro desta instalação); confirmação de entrega (webhook).
