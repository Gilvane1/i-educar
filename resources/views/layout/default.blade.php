<!DOCTYPE html>
<html lang="pt" class="no-js">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta http-equiv='Content-Type' content='text/html; charset=UTF-8'>
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="-1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="shortcut icon" href="{{ url('favicon.ico') }}" />
    <title>@if(isset($title)) {!! html_entity_decode($title) !!} - @endif Educora</title>

    <script>
        dataLayer = [{
            'slug': '{{$config['app']['database']['dbname']}}',
            'user_id': '{{$loggedUser->personId}}',
            'user_name': '{{$loggedUser->name}}',
            'user_email': '{{$loggedUser->email}}',
            'user_role': '{{$loggedUser->role}}',
            'user_created_at': parseInt('{{$loggedUser->created_at}}', 10),
            'institution': '{{ $loggedUser->institution }}',
            'city': '{{ $loggedUser->city }}',
            'state': '{{ $loggedUser->state }}',
            'students_count': '{{ $loggedUser->students_count }}',
            'teachers_count': '{{ $loggedUser->teachers_count }}',
            'classes_count': '{{ $loggedUser->classes_count }}',
        }];
        window.useEcho = '{{ config('broadcasting.default') }}' !== '';
    </script>

    @if(!empty($config['app']['gtm']['id']))
        <!-- Google Tag Manager -->
        <script>
            (function (w, d, s, l, i) {
                w[l] = w[l] || [];
                w[l].push({'gtm.start': new Date().getTime(), event: 'gtm.js'});
                var f = d.getElementsByTagName(s)[0],
                    j = d.createElement(s), dl = l != 'dataLayer' ? '&l=' + l : '';
                j.async = true;
                j.src = 'https://www.googletagmanager.com/gtm.js?id=' + i + dl;
                f.parentNode.insertBefore(j, f);
            })(window, document, 'script', 'dataLayer', '{{ $config['app']['gtm']['id'] }}');
        </script>
        <!-- End Google Tag Manager -->
    @endif

    <link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css?family=Open+Sans">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/main.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/styles.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/novo.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/menu.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/font-awesome.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/min-portabilis.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/mytdt.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/jquery.modal.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/custom.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/flash-messages.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get("/intranet/scripts/select2/select2.min.css") }}">
    <link rel="stylesheet" type="text/css" href="https://unpkg.com/vue-multiselect@2.1.0/dist/vue-multiselect.min.css">
    <link rel="stylesheet" type='text/css' href='{{ Asset::get('css/base.css') }}'>
    <link rel="stylesheet" type="text/css" href='{{ Asset::get('/intranet/scripts/jquery/jquery-ui.min-1.9.2/css/custom/jquery-ui-1.9.2.custom.min.css') }}'>
    <link rel="stylesheet" type="text/css" href='{{ Asset::get('/intranet/scripts/jquery-maxlength/jquery.maxlength.css') }}'>
    <link rel="stylesheet" type="text/css" href="{{ Asset::get("/intranet/scripts/summernote/summernote-lite.css") }}">
    <link rel="stylesheet" type="text/css" href="{{ Asset::get('/intranet/styles/tema-educora.css') . '&t=' . @filemtime(base_path('ieducar/intranet/styles/tema-educora.css')) }}">

    @stack('styles')

    <script>
        (function (e, t, n) {
            var r = e.querySelectorAll("html")[0];
            r.className = r.className.replace(/(^|\s)no-js(\s|$)/, "$1js$2")
        })(document, window, 0);
    </script>

    <script src="https://maps.google.com/maps/api/js?sensor=true" charset="utf-8"></script>
    <script src="{{ Asset::get("/intranet/scripts/padrao.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/novo.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/dom.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/ied/forms.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/ied/phpjs.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/jquery/jquery-1.8.3.min.js") }} "></script>
    <script src="{{ Asset::get("/intranet/scripts/jquery/jquery.modal.min.js") }} "></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prototype/1.7.1.0/prototype.min.js" integrity="sha512-BfwTGy/vhB1IOMlnxjnHLDQFX9FAidk1uYzXB6JOj9adeMoKlO3Bi3rZGGOrYfCOhBMZggeXTBmmdkfscYOQ/w==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="{{ Asset::get("/intranet/scripts/jquery.mask.min.js") }} "></script>
    <script src='{{ Asset::get('/vendor/legacy/Portabilis/Assets/Javascripts/Frontend/Inputs/SimpleSearch.js') }}'></script>
    <script src='{{ Asset::get('/vendor/legacy/Portabilis/Assets/Javascripts/Utils.js') }}'></script>
    <script src='{{ Asset::get('/intranet/scripts/jquery/jquery-ui.min-1.9.2/js/jquery-ui-1.9.2.custom.min.js') }}'></script>
    <script src='{{ Asset::get('/intranet/scripts/summernote/summernote-lite.js') }}'></script>
    <script src='{{ Asset::get('/intranet/scripts/summernote/summernote-pt-BR.js') }}'></script>
</head>
<body>

@if(!empty($config['app']['gtm']['id']))
    <!-- Google Tag Manager (noscript) -->
    <noscript>
        <iframe src="https://www.googletagmanager.com/ns.html?id={{$config['app']['gtm']['id']}}" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe>
    </noscript>
    <!-- End Google Tag Manager (noscript) -->
@endif
<div id="DOM_expansivel" class="DOM_expansivel"></div>
<table class='tabelanum1' id="tablenum1" style="border: 0; padding: 0; border-collapse: collapse;" role="presentation">
    <tr id="topo" class="topo">
        <td colspan="2">
            <header class="ieducar-header">
                <div class="ieducar-header-logo">
                    <h1><a href="{{ Asset::get('/') }}"><img class="educora-logo-topo" src="{{ url('intranet/imagens/educora-logo-clara.png') }}" alt="Educora"></a></h1>
                </div>
                @php($eduCtx = \App\Educora\HeaderContext::for(auth()->user()))
                <div class="educora-contexto" role="group" aria-label="Local e data do acesso">
                    @if($eduCtx['escola'])
                        <span class="educora-chip" title="Escola do acesso"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 9h20zM4 10h16v10H4z" fill="#FFC94D"/><path d="M2 9l10-6 10 6z" fill="#F0384F"/><rect x="10" y="14" width="4" height="6" fill="#3D8BFD"/></svg>
                            <span class="educora-chip-txt"><small>Escola</small>{{ $eduCtx['escola'] }}</span></span>
                    @endif
                    @if($eduCtx['municipio'])
                        <span class="educora-chip" title="{{ $eduCtx['rede'] }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7z" fill="#FF5C8A"/><circle cx="12" cy="9" r="2.6" fill="#fff"/></svg>
                            <span class="educora-chip-txt"><small>Município / UF</small>{{ $eduCtx['municipio'] }}</span></span>
                    @endif
                    <span class="educora-chip educora-relogio-chip"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#1BB3A4"/><path d="M12 6.5V12l3.6 2.2" stroke="#fff" stroke-width="2" fill="none" stroke-linecap="round"/></svg>
                        <span class="educora-chip-txt"><small id="educora-data">{{ now()->locale('pt_BR')->isoFormat('dddd, DD/MM/YYYY') }}</small><time id="educora-relogio" datetime="{{ now()->toIso8601String() }}">{{ now()->format('H:i:s') }}</time></span></span>
                </div>
                <script>
                    (function () {
                        var d = document.getElementById('educora-data'), r = document.getElementById('educora-relogio');
                        if (!d || !r) return;
                        var tz = 'America/Sao_Paulo';
                        var fd = new Intl.DateTimeFormat('pt-BR', {timeZone: tz, weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric'});
                        var fh = new Intl.DateTimeFormat('pt-BR', {timeZone: tz, hour: '2-digit', minute: '2-digit', second: '2-digit'});
                        function tick() { var n = new Date(); d.textContent = fd.format(n); r.textContent = fh.format(n); r.setAttribute('datetime', n.toISOString()); }
                        tick(); setInterval(tick, 1000);
                    })();
                </script>
                <div class="ieducar-header-links">
                    <div class="dropdown">
                        <div class="dropbtn">{{ $loggedUser->name }}</div>
                        <div class="dropdown-content">
                            <a href="{{ Asset::get('intranet/agenda.php') }}">Agenda</a>
                            <a href="{{ Asset::get('intranet/meusdados.php') }}">Meus dados</a>
                            <a href="{{ Asset::get('intranet/logof.php') }}" id="logout">Sair</a>
                        </div>
                    </div>
                    <a href="{{ Asset::get('intranet/meusdados.php') }}" class="avatar" title="Meus dados">
                        <img class="avatar-35" src="{{ session('logged_user_picture') }}" alt="Perfil">
                    </a>
                    <div class="dropdown notifications">
                        <div class="dropbtn notifications">
                            <img alt="Notificação" src="{{ Asset::get('intranet/imagens/icon-nav-notifications.png') }}">
                            <span class="notification-balloon"></span>
                        </div>
                        <div class="dropdown-content-notifications">
                            <div class="notifications-bar">
                                <span> Notificações </span>
                                <a href="/notificacoes" class="btn-all-notifications">Ver todas</a>
                                <a class="btn-mark-all-read">Marcar todas como lidas (<span class="not-read-count">0</span>)</a>
                            </div>
                        </div>
                    </div>
                </div>
            </header>
        </td>
    </tr>

    <tr>
        <td colspan="3">
            <table class='tabelanum2' style="border: 0; padding: 0; border-collapse: collapse;" role="presentation">
                <tr>
                    <td id="menu_lateral" class="r3c1" style="width: 170px">
                        @include('layout.menu')
                    </td>

                    <td style="vertical-align: top">
                        <table class='tabelanum2' style="border: 0; padding: 0; border-collapse: collapse; margin: 0" role="presentation">
                            <tr>
                                <td>
                                    @include('layout.topmenu')
                                </td>
                            </tr>

                            <tr>
                                <td height="100%" id="corpo" style="vertical-align: top">
                                    <table class='tablelistagem' style="border: 0; width: 100%" role="presentation">
                                        <tr style="height: 10px">
                                            <td class='fundoLocalizacao' colspan='2'>
                                                @include('layout.breadcrumb')
                                            </td>
                                        </tr>
                                    </table>

                                    @yield('content')
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    <tr class="rodape">
        <td colspan="3" style="text-align: center">
            @include('layout.footer')
        </td>
    </tr>
</table>

@include('partials.flash-message')

<script type="text/javascript">
    function go(url) {
        document.location = url;
    }

    var goodIE = (document.all) ? 1 : 0;
    var netscape6 = (document.getElementById && !document.all) ? 1 : 0;
    var aux = '';
    var aberto = false;

    function AdicionaItem(chave, item, nome_pai, submete) {
        var x = document.getElementById(nome_pai);

        opt = document.createElement('OPTION');
        opt.value = chave;
        opt.selected = true;
        opt.appendChild(document.createTextNode(item));

        x.appendChild(opt);
        if (submete) {

            document.formcadastro.submit();
        }
    }

    function excluir() {
        document.formcadastro.reset();

        if (confirm('Excluir registro?')) {
            document.formcadastro.tipoacao.value = 'Excluir';
            document.formcadastro.submit();
        }
    }

    function ExcluirImg() {
        document.formcadastro.reset();
        if (confirm('Excluir imagem?')) {
            document.formcadastro.tipoacao.value = 'ExcluirImg';
            document.formcadastro.submit();
        }
    }

    function goOrClose(url) {
        if (window.opener) {
            window.close();
        } else {
            go(url);
        }
    }
</script>

<script type='text/javascript'>(function ($) {
    $(document).ready(function () {
            fixupFieldsWidth();
            fixAutoComplete()
        });
    })(jQuery);
</script>

<script src="{{ Asset::get("/intranet/scripts/custom-file-input.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/select2/select2.full.min.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/select2/pt-BR.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/flash-messages.js") }}"></script>
<script src="{{ Asset::get("/js/app.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/notifications.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/jquery-maxlength/jquery.plugin.min.js") }}"></script>
<script src="{{ Asset::get("/intranet/scripts/jquery-maxlength/jquery.maxlength.min.js") }}"></script>

@include('layout.vue')

@stack('scripts')

@stack('end')

</body>
</html>
