<?php

namespace App\Http\Controllers\Educora;

use App\Educora\Portal\Portal;
use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Entrada única: 1) CPF/usuário/matrícula + senha  2) perfil (Professor(a) / Colaborador(a))
 * 3) lista das escolas do perfil  4) ABRIR -> Diário na escola escolhida ou Gestão.
 */
class PortalController extends Controller
{
    private const MSG_FAIL = 'Usuário ou senha incorretos.';

    private const TTL = 540; // o código do diário vale 10 min; a sessão do portal, 9

    public const PROFILES = [
        'professor' => ['titulo' => 'Professor(a)', 'descricao' => 'Diário: chamada, conteúdos, avaliações e notas das suas turmas'],
        'colaborador' => ['titulo' => 'Colaborador(a)', 'descricao' => 'Gestão: secretaria, matrículas, documentos, portaria e relatórios'],
    ];

    private function state(Request $request): ?array
    {
        $s = $request->session()->get('educora_portal');
        if (!$s || time() - $s['at'] > self::TTL) {
            $request->session()->forget('educora_portal');

            return null;
        }

        return $s;
    }

    private function profilesOf(array $s): array
    {
        return array_values(array_filter(['professor' => $s['diario_escolas'] ? 'professor' : null,
            'colaborador' => $s['gestao_escolas'] ? 'colaborador' : null]));
    }

    public function form(Request $request)
    {
        if ($this->state($request)) {
            return redirect()->route('educora.portal.profile');
        }

        return view('educora.portal.login');
    }

    public function authenticate(Request $request)
    {
        $data = $request->validate(['login' => 'required|string|max:120', 'password' => 'required|string|max:200'],
            ['login.required' => 'Informe o CPF, usuário ou matrícula.', 'password.required' => 'Informe a senha.']);
        $login = trim($data['login']);
        $keys = ['portal-login:' . mb_strtolower($login) => 5, 'portal-ip:' . $request->ip() => 30];
        foreach ($keys as $k => $max) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                return back()->withInput($request->only('login'))->withErrors(['login' => 'Muitas tentativas. Aguarde alguns minutos e tente de novo.']);
            }
        }

        $who = Portal::identify($login, $data['password']);
        if (!$who['gestao'] && !$who['diario_token']) {
            foreach ($keys as $k => $max) {
                RateLimiter::hit($k, 300);
            }
            Log::info('educora.portal.falha', ['ip' => $request->ip()]);

            return back()->withInput($request->only('login'))->withErrors(['login' => self::MSG_FAIL]);
        }
        foreach (array_keys($keys) as $k) {
            RateLimiter::clear($k);
        }
        $request->session()->regenerate();
        $request->session()->put('educora_portal', [
            'nome' => $who['nome'], 'gestao_id' => $who['gestao']?->getKey(), 'gestao_escolas' => $who['gestao_escolas'],
            'diario_token' => $who['diario_token'], 'diario_escolas' => $who['diario_escolas'], 'at' => time(),
        ]);

        return redirect()->route('educora.portal.profile');
    }

    public function profile(Request $request)
    {
        $s = $this->state($request);
        if (!$s) {
            return redirect()->route('educora.portal')->withErrors(['login' => 'Sua sessão expirou. Entre novamente.']);
        }
        $profiles = $this->profilesOf($s);
        if (count($profiles) === 1) {
            return redirect()->route('educora.portal.schools', $profiles[0]);
        }

        return view('educora.portal.profile', ['s' => $s, 'profiles' => $profiles]);
    }

    public function schools(Request $request, string $profile)
    {
        $s = $this->state($request);
        if (!$s) {
            return redirect()->route('educora.portal')->withErrors(['login' => 'Sua sessão expirou. Entre novamente.']);
        }
        abort_unless(in_array($profile, $this->profilesOf($s), true), 404);
        $ids = $profile === 'professor' ? $s['diario_escolas'] : $s['gestao_escolas'];

        return view('educora.portal.schools', ['s' => $s, 'profile' => $profile, 'profiles' => $this->profilesOf($s),
            'schools' => Portal::schoolCards($ids)]);
    }

    public function open(Request $request)
    {
        $s = $this->state($request);
        if (!$s) {
            return redirect()->route('educora.portal')->withErrors(['login' => 'Sua sessão expirou. Entre novamente.']);
        }
        $data = $request->validate(['perfil' => 'required|in:professor,colaborador', 'escola' => 'required|integer']);
        $school = (int) $data['escola'];
        if ($data['perfil'] === 'professor') {
            abort_unless(in_array($school, $s['diario_escolas'], true), 403);
            $request->session()->forget('educora_portal'); // o código do diário é de uso único

            return redirect()->away(Portal::diarioUrl($s['diario_token'], $school));
        }
        abort_unless(in_array($school, $s['gestao_escolas'], true), 403);
        $user = User::query()->find($s['gestao_id']);
        abort_unless($user !== null && $user->isActive(), 403);
        $request->session()->forget('educora_portal');
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('educora_escola_atual', $school); // informativo da barra superior

        return redirect()->route('home');
    }

    public function leave(Request $request)
    {
        $request->session()->forget('educora_portal');

        return redirect()->route('educora.portal');
    }
}
