@extends('layout.public')

@section('content')
    <h2>Acesse sua conta</h2>
    @if(config('legacy.config.url_cadastro_usuario'))
        <div>Não possui uma conta? <a target="_blank" href="{{ config('legacy.config.url_cadastro_usuario') }}" rel="noopener">Crie sua conta agora</a>.</div>
    @endif

    <form action="{{ Asset::get('login') }}" method="post" id="form-login">

        <label for="login" class="educora-sr">Matrícula</label>
        <div class="educora-campo">
            <span class="educora-campo-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20"><circle cx="12" cy="8" r="4.2" fill="currentColor"/><path d="M3.8 21c.6-4.6 4-7.4 8.2-7.4s7.6 2.8 8.2 7.4z" fill="currentColor"/></svg>
            </span>
            <input type="text" name="login" id="login" value="{{ old('login') }}" placeholder="Matrícula" autocomplete="username" autofocus>
        </div>

        <label for="password" class="educora-sr">Senha</label>
        <div class="educora-campo">
            <span class="educora-campo-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20"><path d="M7.5 10V7.5a4.5 4.5 0 0 1 9 0V10" fill="none" stroke="currentColor" stroke-width="2.2"/><rect x="4.5" y="10" width="15" height="11" rx="2" fill="currentColor"/><circle cx="12" cy="15" r="1.6" fill="#fff"/></svg>
            </span>
            <input type="password" name="password" id="password" placeholder="Senha" autocomplete="current-password">
            <button type="button" class="educora-olho" id="eye-btn" onclick="showPassword()" aria-label="Mostrar senha" aria-pressed="false">
                <i class="fa fa-eye-slash" id="eye" aria-hidden="true"></i>
            </button>
        </div>

        <div class="remember">
            <a href="{{ route('password.request') }}">Esqueceu sua senha?</a>
        </div>

        <button id="form-login-submit" type="submit" class="submit">Entrar</button>

        @if(config('services.passport.enabled'))
        <div id="sso" style="display: block;">
            <div style="border-top: 1px solid #DDDDDD; margin-top: 1.5rem; padding: 1.5rem 0 0; position: relative">
                <span style="position: absolute; top: -.75rem; width: 50px; background: white; left: calc(50% - 25px); text-align: center; color: #999999">OU</span>
                <a href="{{ route('socialite.redirect') }}?intended={{ session()->get('url.intended') }}" style="padding: .75rem 1.25rem; background: #0052f5; text-align: center; color: white; display: block; border-radius: 3px">
                    {{ config('services.passport.label') }}
                </a>
            </div>
        </div>
        @endif

    </form>

    <script>
        function showPassword() {
            var input = document.getElementById("password");
            var eye = document.getElementById("eye");
            var btn = document.getElementById("eye-btn");

            if (input.type === "password") {
                input.type = "text";
                eye.classList.remove("fa-eye-slash");
                eye.classList.add("fa-eye");
                btn.setAttribute("aria-pressed", "true");
                btn.setAttribute("aria-label", "Ocultar senha");
            } else {
                input.type = "password";
                eye.classList.remove("fa-eye");
                eye.classList.add("fa-eye-slash");
                btn.setAttribute("aria-pressed", "false");
                btn.setAttribute("aria-label", "Mostrar senha");
            }
        }
    </script>

    @if (config('legacy.app.recaptcha_v3.public_key') && config('legacy.app.recaptcha_v3.private_key'))
        <script src="https://www.google.com/recaptcha/api.js?render={{config('legacy.app.recaptcha_v3.public_key')}}"></script>
        <script src="{{ Asset::get("/intranet/scripts/jquery/jquery-1.8.3.min.js") }} "></script>

        <script>
            let grecaptchaKey = "{{config('legacy.app.recaptcha_v3.public_key')}}";
            let form = $('#form-login');

            grecaptcha.ready(function() {
                form.submit(function(e) {
                    e.preventDefault();
                    grecaptcha.execute(grecaptchaKey, {action: 'submit'})
                        .then((token) => {
                            input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = 'grecaptcha';
                            input.value = token;

                            form.append(input);

                            $(this).unbind('submit').submit();
                        });
                });
            });
        </script>
    @endif
@endsection
