@extends('layout.public')

@section('content')
    <p style="margin:0 0 4px;font-size:12px;letter-spacing:.18em;color:#4a6670;text-align:center">PLATAFORMA DE GESTÃO ESCOLAR E PEDAGÓGICA</p>
    <h2 style="text-align:center">Entrar</h2>

    @if($errors->any())
        <div role="alert" style="background:#ffeeee;color:#a33;border-radius:6px;padding:10px 12px;margin-bottom:12px">{{ $errors->first() }}</div>
    @endif

    <form action="{{ route('educora.portal.authenticate') }}" method="post">
        @csrf
        <label for="login" class="educora-sr">CPF, usuário ou matrícula</label>
        <div class="educora-campo">
            <span class="educora-campo-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20"><circle cx="12" cy="8" r="4.2" fill="currentColor"/><path d="M3.8 21c.6-4.6 4-7.4 8.2-7.4s7.6 2.8 8.2 7.4z" fill="currentColor"/></svg>
            </span>
            <input type="text" name="login" id="login" value="{{ old('login') }}" placeholder="CPF, usuário ou matrícula" autocomplete="username" required autofocus>
        </div>

        <label for="password" class="educora-sr">Senha</label>
        <div class="educora-campo">
            <span class="educora-campo-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20"><path d="M7.5 10V7.5a4.5 4.5 0 0 1 9 0V10" fill="none" stroke="currentColor" stroke-width="2.2"/><rect x="4.5" y="10" width="15" height="11" rx="2" fill="currentColor"/><circle cx="12" cy="15" r="1.6" fill="#fff"/></svg>
            </span>
            <input type="password" name="password" id="password" placeholder="Senha" autocomplete="current-password" required>
            <button type="button" class="educora-olho" aria-label="Mostrar senha" aria-pressed="false"
                    onclick="var i=document.getElementById('password');var s=i.type==='password';i.type=s?'text':'password';this.setAttribute('aria-pressed',s);this.setAttribute('aria-label',s?'Ocultar senha':'Mostrar senha');this.firstElementChild.className=s?'fa fa-eye':'fa fa-eye-slash'">
                <i class="fa fa-eye-slash" aria-hidden="true"></i>
            </button>
        </div>

        <button type="submit" class="submit">Entrar</button>
        <div class="remember" style="margin-top:12px;text-align:center"><a href="{{ route('password.request') }}">Recuperar senha</a></div>
    </form>

    <p style="margin-top:14px;font-size:13px;color:#4a6670;text-align:center">Professores e colaboradores entram por aqui.<br>Você escolhe o perfil e a escola na próxima tela.</p>
@endsection
