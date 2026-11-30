<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Birthdays\Access;
use App\Educora\Birthdays\Directory;
use App\Educora\Birthdays\Dispatcher;
use App\Educora\Birthdays\Settings;
use App\Educora\Import\Context;
use App\Educora\WhatsApp\Config;
use App\Educora\WhatsApp\Gateway;
use App\Educora\WhatsApp\Phone;
use App\Http\Controllers\Controller;
use App\Process;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BirthdayController extends Controller
{
    private function ctx(Request $request): Context
    {
        return new Context($request->user(), $request->integer('escola') ?: null);
    }

    private function today(int $institutionId): CarbonImmutable
    {
        return CarbonImmutable::now(Settings::network($institutionId)->time_zone)->startOfDay();
    }

    /** Lista para a direção/secretaria: nome preferido, dia/mês, função e escola. */
    public function index(Request $request)
    {
        $this->menu(Process::EDUCORA_BIRTHDAYS);
        $this->breadcrumb('Equipe e aniversariantes', [url('/intranet/educar_servidores_index.php') => 'Servidores']);
        $ctx = $this->ctx($request);
        $requested = $request->integer('escola') ?: null;
        $schools = Access::schools($ctx, $requested);
        abort_if($requested && $schools === [], 403, 'Você só pode consultar a equipe das suas escolas.');
        abort_if($schools === [], 403, 'Seu usuário não está vinculado a nenhuma escola.');

        $net = Settings::network($ctx->institutionId);
        $today = $this->today($ctx->institutionId);
        $view = in_array($request->query('ver'), ['hoje', 'semana', 'mes'], true) ? $request->query('ver') : 'hoje';
        $month = (int) ($request->query('mes') ?: $today->month);
        [$from, $to] = match ($view) {
            'hoje' => [$today, $today],
            'semana' => [$today->addDay(), $today->addDays(7)],
            'mes' => [CarbonImmutable::create($today->year, $month, 1), CarbonImmutable::create($today->year, $month, 1)->endOfMonth()->startOfDay()],
        };
        $roleId = $request->integer('funcao') ?: null;
        $dir = new Directory($ctx->institutionId, $net->feb29_rule);
        $entries = $dir->birthdays($from, $to, $schools, $roleId, true, $today);

        $roles = DB::table('pmieducar.funcao')->where('ref_cod_instituicao', $ctx->institutionId)->where('ativo', 1)->orderBy('nm_funcao')->get(['cod_funcao', 'nm_funcao']);
        $dispatcher = new Dispatcher($ctx->institutionId, new Gateway('simulation'));
        $summaries = [];
        if ($view === 'hoje') {
            foreach ($schools as $schoolId) {
                $text = $dispatcher->summaryText($schoolId, array_values(array_filter($entries, fn ($e) => $e->school_id === $schoolId)));
                if ($text) {
                    $summaries[$schoolId] = $text;
                }
            }
        }
        $canRestricted = $request->user()->can('view', Process::EDUCORA_BIRTHDAYS_RESTRICTED);

        return view('educora.birthdays.index', compact('ctx', 'entries', 'view', 'month', 'roles', 'roleId', 'requested', 'summaries', 'today', 'net', 'canRestricted'));
    }

    /** Área restrita: pendências, preferências, horários, textos e autorização de produção. */
    public function settings(Request $request)
    {
        $this->menu(Process::EDUCORA_BIRTHDAYS_RESTRICTED);
        $this->breadcrumb('Aniversários: configurações e pendências', [url('/intranet/educar_servidores_index.php') => 'Servidores']);
        $ctx = $this->ctx($request);
        $requested = $request->integer('escola') ?: ($ctx->allowedSchoolIds[0] ?? null);
        $schools = Access::schools($ctx, $requested);
        abort_if($schools === [], 403, 'Você só pode configurar as suas escolas.');
        $schoolId = $schools[0];

        $net = Settings::network($ctx->institutionId);
        $school = Settings::school($ctx->institutionId, $schoolId);
        $today = $this->today($ctx->institutionId);
        $dir = new Directory($ctx->institutionId, $net->feb29_rule);
        $pending = $dir->pending($today, [$schoolId]);
        $bonds = $dir->activeBonds($today, [$schoolId]);
        $team = [];
        $people = $dir->people(array_values(array_unique(array_map(fn ($b) => (int) $b->person_id, $bonds))));
        foreach ($bonds as $b) {
            $p = $people[(int) $b->person_id] ?? null;
            if (!$p) {
                continue;
            }
            $team[$p->id] ??= (object) ['person' => $p, 'roles' => [], 'categories' => []];
            if ($b->role && !in_array($b->role, $team[$p->id]->roles, true)) {
                $team[$p->id]->roles[] = $b->role;
            }
            if ($b->category && !in_array($b->category, $team[$p->id]->categories, true)) {
                $team[$p->id]->categories[] = $b->category;
            }
        }
        uasort($team, fn ($a, $b) => strcmp($a->person->preferred_name, $b->person->preferred_name));

        $messages = DB::table('educora_whatsapp_messages')->where('institution_id', $ctx->institutionId)
            ->where(fn ($q) => $q->where('school_id', $schoolId)->when($ctx->canManageNetwork, fn ($w) => $w->orWhereNull('school_id')))
            ->orderByDesc('id')->limit(30)->get();
        $samplePerson = (object) ['preferred_name' => 'Ana Exemplo'];
        $greetingPreview = (new Dispatcher($ctx->institutionId, new Gateway('simulation')))->greetingText($net, $samplePerson, [$schoolId]);
        $greetingPreviewNetwork = (new Dispatcher($ctx->institutionId, new Gateway('simulation')))->greetingText($net, $samplePerson, [0, 1]);

        return view('educora.birthdays.settings', [
            'ctx' => $ctx, 'schoolId' => $schoolId, 'net' => $net, 'school' => $school, 'pending' => $pending, 'team' => $team,
            'messages' => $messages, 'greetingPreview' => $greetingPreview, 'greetingPreviewNetwork' => $greetingPreviewNetwork,
            'serverMode' => Config::serverMode(), 'effectiveMode' => Config::effectiveMode($ctx->institutionId),
            'isAdmin' => $request->user()->isAdmin(), 'testPhone' => Phone::mask(Config::testPhone()),
        ]);
    }

    public function savePreferences(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_BIRTHDAYS_RESTRICTED);
        $ctx = $this->ctx($request);
        abort_if(Access::schools($ctx, $request->integer('escola') ?: null) === [], 403);
        foreach ((array) $request->input('pessoas', []) as $personId => $prefs) {
            $personId = (int) $personId;
            if (!$ctx->ownsPerson($personId)) {
                continue; // só a equipe das escolas do usuário
            }
            DB::table('educora_person_preferences')->updateOrInsert(
                ['person_id' => $personId, 'institution_id' => $ctx->institutionId],
                ['show_in_birthday_list' => !empty($prefs['lista']), 'receive_birthday_whatsapp' => !empty($prefs['whatsapp']),
                    'updated_by' => $request->user()->getKey(), 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return back()->with('success', 'Preferências salvas.');
    }

    public function saveSchool(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_BIRTHDAYS_RESTRICTED);
        $ctx = $this->ctx($request);
        $schools = Access::schools($ctx, $request->integer('escola') ?: null);
        abort_if(count($schools) !== 1, 403);
        $data = $request->validate([
            'summary_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'recipients' => 'nullable|array|max:10',
            'recipients.*.nome' => 'nullable|string|max:120',
            'recipients.*.telefone' => 'nullable|string|max:30',
        ]);
        $recipients = [];
        foreach ($data['recipients'] ?? [] as $r) {
            if (!empty($r['nome']) || !empty($r['telefone'])) {
                $phone = Phone::normalize($r['telefone'] ?? null);
                if (!$phone) {
                    return back()->withErrors(['recipients' => 'Telefone inválido para "' . ($r['nome'] ?? '') . '". Use celular com DDD.']);
                }
                $recipients[] = ['nome' => trim((string) $r['nome']) ?: 'Destinatário', 'telefone' => $phone];
            }
        }
        Settings::saveSchool($ctx->institutionId, $schools[0], [
            'summary_enabled' => $request->boolean('summary_enabled'),
            'summary_time' => $data['summary_time'],
            'summary_recipients' => json_encode($recipients),
        ], $request->user()->getKey());

        return back()->with('success', 'Resumo da escola salvo.');
    }

    public function saveNetwork(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_BIRTHDAYS_RESTRICTED);
        $ctx = $this->ctx($request);
        abort_unless($ctx->canManageNetwork, 403, 'Somente a gestão municipal altera a configuração da rede.');
        $data = $request->validate([
            'greeting_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'greeting_template' => 'required|string|max:600',
            'network_name' => 'required|string|max:191',
            'feb29_rule' => 'required|in:' . implode(',', array_keys(Settings::FEB29_RULES)),
            'time_zone' => 'required|timezone',
        ]);
        Settings::saveNetwork($ctx->institutionId, $data + ['greeting_enabled' => $request->boolean('greeting_enabled')], $request->user()->getKey());

        return back()->with('success', 'Configuração da rede salva.');
    }

    /** Produção depende de ativação explícita por administrador. */
    public function authorizeProduction(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Somente administrador pode autorizar envios reais.');
        $ctx = $this->ctx($request);
        $enable = $request->boolean('autorizar');
        Settings::saveNetwork($ctx->institutionId, [
            'production_authorized_by' => $enable ? $request->user()->getKey() : null,
            'production_authorized_at' => $enable ? now() : null,
        ], $request->user()->getKey());

        return back()->with('success', $enable ? 'Envios reais autorizados (valem quando o servidor estiver em modo produção).' : 'Autorização de envios reais removida.');
    }

    public function requeue(Request $request, int $id)
    {
        $this->authorize('modify', Process::EDUCORA_BIRTHDAYS_RESTRICTED);
        $ctx = $this->ctx($request);
        $msg = DB::table('educora_whatsapp_messages')->where('id', $id)->where('institution_id', $ctx->institutionId)->firstOrFail();
        abort_unless($ctx->canManageNetwork || in_array((int) $msg->school_id, $ctx->allowedSchoolIds, true), 403);

        // O modo de hoje precisa ser o mesmo da mensagem (ex.: produção desautorizada não reenvia).
        if ($msg->mode !== Config::effectiveMode($ctx->institutionId)) {
            return back()->withErrors(['requeue' => 'O modo de envio mudou desde esta mensagem (' . (Config::MODES[$msg->mode] ?? $msg->mode) . '). Ela não será reenviada.']);
        }

        // Reconfere consentimento, vínculo e destinatário no momento do reenvio.
        if ($msg->purpose === 'birthday_greeting') {
            $dir = new Directory($ctx->institutionId);
            $person = $dir->people([(int) $msg->person_id])[(int) $msg->person_id] ?? null;
            $stillActive = $person && array_filter($dir->activeBonds($this->today($ctx->institutionId), $ctx->allowedSchoolIds), fn ($b) => (int) $b->person_id === $person->id);
            if (!$person || !$person->receive_whatsapp) {
                return back()->withErrors(['requeue' => 'A pessoa não aceita mais receber a felicitação.']);
            }
            if (!$stillActive) {
                return back()->withErrors(['requeue' => 'A pessoa não tem mais vínculo ativo nas suas escolas.']);
            }
            $phone = $person->phone;
        } else {
            $recipient = collect(Settings::school($ctx->institutionId, (int) $msg->school_id)->summary_recipients)
                ->first(fn ($r) => ($r['nome'] ?? null) === $msg->recipient_label && Phone::mask($r['telefone'] ?? null) === $msg->masked_destination);
            if (!$recipient) {
                return back()->withErrors(['requeue' => 'Este destinatário não está mais autorizado para o resumo da escola.']);
            }
            $phone = $recipient['telefone'];
        }

        $gateway = new Gateway($msg->mode);
        if (!$gateway->requeue($id, $request->boolean('confirmar_incerto'))) {
            return back()->withErrors(['requeue' => 'Esta mensagem não pode ser repetida nesta situação. Resultado incerto exige confirmação.']);
        }
        $result = $gateway->deliver($id, $phone);

        return back()->with('success', 'Mensagem #' . $id . ': ' . (Gateway::STATUS_LABELS[$result?->status] ?? 'processada') . '.');
    }
}
