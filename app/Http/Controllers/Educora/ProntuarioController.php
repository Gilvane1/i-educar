<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Import\Context;
use App\Educora\Prontuario\Cases;
use App\Educora\Prontuario\Extract;
use App\Educora\Prontuario\Record;
use App\Educora\Secretaria\Renderer;
use App\Educora\Secretaria\Sources;
use App\Http\Controllers\Controller;
use App\Process;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProntuarioController extends Controller
{
    private function record(Request $request): Record
    {
        return new Record(new Context($request->user()), (int) $request->user()->getKey(),
            $request->user()->can('view', Process::EDUCORA_PRONTUARIO), $request->user()->can('view', Process::EDUCORA_APURACAO));
    }

    private function page(string $title): void
    {
        $this->menu(Process::EDUCORA_PRONTUARIO);
        $this->breadcrumb($title, [url('/intranet/educar_index.php') => 'Escola']);
    }

    /** Busca: secretaria vê alunos das suas escolas; professor acessa pelo link da turma. */
    public function index(Request $request)
    {
        $this->page('Prontuário do aluno');
        $ctx = new Context($request->user());
        $results = $request->user()->can('view', Process::EDUCORA_PRONTUARIO) ? Sources::searchStudents((string) $request->query('busca'), $ctx->allowedSchoolIds) : [];
        $persons = [];
        foreach ($results as $r) {
            $persons[$r->cod_matricula] = DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')->where('m.cod_matricula', $r->cod_matricula)->value('a.ref_idpes');
        }

        return view('educora.prontuario.index', compact('ctx', 'results', 'persons'));
    }

    public function show(Request $request, int $person)
    {
        $this->page('Prontuário do aluno');
        $data = $this->record($request)->build($person);
        $ctx = new Context($request->user());
        $year = $request->integer('ano') ?: null;
        $type = $request->query('tipo');
        if (isset($data['tabs']['linha_do_tempo'])) {
            $data['tabs']['linha_do_tempo'] = array_values(array_filter($data['tabs']['linha_do_tempo'],
                fn ($e) => (!$year || (int) $e['ano'] === $year) && (!$type || $e['tipo'] === $type)));
        }

        return view('educora.prontuario.show', ['data' => $data, 'person' => $person, 'ctx' => $ctx, 'year' => $year, 'type' => $type]);
    }

    public function extract(Request $request, int $person)
    {
        $rec = $this->record($request);
        $data = $rec->build($person);
        abort_if($data['role'] === 'teacher', 403, 'O extrato é emitido pela secretaria.');
        $sections = array_values(array_intersect((array) $request->input('secoes', []), array_keys(Extract::SECTIONS)));
        abort_if($sections === [], 422, 'Escolha ao menos uma seção.');
        $purpose = mb_substr(trim((string) $request->input('finalidade', '')), 0, 200) ?: 'não informada';
        $text = Extract::text($data, $sections, $request->integer('ano') ?: null, $purpose);
        $school = Record::current($person)?->school_id;
        $html = Extract::html((new Context($request->user()))->institutionId, $school ? (int) $school : null, $text);
        if ($request->input('formato') === 'pdf') {
            return response(Renderer::pdf($html))->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="extrato-prontuario.pdf"');
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'");
    }

    public function addNote(Request $request, int $person)
    {
        $this->authorize('modify', Process::EDUCORA_PRONTUARIO);
        $rec = $this->record($request);
        abort_unless(in_array($rec->resolveRole($person), ['school', 'restricted'], true), 403);
        $data = $request->validate([
            'kind' => 'required|in:atendimento,estrategia,adaptacao,pei,retorno,conquista', 'title' => 'required|string|max:191',
            'guidance' => 'nullable|string|max:5000', 'restricted_notes' => 'nullable|string|max:10000',
            'responsible' => 'nullable|string|max:120', 'due_date' => 'nullable|date', 'attachment' => 'nullable|' . \App\Educora\SafeFile::RULE,
        ]);
        if (($data['restricted_notes'] ?? null) || $request->hasFile('attachment')) {
            abort_unless($rec->role === 'restricted' && $request->user()->can('modify', Process::EDUCORA_APURACAO), 403, 'Relato reservado e anexos exigem acesso restrito.');
        }
        $cur = Record::current($person);
        DB::table('educora_pedagogical_notes')->insert([
            'institution_id' => (new Context($request->user()))->institutionId, 'school_id' => (int) $cur->school_id, 'student_person_id' => $person,
            'kind' => $data['kind'], 'title' => $data['title'], 'guidance' => $data['guidance'] ?? null, 'restricted_notes' => $data['restricted_notes'] ?? null,
            'attachment_path' => $request->hasFile('attachment') ? $request->file('attachment')->store('prontuario', 'educora_private') : null,
            'responsible' => $data['responsible'] ?? null, 'due_date' => $data['due_date'] ?? null, 'author_id' => $request->user()->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Acompanhamento registrado.');
    }

    public function concludeNote(Request $request, int $person, int $note)
    {
        $this->authorize('modify', Process::EDUCORA_PRONTUARIO);
        $rec = $this->record($request);
        abort_unless(in_array($rec->resolveRole($person), ['school', 'restricted'], true), 403);
        $ctx = new Context($request->user());
        DB::table('educora_pedagogical_notes')->where('id', $note)->where('student_person_id', $person)
            ->where('institution_id', $ctx->institutionId)->whereIn('school_id', $ctx->allowedSchoolIds ?: [0])->update(['status' => 'concluido', 'concluded_at' => now()->toDateString(), 'updated_at' => now()]);

        return back()->with('success', 'Acompanhamento concluído.');
    }

    /** Anexo pedagógico: somente perfil restrito. */
    public function noteAttachment(Request $request, int $person, int $note)
    {
        $rec = $this->record($request);
        abort_unless($rec->resolveRole($person) === 'restricted', 403, 'Anexo de acesso restrito.');
        $ctx = new Context($request->user());
        $row = DB::table('educora_pedagogical_notes')->where('id', $note)->where('student_person_id', $person)->whereNotNull('attachment_path')
            ->where('institution_id', $ctx->institutionId)->whereIn('school_id', $ctx->allowedSchoolIds ?: [0])->first();
        abort_unless($row, 404);

        return \App\Educora\SafeFile::download($row->attachment_path, 'anexo-pedagogico-' . $row->id);
    }
}
