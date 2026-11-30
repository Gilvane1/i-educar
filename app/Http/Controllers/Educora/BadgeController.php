<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Badges;
use App\Educora\Import\Context;
use App\Educora\Photos;
use App\Educora\Portaria\Cards;
use App\Http\Controllers\Controller;
use App\Process;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Crachás da equipe com foto, carteirinhas por turma e fotos (cadastro oficial do i-Educar). */
class BadgeController extends Controller
{
    private const PRINT_CSP = "default-src 'none'; style-src 'unsafe-inline'; img-src data:";

    private function ctx(Request $request): Context
    {
        return new Context($request->user());
    }

    private function school(Request $request, Context $ctx): int
    {
        $schoolId = $request->integer('escola') ?: ($ctx->allowedSchoolIds[0] ?? 0);
        abort_unless(in_array($schoolId, $ctx->allowedSchoolIds, true), 403);

        return $schoolId;
    }

    // ------------------------------------------------------------------ crachás da equipe

    public function index(Request $request)
    {
        $this->menu(Process::EDUCORA_CRACHAS);
        $this->breadcrumb('Crachás da equipe', [url('/intranet/educar_servidores_index.php') => 'Servidores']);
        $ctx = $this->ctx($request);
        $schoolId = $this->school($request, $ctx);
        $year = $request->integer('ano') ?: (int) date('Y');
        $staff = Badges::staff($schoolId, $year);
        foreach ($staff as $s) {
            $s->tem_foto = Photos::exists($s->person);
        }

        return view('educora.badges.index', ['ctx' => $ctx, 'schoolId' => $schoolId, 'year' => $year, 'staff' => $staff,
            'canEdit' => $request->user()->can('modify', Process::EDUCORA_CRACHAS)]);
    }

    public function printStaff(Request $request)
    {
        $ctx = $this->ctx($request);
        $schoolId = $this->school($request, $ctx);
        $year = $request->integer('ano') ?: (int) date('Y');
        $only = array_map('intval', (array) $request->query('pessoas', []));
        $items = [];
        foreach (Badges::staff($schoolId, $year) as $s) {
            if ($only && !in_array($s->person, $only, true)) {
                continue;
            }
            $items[] = ['nome' => $s->nome, 'funcao' => $s->funcoes, 'matricula' => $s->matricula,
                'foto' => Photos::dataUri($s->person), 'iniciais' => Photos::initials($s->nome)];
        }

        return response()->view('educora.badges.sheet', ['kind' => 'equipe', 'items' => $items, 'escola' => $ctx->schoolName($schoolId), 'ano' => $year,
            'logo' => Badges::logo(), 'logoClara' => Badges::logo(true)])
            ->header('Content-Security-Policy', self::PRINT_CSP);
    }

    // ------------------------------------------------------------------ carteirinhas por turma

    public function printClass(Request $request)
    {
        abort_unless($request->user()->can('modify', Process::EDUCORA_PORTARIA_GESTAO), 403);
        $ctx = $this->ctx($request);
        $schoolId = $this->school($request, $ctx);
        $classId = $request->integer('turma');
        $class = DB::table('pmieducar.turma')->where('cod_turma', $classId)->where('ref_ref_cod_escola', $schoolId)->firstOrFail(['nm_turma', 'ano']);
        $items = [];
        foreach (Badges::studentsOf($classId) as $s) {
            $card = DB::table('educora_student_cards')->where('student_person_id', $s->person)->where('institution_id', $ctx->institutionId)->where('status', 'active')->first()
                ?? Cards::issue($ctx->institutionId, $s->person, (int) $request->user()->getKey(), 'primeira via (lote da turma)');
            $items[] = self::studentItem($s, $card);
        }

        return response()->view('educora.badges.sheet', ['kind' => 'aluno', 'items' => $items, 'escola' => $ctx->schoolName($schoolId), 'ano' => $class->ano,
            'logo' => Badges::logo(), 'logoClara' => Badges::logo(true)])
            ->header('Content-Security-Policy', self::PRINT_CSP);
    }

    /** Item da carteira estudantil (sem CPF, RG ou filiação: a carteira fica com a criança). */
    public static function studentItem(object $s, object $card): array
    {
        return ['nome' => $s->nome, 'etapa' => $s->etapa, 'turma' => $s->turma, 'nascimento' => $s->nascimento, 'matricula' => $s->matricula,
            'token' => $card->token, 'qr' => Cards::qrSvg($card->token), 'foto' => Photos::dataUri($s->person), 'iniciais' => Photos::initials($s->nome)];
    }

    // ------------------------------------------------------------------ fotos

    private function canSeePerson(Request $request, int $personId): bool
    {
        $user = $request->user();
        $allowed = collect([Process::EDUCORA_PORTARIA, Process::EDUCORA_PORTARIA_GESTAO, Process::EDUCORA_CRACHAS, Process::EDUCORA_PRONTUARIO])
            ->contains(fn ($p) => $user->can('view', $p));

        // ownsPerson já limita a rede à instituição do usuário (sem atalho de "gestor da rede").
        return $allowed && $this->ctx($request)->ownsPerson($personId);
    }

    /** Servidor com lotação ativa numa escola do usuário. */
    private function isStaffOfUser(Context $ctx, int $personId): bool
    {
        return DB::table('pmieducar.servidor_alocacao')->where('ref_cod_servidor', $personId)->where('ativo', 1)
            ->whereIn('ref_cod_escola', $ctx->allowedSchoolIds ?: [0])->exists();
    }

    /** Aluno com matrícula ativa numa escola do usuário. */
    private function isStudentOfUser(Context $ctx, int $personId): bool
    {
        return DB::table('pmieducar.matricula as m')->join('pmieducar.aluno as a', 'a.cod_aluno', '=', 'm.ref_cod_aluno')
            ->where('a.ref_idpes', $personId)->where('m.ativo', 1)->whereIn('m.ref_ref_cod_escola', $ctx->allowedSchoolIds ?: [0])->exists();
    }

    public function photo(Request $request, int $person)
    {
        abort_unless($this->canSeePerson($request, $person), 403);
        $file = Photos::path($person);
        abort_unless($file !== null, 404);

        // Resposta comum (não BinaryFileResponse): o middleware XssByPass do i-Educar chama ->header().
        return response((string) file_get_contents($file), 200, [
            'Content-Type' => Photos::mime($file), 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'", 'Content-Disposition' => 'inline',
        ]);
    }

    public function storePhoto(Request $request, int $person)
    {
        $user = $request->user();
        $ctx = $this->ctx($request);
        // A permissão depende de quem é a pessoa: equipe -> crachás; aluno -> gestão da portaria.
        $asStaff = $user->can('modify', Process::EDUCORA_CRACHAS) && $this->isStaffOfUser($ctx, $person);
        $asStudent = $user->can('modify', Process::EDUCORA_PORTARIA_GESTAO) && $this->isStudentOfUser($ctx, $person);
        abort_unless($asStaff || $asStudent, 403);
        $request->validate(['foto' => 'required|file|max:3072|mimetypes:image/jpeg,image/png,image/gif,image/webp']);
        try {
            Photos::save($person, $request->file('foto')->getRealPath());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::channel(config('logging.default'))->info('educora.foto.alterada', [
            'pessoa' => $person, 'usuario' => $user->getKey(), 'como' => $asStudent ? 'aluno' : 'equipe', 'ip' => $request->ip(),
        ]);

        return back()->with('success', 'Foto salva. Ela também aparece no cadastro da pessoa no i-Educar.');
    }
}
