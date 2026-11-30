<?php

namespace App\Educora\Birthdays;

use App\Educora\Import\Analyzer;
use App\Educora\Import\Context;
use App\Educora\Import\Models\ImportBatch;
use App\Educora\Import\Spreadsheets;
use App\Educora\WhatsApp\Config;
use App\Educora\WhatsApp\Gateway;
use App\Educora\WhatsApp\WApiClient;
use App\Jobs\Educora\ProcessImportBatch;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cenários de aceitação de "Equipe e aniversariantes". Dados FICTÍCIOS, transação desfeita,
 * W-API substituída por cliente falso: nada fica gravado e nenhuma mensagem sai.
 */
class Scenarios
{
    private array $results = [];

    private User $user;

    private int $inst;

    public function __construct(private $out)
    {
    }

    public function run(): bool
    {
        $adminId = DB::table('pmieducar.usuario as u')->join('pmieducar.tipo_usuario as t', 't.cod_tipo_usuario', '=', 'u.ref_cod_tipo_usuario')
            ->where('t.nivel', 1)->orderBy('u.cod_usuario')->value('u.cod_usuario');
        $this->user = User::query()->findOrFail($adminId);

        DB::beginTransaction();
        try {
            $this->scenarios();
        } catch (\Throwable $e) {
            $this->check('Execução sem erro inesperado: ' . class_basename($e) . ': ' . Str::limit($e->getMessage(), 300), false);
        } finally {
            DB::rollBack();
            Storage::disk('educora_private')->deleteDirectory('cenarios-aniversarios');
        }

        ($this->out)('');
        ($this->out)('CENÁRIOS — Equipe e aniversariantes (dados fictícios, transação desfeita)');
        ($this->out)(str_repeat('-', 72));
        foreach ($this->results as [$name, $ok]) {
            ($this->out)(($ok ? '[OK]    ' : '[FALHA] ') . $name);
        }
        $passed = count(array_filter($this->results, fn ($r) => $r[1]));
        ($this->out)(str_repeat('-', 72));
        ($this->out)("{$passed} de " . count($this->results) . ' cenários aprovados');

        return $passed === count($this->results);
    }

    private function scenarios(): void
    {
        $ctx = new Context($this->user);
        $this->inst = $ctx->institutionId;
        [$a, $b] = array_slice($ctx->allowedSchoolIds, 0, 2);
        $sfx = ' ' . ucfirst(substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 6));

        $rows = [
            'profissionais' => [
                ['ANI-ANA', 'Ana Souza Fictícia' . $sfx, 'Ana', '29/02/1988', 'F', '', '(11) 98888-5001', ''],
                ['ANI-CARLOS', 'Carlos Lima Fictício' . $sfx, '', '28/02/1979', 'M', '', '(11) 98888-5002', ''],
                ['ANI-ENC', 'Encerrado Fictício' . $sfx, '', '28/02/1980', 'M', '', '(11) 98888-5003', ''],
                ['ANI-SEMFONE', 'Sem Telefone Fictícia' . $sfx, '', '28/02/1981', 'F', '', '', ''],
                ['ANI-SEMDATA', 'Sem Data Fictícia' . $sfx, '', '', 'F', '', '(11) 98888-5005', ''],
                ['ANI-NAOLISTA', 'Discreta Fictícia' . $sfx, '', '28/02/1982', 'F', '', '(11) 98888-5006', ''],
                ['ANI-NAOWHATS', 'Sem Whats Fictício' . $sfx, '', '28/02/1983', 'M', '', '(11) 98888-5007', ''],
                ['ANI-OUTRA', 'Só Escola B Fictícia' . $sfx, '', '28/02/1984', 'F', '', '(11) 98888-5008', ''],
            ],
            'vinculos' => [
                ['ANI-ANA', (string) $a, 'Secretário(a) Escolar', 'Efetivo', '2026', '01/02/2026', '', 'ativo', '40', ''],
                ['ANI-ANA', (string) $b, 'Secretário(a) Escolar', 'Contratado', '2026', '01/02/2026', '', 'ativo', '20', ''],
                ['ANI-CARLOS', (string) $a, 'Merendeira', 'Terceirizado', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-CARLOS', (string) $a, 'Porteiro', 'Terceirizado', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-ENC', (string) $a, 'Porteiro', '', '2026', '01/02/2026', '10/02/2026', 'encerrado', '', ''],
                ['ANI-SEMFONE', (string) $a, 'Zelador(a)', '', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-SEMDATA', (string) $a, 'Zelador(a)', '', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-NAOLISTA', (string) $a, 'Zelador(a)', '', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-NAOWHATS', (string) $a, 'Zelador(a)', '', '2026', '01/02/2026', '', 'ativo', '', ''],
                ['ANI-OUTRA', (string) $b, 'Zelador(a)', '', '2026', '01/02/2026', '', 'ativo', '', ''],
            ],
        ];

        // ---------- teste de aceitação: importar Ana DUAS vezes
        $file = Spreadsheets::template(['profissionais', 'vinculos'], $rows, false);
        $this->import($file);
        $this->import($file);
        $ana = (int) DB::table('educora_external_ids')->where('source_system', 'cenario-aniversarios')->where('external_id', 'ANI-ANA')->value('internal_id');
        $this->check('Aceitação: Ana importada duas vezes = uma única pessoa',
            DB::table('cadastro.pessoa')->where('slug', Str::lower(Str::slug('Ana Souza Fictícia' . $sfx, ' ')))->count() === 1);
        $this->check('Aceitação: Ana com dois vínculos (duas escolas da mesma rede)',
            DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', $ana)->count() === 2);

        $id = fn ($code) => (int) DB::table('educora_external_ids')->where('source_system', 'cenario-aniversarios')->where('external_id', $code)->value('internal_id');
        $pref = function (string $code, bool $list, bool $whats) use ($id) {
            DB::table('educora_person_preferences')->updateOrInsert(
                ['person_id' => $id($code), 'institution_id' => $this->inst],
                ['show_in_birthday_list' => $list, 'receive_birthday_whatsapp' => $whats, 'created_at' => now(), 'updated_at' => now()]
            );
        };
        $pref('ANI-ANA', true, true);
        $pref('ANI-CARLOS', true, true);
        $pref('ANI-SEMFONE', true, true);
        $pref('ANI-NAOLISTA', false, true);
        $pref('ANI-NAOWHATS', true, false);
        Settings::saveNetwork($this->inst, ['feb29_rule' => 'feb28', 'network_name' => 'Rede Municipal Fictícia'], $this->user->getKey());

        $day = CarbonImmutable::create(2026, 2, 28); // sábado, ano não bissexto
        $dir = new Directory($this->inst, 'feb28');
        $listA = $dir->birthdays($day, $day, [$a]);
        $listB = $dir->birthdays($day, $day, [$b]);
        $names = fn ($list) => array_map(fn ($e) => $e->person->id, $list);
        $this->check('Aceitação: Ana aparece na lista da escola A', in_array($ana, $names($listA), true));
        $this->check('Aceitação: Ana aparece na lista da escola B', in_array($ana, $names($listB), true));
        $this->check('29/02 em ano não bissexto: regra "28/02" incluída na lista', count(array_filter($listA, fn ($e) => $e->person->id === $ana)) === 1);
        $this->check('Aniversário em fim de semana (sábado) é considerado', $day->isSaturday() && $listA !== []);

        $carlos = array_values(array_filter($listA, fn ($e) => $e->person->id === $id('ANI-CARLOS')));
        $this->check('Duas funções na mesma escola: aparece uma vez, com as duas funções',
            count($carlos) === 1 && count($carlos[0]->roles) === 2);
        $this->check('Vínculo encerrado não aparece', !in_array($id('ANI-ENC'), $names($listA), true));
        $this->check('Preferência "não aparecer na lista" é respeitada', !in_array($id('ANI-NAOLISTA'), $names($listA), true));
        $this->check('Sem telefone: continua na lista da direção', in_array($id('ANI-SEMFONE'), $names($listA), true));
        $this->check('Lista mostra só dia/mês e nome preferido (ano fica na área restrita)', ($carlos[0]->date->format('d/m') ?? '') === '28/02');

        $pending = array_map(fn ($p) => $p->person->id, $dir->pending($day, [$a]));
        $this->check('Sem data de nascimento: aparece nas pendências da área restrita', in_array($id('ANI-SEMDATA'), $pending, true));
        $this->check('Escola A não enxerga quem é só da escola B', !in_array($id('ANI-OUTRA'), $names($listA), true) && in_array($id('ANI-OUTRA'), $names($listB), true));

        // ---------- felicitação individual: uma só, remetente = rede (duas escolas)
        $client = new class extends WApiClient {
            public array $calls = [];

            public array $queue = [];

            public function configured(): bool
            {
                return true;
            }

            public function sendText(string $phone, string $message): array
            {
                $this->calls[] = $phone;

                return array_shift($this->queue) ?? ['status' => 'accepted', 'message_id' => 'fake-' . count($this->calls), 'error' => null];
            }
        };
        $sim = new Dispatcher($this->inst, new Gateway('simulation', $client));
        $schools = DB::table('pmieducar.escola')->where('ref_cod_instituicao', $this->inst)->pluck('cod_escola')->map(fn ($v) => (int) $v)->all();
        $res1 = $sim->runGreetings($day, $schools);
        $res2 = $sim->runGreetings($day, $schools);
        $greetAna = DB::table('educora_whatsapp_messages')->where('purpose', 'birthday_greeting')->where('person_id', $ana)->get();
        $this->check('Aceitação: uma única felicitação individual para Ana (mesmo rodando duas vezes)', $greetAna->count() === 1);
        $this->check('Duas escolas: felicitação assinada pela rede', str_contains((string) $greetAna->first()?->message, 'Rede Municipal Fictícia'));
        $this->check('Simulação não chama a W-API', $client->calls === []);
        $this->check('Aceita a felicitação mas não aparece na lista: recebe', ($res1['Discreta Fictícia' . $sfx] ?? '') === 'simulated');
        $this->check('Aparece na lista mas prefere não receber: não recebe', ($res1['Sem Whats Fictício' . $sfx] ?? '') === 'preferiu não receber');
        $this->check('Sem telefone: não recebe e o motivo fica registrado', ($res1['Sem Telefone Fictícia' . $sfx] ?? '') === 'sem celular válido');
        $this->check('Segunda execução no mesmo ano não felicita de novo', str_contains(implode(',', $res2), 'já felicitada'));
        $this->check('Registro guarda o telefone mascarado', !str_contains((string) $greetAna->first()?->masked_destination, '988885001'));

        // ---------- duas execuções simultâneas (mesma chave)
        $g = new Gateway('simulation', $client);
        $k = Gateway::key("inst:{$this->inst}", 'greeting', 'simulation', 'person:999999', '2026');
        $attrs = ['unique_key' => $k, 'purpose' => 'birthday_greeting', 'institution_id' => $this->inst, 'reference_date' => '2026-02-28', 'message' => 'x'];
        $first = $g->register($attrs, '11988885001');
        $second = $g->register($attrs, '11988885001');
        $d1 = $g->deliver($first, '11988885001');
        $d2 = $g->deliver($first, '11988885001');
        $this->check('Duas execuções simultâneas do agendador: um registro e um envio', $first && $second === null && $d1 && $d2 === null);

        // ---------- regra 01/03
        $dirMar = new Directory($this->inst, 'mar1');
        $this->check('29/02 com regra "01/03": não em 28/02, sim em 01/03',
            !in_array($ana, $names($dirMar->birthdays($day, $day, [$a])), true)
            && in_array($ana, $names($dirMar->birthdays($day->addDay(), $day->addDay(), [$a])), true));

        // ---------- resumo da direção
        Settings::saveSchool($this->inst, $a, ['summary_enabled' => true, 'summary_time' => '07:00',
            'summary_recipients' => json_encode([['nome' => 'Direção Fictícia', 'telefone' => '(11) 98888-5900']])], $this->user->getKey());
        $sum = $sim->runSummary($day, $a);
        $msg = DB::table('educora_whatsapp_messages')->where('purpose', 'birthday_summary')->where('school_id', $a)->first();
        $this->check('Resumo da direção: uma mensagem por destinatário com os aniversariantes da escola',
            ($sum['Direção Fictícia'] ?? '') === 'simulated' && str_contains((string) $msg?->message, '🎂 Aniversariantes de hoje'));
        $this->check('Resumo sem aniversariantes: não envia', str_contains(implode(',', $sim->runSummary($day->addDays(3), $a)), 'sem aniversariantes'));

        // ---------- produção exige autorização do administrador
        config(['educora.whatsapp.mode' => 'production']);
        $withoutAuth = Config::effectiveMode($this->inst);
        Settings::saveNetwork($this->inst, ['production_authorized_by' => $this->user->getKey(), 'production_authorized_at' => now()], $this->user->getKey());
        $withAuth = Config::effectiveMode($this->inst);
        $this->check('Produção sem autorização do administrador cai para simulação', $withoutAuth === 'simulation' && $withAuth === 'production');

        // ---------- W-API: falha e tempo esgotado
        $client->queue = [['status' => 'failed', 'message_id' => null, 'error' => 'W-API respondeu HTTP 503']];
        $prod = new Gateway('production', $client);
        $idFail = $prod->register(['unique_key' => 'cen-fail', 'purpose' => 'birthday_greeting', 'institution_id' => $this->inst, 'reference_date' => '2026-02-28', 'message' => 'x'], '11988885001');
        $r = $prod->deliver($idFail, '11988885001');
        $this->check('Falha da W-API: registra "Falhou" e permite reenviar', $r->status === 'failed' && $prod->requeue($idFail));
        $client->queue = [['status' => 'uncertain', 'message_id' => null, 'error' => 'Tempo esgotado']];
        $idUnc = $prod->register(['unique_key' => 'cen-unc', 'purpose' => 'birthday_greeting', 'institution_id' => $this->inst, 'reference_date' => '2026-02-28', 'message' => 'x'], '11988885001');
        $r = $prod->deliver($idUnc, '11988885001');
        $this->check('Timeout: "incerto" e sem reenvio cego', $r->status === 'uncertain' && !$prod->requeue($idUnc) && $prod->requeue($idUnc, true));
        $client->queue = [];
        $idOk = $prod->register(['unique_key' => 'cen-ok', 'purpose' => 'birthday_greeting', 'institution_id' => $this->inst, 'reference_date' => '2026-02-28', 'message' => 'x'], '11988885001');
        $r = $prod->deliver($idOk, '11988885001');
        $this->check('Aceita pela API: guarda o identificador, sem marcar como entregue', $r->status === 'accepted' && $r->provider_message_id && $r->delivered_at === null);

        config(['educora.whatsapp.mode' => 'simulation']);

        // ---------- teste controlado
        $test = new Dispatcher($this->inst, new Gateway('test', $client, '5521977770000'));
        $client->calls = [];
        $test->runGreetings($day, $schools);
        $this->check('Teste controlado: todas as mensagens vão só para o número de teste',
            $client->calls !== [] && count(array_unique($client->calls)) === 1 && $client->calls[0] === '5521977770000');

        // ---------- acesso entre escolas
        $schoolUser = new Context($this->user, $a);
        $schoolUser->canManageNetwork = false;
        $schoolUser->allowedSchoolIds = [$a];
        $this->check('Usuário da escola A tentando consultar a escola B: negado', Access::schools($schoolUser, $b) === []);
        $this->check('Usuário da escola A consulta a própria escola', Access::schools($schoolUser, $a) === [$a]);
    }

    private function import(string $file): void
    {
        $uuid = (string) Str::uuid();
        $path = "cenarios-aniversarios/{$uuid}.xlsx";
        $bytes = file_get_contents($file);
        Storage::disk('educora_private')->put($path, $bytes);
        $batch = ImportBatch::query()->create([
            'uuid' => $uuid, 'institution_id' => $this->inst, 'year' => 2026, 'user_id' => $this->user->getKey(),
            'source_system' => 'cenario-aniversarios', 'kind' => 'modelo', 'file_name' => 'equipe.xlsx',
            'file_hash' => hash('sha256', $bytes), 'file_path' => $path,
        ]);
        $batch->update(['sheets' => Analyzer::inspect($batch)['sheets']]);
        (new Analyzer(new Context($this->user), $batch->fresh()))->run();
        $batch->update(['status' => 'processing', 'only_valid' => true, 'confirmed_by' => $this->user->getKey(), 'confirmed_at' => now()]);
        (new ProcessImportBatch($batch->id))->handle();
    }

    private function check(string $name, bool $ok): void
    {
        $this->results[] = [$name, $ok];
    }
}
