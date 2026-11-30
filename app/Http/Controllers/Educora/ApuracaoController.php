<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Import\Context;
use App\Educora\Prontuario\Cases;
use App\Educora\Secretaria\Sources;
use App\Http\Controllers\Controller;
use App\Process;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ApuracaoController extends Controller
{
    private function cases(Request $request): Cases
    {
        return new Cases(new Context($request->user()), (int) $request->user()->getKey(), $request->user()->can('view', Process::EDUCORA_APURACAO));
    }

    private function page(string $title): void
    {
        $this->menu(Process::EDUCORA_APURACAO);
        $this->breadcrumb($title, [url('/intranet/educar_index.php') => 'Escola']);
    }

    public function index(Request $request)
    {
        $this->page('Apuração de ocorrências');
        $ctx = new Context($request->user());
        // Sem listas públicas nem rankings: só os registros das escolas do usuário, sem contadores por aluno.
        $cases = DB::table('educora_cases')->where('institution_id', $ctx->institutionId)->whereIn('school_id', $ctx->allowedSchoolIds ?: [0])
            ->when($request->query('situacao'), fn ($q, $v) => $q->where('status', $v))->orderByDesc('fact_date')->paginate(25);
        $results = Sources::searchStudents((string) $request->query('busca'), $ctx->allowedSchoolIds);
        $settings = Cases::settings($ctx->institutionId);

        return view('educora.apuracao.index', compact('ctx', 'cases', 'results', 'settings'));
    }

    public function store(Request $request)
    {
        $this->authorize('modify', Process::EDUCORA_APURACAO);
        $data = $request->validate([
            'school_id' => 'required|integer', 'fact_date' => 'required|date', 'fact_time' => 'nullable|string|max:5', 'place' => 'nullable|string|max:191',
            'description' => 'required|string|max:5000', 'observed_facts' => 'nullable|string|max:5000', 'third_party_reports' => 'nullable|string|max:5000',
            'unconfirmed_info' => 'nullable|string|max:5000', 'matriculas' => 'required|array|min:1|max:20', 'matriculas.*' => 'integer',
        ]);
        try {
            $case = $this->cases($request)->register((int) $data['school_id'], $data, $data['matriculas']);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['caso' => $e->getMessage()]);
        }

        return redirect()->route('educora.apuracao.show', $case->uuid)->with('success', 'Registro inicial criado. Abrir um registro não atribui responsabilidade ao estudante.');
    }

    public function show(Request $request, string $uuid)
    {
        $this->page('Apuração de ocorrências');
        $svc = $this->cases($request);
        $case = $svc->find($uuid);
        $participants = DB::table('educora_case_participants as cp')->join('cadastro.pessoa as p', 'p.idpes', '=', 'cp.student_person_id')
            ->where('cp.case_id', $case->id)->orderBy('cp.id')->get(['cp.*', 'p.nome']);
        $records = DB::table('educora_case_records')->where('case_id', $case->id)->orderBy('id')->get();
        $log = DB::table('educora_case_access_log')->where('case_id', $case->id)->orderByDesc('id')->limit(30)->get();
        $settings = Cases::settings($case->institution_id);
        $ctx = new Context($request->user());

        return view('educora.apuracao.show', compact('case', 'participants', 'records', 'log', 'settings', 'ctx'));
    }

    public function action(Request $request, string $uuid)
    {
        $this->authorize('modify', Process::EDUCORA_APURACAO);
        $svc = $this->cases($request);
        $case = $svc->find($uuid, 'alterou');
        $pid = $request->integer('participante') ?: null;
        try {
            switch ($request->input('acao')) {
                case 'corrigir':
                    $svc->correct($case, (string) $request->input('campo'), (string) $request->input('valor'), (string) $request->input('motivo'));
                    break;
                case 'triagem':
                    $svc->triage($case, (string) $request->input('decisao'), (string) $request->input('justificativa'), $pid);
                    break;
                case 'protecao':
                    $svc->protection($case, (string) $request->input('encaminhamento'));
                    break;
                case 'formal':
                    $svc->openFormal($case, $request->only(['objeto', 'autoridade', 'designados', 'prazos']));
                    break;
                case 'registro':
                    $kind = (string) $request->input('tipo');
                    abort_unless(in_array($kind, ['relato', 'versao_estudante', 'manifestacao_familia', 'documento_apresentado', 'comunicacao_entregue', 'ciencia', 'nota_interna'], true), 422);
                    $path = $request->hasFile('anexo') ? $request->file('anexo')->store('apuracao', 'educora_private') : null;
                    $svc->addRecord($case, $pid, $kind, $request->input('origem'), $request->input('conteudo'), (string) $request->input('visibilidade', 'interno'));
                    if ($path) {
                        DB::table('educora_case_records')->where('case_id', $case->id)->orderByDesc('id')->limit(1)->update(['attachment_path' => $path]);
                    }
                    break;
                case 'comunicar':
                    $text = $svc->communication($case, (int) $pid);

                    return back()->with('success', 'Comunicação registrada como enviada.')->with('comunicacao', $text);
                case 'decidir':
                    $svc->decide($case, (int) $pid, (string) $request->input('desfecho'), (string) $request->input('justificativa'),
                        $request->input('fatos'), $request->input('manifestacoes'), $request->input('fundamento'));
                    break;
                case 'recurso':
                    $svc->appeal($case, (int) $pid, (string) $request->input('pedido'), $request->input('resultado'));
                    break;
                case 'encerrar':
                    $svc->close($case, $request->input('acompanhamento'));
                    break;
            }
        } catch (RuntimeException $e) {
            return back()->withErrors(['caso' => $e->getMessage()]);
        }

        return back()->with('success', 'Registrado.');
    }

    /** Vista/cópia para um envolvido (revisada: sem dados de outros estudantes). */
    public function copy(Request $request, string $uuid, int $participant)
    {
        $svc = $this->cases($request);
        $case = $svc->find($uuid, 'exportou');
        $copy = $svc->participantCopy($case, $participant);

        return view('educora.apuracao.copy', compact('case', 'copy'));
    }

    public function attachment(Request $request, string $uuid, int $record)
    {
        $svc = $this->cases($request);
        $case = $svc->find($uuid, 'consultou anexo'); // 404 para quem não tem acesso aos autos
        $row = DB::table('educora_case_records')->where('case_id', $case->id)->where('id', $record)->whereNotNull('attachment_path')->first();
        abort_unless($row, 404);

        return response(Storage::disk('educora_private')->get($row->attachment_path))->header('Content-Type', Storage::disk('educora_private')->mimeType($row->attachment_path) ?: 'application/octet-stream');
    }

    public function settings(Request $request)
    {
        $ctx = new Context($request->user());
        abort_unless($ctx->canManageNetwork && $request->user()->can('modify', Process::EDUCORA_APURACAO), 403);
        $data = $request->validate([
            'procedure_name' => 'nullable|string|max:120', 'regulation' => 'nullable|string|max:255', 'regulation_version' => 'nullable|string|max:60',
            'statement_days' => 'nullable|integer|min:1|max:90', 'appeal_days' => 'nullable|integer|min:1|max:90', 'review_authority' => 'nullable|string|max:120',
            'protection_protocol' => 'nullable|string|max:255', 'retention' => 'nullable|string|max:255',
        ]);
        DB::table('educora_case_settings')->updateOrInsert(['institution_id' => $ctx->institutionId],
            $data + ['appeal_allowed' => $request->boolean('appeal_allowed'), 'updated_by' => $request->user()->getKey(), 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('success', 'Configuração do rito salva.');
    }
}
