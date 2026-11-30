<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Badges;
use App\Educora\Import\Context;
use App\Educora\Portaria\Cards;
use App\Educora\Portaria\Gate;
use App\Educora\Secretaria\Sources;
use App\Educora\WhatsApp\Phone;
use App\Http\Controllers\Controller;
use App\Jobs\Educora\SendGateNotices;
use App\Process;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PortariaController extends Controller
{
    private function ctx(Request $request): Context
    {
        return new Context($request->user());
    }

    private function gate(Request $request): Gate
    {
        return new Gate($this->ctx($request), (int) $request->user()->getKey());
    }

    private function station(Request $request): array
    {
        return (array) $request->session()->get('educora_gate', []);
    }

    private function page(string $title, int $process = Process::EDUCORA_PORTARIA): void
    {
        $this->menu($process);
        $this->breadcrumb($title, [url('/intranet/educar_index.php') => 'Escola']);
    }

    private function isManager(Request $request): bool
    {
        return $request->user()->can('modify', Process::EDUCORA_PORTARIA_GESTAO);
    }

    // ------------------------------------------------------------------ atendimento

    public function index(Request $request)
    {
        $this->page('Portaria: entrada e saída');

        return view('educora.portaria.scan', ['ctx' => $this->ctx($request), 'station' => $this->station($request)]);
    }

    public function setStation(Request $request)
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['school_id' => 'required|integer', 'mode' => 'required|in:entrada,saida']);
        abort_unless(in_array((int) $data['school_id'], $ctx->allowedSchoolIds, true), 403);
        $request->session()->put('educora_gate', ['school_id' => (int) $data['school_id'], 'mode' => $data['mode']]);

        return redirect()->route('educora.portaria.index');
    }

    public function identify(Request $request)
    {
        $st = $this->station($request);
        abort_unless($st, 409, 'Escolha a escola e o modo antes de atender.');
        $gate = $this->gate($request);
        try {
            $info = $request->filled('token')
                ? $gate->identifyToken((string) $request->input('token'), $st['school_id'])
                : $gate->studentInfo($request->integer('person'), $st['school_id'], 'manual');
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
        if ($st['mode'] === 'saida') {
            $info['liberacao'] = $gate->release($info['person_id']);
        }
        $info['ultimo'] = $info['last'] ? ['tipo' => $info['last']->kind, 'hora' => CarbonImmutable::parse($info['last']->occurred_at)->setTimezone(Gate::settings($st['school_id'])->time_zone)->format('d/m H:i')] : null;
        unset($info['last']);

        return response()->json(['ok' => true, 'modo' => $st['mode'], 'aluno' => $info]);
    }

    /** Busca manual: nome, matrícula ou turma, mostrando escola e turma para distinguir homônimos. */
    public function search(Request $request)
    {
        $st = $this->station($request);
        abort_unless($st, 409);
        $rows = Sources::searchStudents((string) $request->query('termo'), [$st['school_id']], 15);
        $out = [];
        foreach ($rows as $r) {
            $person = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')->where('m.cod_matricula', $r->cod_matricula)->value('a.ref_idpes');
            $out[] = ['person' => (int) $person, 'nome' => $r->nome, 'turma' => $r->nm_turma, 'matricula' => $r->cod_matricula, 'escola' => $this->ctx($request)->schoolName((int) $r->school_id)];
        }

        return response()->json(['ok' => true, 'resultados' => $out]);
    }

    public function register(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_PORTARIA);
        $st = $this->station($request);
        abort_unless($st, 409);
        $data = $request->validate(['person' => 'required|integer', 'method' => 'required|in:qr,leitor_usb,manual', 'client_key' => 'required|string|max:64',
            'release_mode' => 'nullable|in:pessoa,sozinho', 'pickup_id' => 'nullable|integer']);
        try {
            $result = $this->gate($request)->record($st['school_id'], (int) $data['person'], $st['mode'], $data['method'],
                ['modo' => $data['release_mode'] ?? null, 'pickup_id' => $data['pickup_id'] ?? null], null, $data['client_key']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
        $event = $result['event'];
        if (!$result['duplicate']) {
            SendGateNotices::dispatch($event->uuid)->afterResponse(); // não trava a fila da portaria
        }
        $hora = CarbonImmutable::parse($event->occurred_at)->setTimezone(Gate::settings($st['school_id'])->time_zone)->format('H:i');

        return response()->json(['ok' => true, 'duplicado' => $result['duplicate'], 'tipo' => $event->kind, 'hora' => $hora]);
    }

    public function attempt(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_PORTARIA);
        $st = $this->station($request);
        abort_unless($st, 409);
        $data = $request->validate(['person' => 'required|integer', 'nome' => 'nullable|string|max:120', 'motivo' => 'required|string|max:200']);
        $id = $this->gate($request)->attempt($st['school_id'], (int) $data['person'], $data['nome'] ?? null, $data['motivo']);

        return response()->json(['ok' => true, 'tentativa' => $id, 'mensagem' => 'Tentativa registrada e encaminhada à direção. A saída NÃO foi registrada e a família não recebeu aviso.']);
    }

    // ------------------------------------------------------------------ painel do dia

    public function panel(Request $request)
    {
        $this->page('Portaria: movimentações do dia');
        $ctx = $this->ctx($request);
        $schoolId = $request->integer('escola') ?: ($this->station($request)['school_id'] ?? ($ctx->allowedSchoolIds[0] ?? 0));
        abort_unless(in_array($schoolId, $ctx->allowedSchoolIds, true), 403);
        $tz = Gate::settings($schoolId)->time_zone;
        $day = $request->query('dia') ? CarbonImmutable::parse($request->query('dia'), $tz) : CarbonImmutable::now($tz);
        $names = fn ($ids) => DB::table('cadastro.pessoa')->whereIn('idpes', $ids ?: [0])->pluck('nome', 'idpes');
        $events = DB::table('educora_gate_events')->where('school_id', $schoolId)->whereBetween('occurred_at', [$day->startOfDay(), $day->endOfDay()])->orderByDesc('occurred_at')->get();
        $open = $this->gate($request)->openToday($schoolId, $day);
        $attempts = DB::table('educora_gate_attempts')->where('school_id', $schoolId)->whereBetween('occurred_at', [$day->startOfDay(), $day->endOfDay()])->orderByDesc('id')->get();
        $notices = DB::table('educora_whatsapp_messages')->where('school_id', $schoolId)->whereIn('purpose', ['gate_entry', 'gate_exit'])
            ->where('reference_date', $day->toDateString())->orderByDesc('id')->get();
        $allNames = $names(array_merge($events->pluck('student_person_id')->all(), $attempts->pluck('student_person_id')->all()));

        return view('educora.portaria.panel', compact('ctx', 'schoolId', 'day', 'events', 'open', 'attempts', 'notices', 'allNames', 'tz') + ['manager' => $this->isManager($request)]);
    }

    public function correct(Request $request, string $uuid)
    {
        abort_unless($this->isManager($request), 403);
        $event = DB::table('educora_gate_events')->where('uuid', $uuid)->where('status', 'valido')->firstOrFail();
        $tz = Gate::settings((int) $event->school_id)->time_zone;
        $data = $request->validate(['hora' => ['required', 'regex:/^\d{2}:\d{2}$/'], 'motivo' => 'required|string|min:5|max:300']);
        $newTime = CarbonImmutable::parse(CarbonImmutable::parse($event->occurred_at)->setTimezone($tz)->format('Y-m-d') . ' ' . $data['hora'], $tz);
        try {
            $new = $this->gate($request)->correct($event, $newTime, $data['motivo'], $request->boolean('retificar'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['portaria' => $e->getMessage()]);
        }
        if ($request->boolean('retificar')) {
            SendGateNotices::dispatch($new->uuid)->afterResponse();
        }

        return back()->with('success', 'Lançamento corrigido. O registro original foi preservado.');
    }

    public function late(Request $request)
    {
        abort_unless($this->isManager($request), 403);
        $ctx = $this->ctx($request);
        $data = $request->validate(['escola' => 'required|integer', 'person' => 'required|integer', 'tipo' => 'required|in:entrada,saida',
            'data_hora' => 'required|date', 'justificativa' => 'required|string|min:5|max:270']);
        $tz = Gate::settings((int) $data['escola'])->time_zone;
        try {
            $r = $this->gate($request)->lateEntry((int) $data['escola'], (int) $data['person'], $data['tipo'], CarbonImmutable::parse($data['data_hora'], $tz), $data['justificativa']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['portaria' => $e->getMessage()]);
        }
        if (!$r['duplicate']) {
            SendGateNotices::dispatch($r['event']->uuid)->afterResponse();
        }

        return back()->with('success', 'Lançamento posterior registrado (hora real e hora de digitação guardadas).');
    }

    // ------------------------------------------------------------------ gestão (direção)

    public function manage(Request $request)
    {
        $this->page('Portaria: gestão', Process::EDUCORA_PORTARIA_GESTAO);
        $ctx = $this->ctx($request);
        $schoolId = $request->integer('escola') ?: ($ctx->allowedSchoolIds[0] ?? 0);
        abort_unless(in_array($schoolId, $ctx->allowedSchoolIds, true), 403);
        $results = Sources::searchStudents((string) $request->query('busca'), [$schoolId]);
        $student = null;
        if ($request->integer('aluno')) {
            $gate = $this->gate($request);
            $student = $gate->studentInfo($request->integer('aluno'), $schoolId, 'manual');
            $student['cartoes'] = DB::table('educora_student_cards')->where('student_person_id', $student['person_id'])->orderByDesc('id')->get();
            $student['pessoas'] = DB::table('educora_pickup_people')->where('student_person_id', $student['person_id'])->where('institution_id', $ctx->institutionId)->orderBy('kind')->get();
        }
        $persons = [];
        foreach ($results as $r) {
            $persons[$r->cod_matricula] = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')->where('m.cod_matricula', $r->cod_matricula)->value('a.ref_idpes');
        }

        return view('educora.portaria.manage', ['ctx' => $ctx, 'schoolId' => $schoolId, 'settings' => Gate::settings($schoolId), 'results' => $results, 'persons' => $persons, 'student' => $student,
            'classes' => Badges::classes($schoolId, (int) date('Y'))]);
    }

    public function saveSettings(Request $request)
    {
        abort_unless($this->isManager($request), 403);
        $ctx = $this->ctx($request);
        $data = $request->validate(['escola' => 'required|integer', 'entry_template' => 'required|string|max:500', 'exit_template' => 'required|string|max:500', 'time_zone' => 'required|timezone']);
        abort_unless(in_array((int) $data['escola'], $ctx->allowedSchoolIds, true), 403);
        DB::table('educora_gate_settings')->updateOrInsert(['school_id' => (int) $data['escola']], [
            'institution_id' => $ctx->institutionId, 'notify_entry' => $request->boolean('notify_entry'), 'notify_exit' => $request->boolean('notify_exit'),
            'entry_template' => $data['entry_template'], 'exit_template' => $data['exit_template'], 'time_zone' => $data['time_zone'],
            'updated_by' => $request->user()->getKey(), 'updated_at' => now(), 'created_at' => now(),
        ]);

        return back()->with('success', 'Avisos da portaria salvos.');
    }

    public function issueCard(Request $request)
    {
        abort_unless($this->isManager($request), 403);
        $ctx = $this->ctx($request);
        $data = $request->validate(['escola' => 'required|integer', 'aluno' => 'required|integer', 'motivo' => 'nullable|string|max:200']);
        $this->gate($request)->studentInfo((int) $data['aluno'], (int) $data['escola'], 'manual'); // valida escola e matrícula
        $card = Cards::issue($ctx->institutionId, (int) $data['aluno'], (int) $request->user()->getKey(), $data['motivo'] ?? 'nova via');

        return redirect()->route('educora.portaria.card', ['id' => $card->id, 'escola' => $data['escola']]);
    }

    public function card(Request $request, int $id)
    {
        abort_unless($this->isManager($request), 403);
        $ctx = $this->ctx($request);
        $card = DB::table('educora_student_cards')->where('id', $id)->where('institution_id', $ctx->institutionId)->where('status', 'active')->firstOrFail();
        $schoolId = $request->integer('escola');
        $this->gate($request)->studentInfo((int) $card->student_person_id, $schoolId, 'manual'); // valida escola e matrícula
        $s = Badges::studentByPerson((int) $card->student_person_id, $schoolId);
        abort_unless($s !== null, 404);

        return response()->view('educora.badges.sheet', ['kind' => 'aluno', 'items' => [BadgeController::studentItem($s, $card)],
            'escola' => $this->ctx($request)->schoolName($schoolId), 'ano' => $s->ano,
            'logo' => Badges::logo(), 'logoClara' => Badges::logo(true)])
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
    }

    public function revokeCard(Request $request, int $id)
    {
        abort_unless($this->isManager($request), 403);
        $card = DB::table('educora_student_cards')->where('id', $id)->where('institution_id', $this->ctx($request)->institutionId)->firstOrFail();
        abort_unless($this->gate($request)->ownsStudent((int) $card->student_person_id), 403);
        Cards::revoke($id, $this->ctx($request)->institutionId, (string) $request->input('motivo', 'perda/extravio'));

        return back()->with('success', 'Carteirinha revogada. A leitura dela não identifica mais o aluno.');
    }

    public function savePerson(Request $request)
    {
        abort_unless($this->isManager($request), 403);
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'escola' => 'required|integer', 'aluno' => 'required|integer', 'kind' => 'required|in:aviso,retirada,sozinho,emergencia',
            'name' => 'nullable|string|max:120', 'relation' => 'nullable|string|max:60', 'document_hint' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:30', 'valid_from' => 'nullable|date', 'valid_until' => 'nullable|date', 'restriction_note' => 'nullable|string|max:200',
        ]);
        $this->gate($request)->studentInfo((int) $data['aluno'], (int) $data['escola'], 'manual');
        $phone = $data['phone'] ? Phone::normalize($data['phone']) : null;
        if ($data['phone'] && !$phone) {
            return back()->withErrors(['portaria' => 'Celular inválido (use DDD).']);
        }
        DB::table('educora_pickup_people')->insert([
            'institution_id' => $ctx->institutionId, 'student_person_id' => (int) $data['aluno'], 'kind' => $data['kind'],
            'name' => $data['name'] ?? null, 'relation' => $data['relation'] ?? null, 'document_hint' => $data['document_hint'] ?? null,
            'phone' => $phone, 'valid_from' => $data['valid_from'] ?? null, 'valid_until' => $data['valid_until'] ?? null,
            'restricted' => $request->boolean('restricted'), 'restriction_note' => $data['restriction_note'] ?? null,
            'created_by' => $request->user()->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Cadastro salvo.');
    }

    public function deactivatePerson(Request $request, int $id)
    {
        abort_unless($this->isManager($request), 403);
        $row = DB::table('educora_pickup_people')->where('id', $id)->where('institution_id', $this->ctx($request)->institutionId)->firstOrFail();
        abort_unless($this->gate($request)->ownsStudent((int) $row->student_person_id), 403);
        DB::table('educora_pickup_people')->where('id', $id)->update(['active' => false, 'updated_at' => now()]);

        return back()->with('success', 'Desativado.');
    }
}
