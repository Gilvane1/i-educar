@extends('educora.import.layout')

@section('edu-content')
<style>
    .gate-mode{border-radius:12px;padding:14px 18px;color:#fff;font-size:26px;font-weight:700;letter-spacing:2px;text-align:center;margin:8px 0}
    .gate-mode.entrada{background:#1d7a3e}.gate-mode.saida{background:#b85c00}
    .gate-input{font-size:22px;padding:12px;width:100%;box-sizing:border-box;border:2px solid #053D49;border-radius:10px}
    .gate-card{border:2px solid #CDE8E5;border-radius:12px;padding:16px;margin:10px 0;background:#fff}
    .gate-card h3{margin:0 0 6px;font-size:22px;color:#053D49}
    .gate-big{font-size:18px;padding:14px 20px}
    .gate-toast{position:sticky;top:0;z-index:5;border-radius:10px;padding:14px;font-size:18px;font-weight:600;margin:8px 0}
    .gate-toast.ok{background:#e6f6ec;color:#1d6b3a;border:2px solid #1d7a3e}
    .gate-toast.err{background:#ffeeee;color:#a33;border:2px solid #a33}
    .gate-toast.warn{background:#fff7e0;color:#7a5b00;border:2px solid #b8860b}
    #gate-video{width:100%;max-width:420px;border-radius:10px;display:none}
    @media (max-width:600px){.gate-mode{font-size:22px}.gate-input{font-size:18px}}
</style>

@if(!$station)
    <form class="edu-box" method="post" action="{{ route('educora.portaria.station') }}">@csrf
        <h2 style="color:#053D49;margin-top:0">Iniciar atendimento na portaria</h2>
        <div class="edu-field"><label for="school_id">Escola</label>
            <select id="school_id" name="school_id" class="gate-input">@foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}">{{ $ctx->schoolName($id) }}</option>@endforeach</select></div>
        <p style="display:flex;gap:10px;margin-top:12px">
            <button class="edu-btn gate-big" style="background:#1d7a3e" name="mode" value="entrada">Modo ENTRADA</button>
            <button class="edu-btn gate-big" style="background:#b85c00" name="mode" value="saida">Modo SAÍDA</button>
        </p>
    </form>
@else
    <div class="gate-mode {{ $station['mode'] }}" role="status" aria-live="polite">MODO {{ $station['mode'] === 'entrada' ? 'ENTRADA' : 'SAÍDA' }} · {{ $ctx->schoolName($station['school_id']) }}</div>
    <form method="post" action="{{ route('educora.portaria.station') }}" style="text-align:center">@csrf
        <input type="hidden" name="school_id" value="{{ $station['school_id'] }}">
        <button class="edu-btn sec" name="mode" value="{{ $station['mode'] === 'entrada' ? 'saida' : 'entrada' }}">Trocar para {{ $station['mode'] === 'entrada' ? 'SAÍDA' : 'ENTRADA' }}</button>
        <a class="edu-btn sec" href="{{ route('educora.portaria.panel') }}">Painel do dia</a>
    </form>

    <div id="toast" aria-live="assertive"></div>

    <div class="edu-box">
        <label for="leitura" style="font-weight:600;color:#053D49">Aproxime a carteirinha do leitor ou digite o código</label>
        <input id="leitura" class="gate-input" autocomplete="off" autofocus placeholder="EDU-...">
        <p style="margin:8px 0 0;display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="edu-btn sec" id="btn-camera">Ler QR pela câmera</button>
            <input id="busca" class="gate-input" style="flex:1;min-width:200px;font-size:16px" placeholder="Carteirinha esquecida? Buscar por nome, matrícula ou turma" aria-label="Busca manual">
        </p>
        <video id="gate-video" playsinline muted></video>
        <div id="resultados"></div>
    </div>
    <div id="confirmacao"></div>

    <script>
    (function () {
        var csrf = '{{ csrf_token() }}';
        var mode = '{{ $station['mode'] }}';
        var toast = document.getElementById('toast'), box = document.getElementById('confirmacao');
        var input = document.getElementById('leitura'), busca = document.getElementById('busca');
        function show(cls, html) { toast.innerHTML = '<div class="gate-toast ' + cls + '">' + html + '</div>'; }
        function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
        function key() { return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()) + Math.random(); }
        function post(url, data) {
            return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: JSON.stringify(data) })
                .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor.' }; }); });
        }
        function offline() { show('err', 'Sem conexão com a Educora: o registro NÃO foi confirmado. Anote o horário real e peça um lançamento posterior à direção.'); }

        function identify(payload, method) {
            post('{{ route('educora.portaria.identify') }}', payload).then(function (r) {
                if (!r.ok) { show('err', esc(r.erro)); return; }
                renderConfirm(r.aluno, method);
            }).catch(offline);
        }

        function renderConfirm(a, method) {
            var k = key();
            var foto = /^\/educora\/fotos\/\d+$|^https?:\/\/[^"<>]+\/educora\/fotos\/\d+$/.test(a.foto || '') ? '<img src="' + a.foto + '" alt="Foto do aluno" style="width:96px;height:122px;object-fit:cover;border-radius:8px;float:right;margin-left:10px">'
                : '<div aria-hidden="true" style="width:96px;height:122px;border-radius:8px;float:right;margin-left:10px;background:#EAF5F4;color:#0E8074;font-size:34px;font-weight:700;display:flex;align-items:center;justify-content:center">' + esc(a.iniciais || '') + '</div>';
            var html = '<div class="gate-card">' + foto + '<h3>' + esc(a.nome) + '</h3><p>Turma ' + esc(a.turma || '—') + ' · ' + esc(a.escola) + '</p>'
                + '<p>Última movimentação: ' + (a.ultimo ? esc(a.ultimo.tipo + ' em ' + a.ultimo.hora) : 'nenhuma hoje') + '</p>';
            if (mode === 'saida') {
                var l = a.liberacao;
                html += '<p><strong>Liberação:</strong> ' + esc(l.modalidade) + '</p>';
                l.alertas.forEach(function (al) { html += '<div class="gate-toast warn">' + esc(al) + '</div>'; });
                if (!l.alertas.length) {
                    l.autorizados.forEach(function (p) {
                        html += '<p><button class="edu-btn gate-big" data-act="pessoa" data-id="' + p.id + '">Retirado por ' + esc(p.nome) + (p.vinculo ? ' (' + esc(p.vinculo) + ')' : '') + (p.documento ? ' · doc. final ' + esc(p.documento) : '') + '</button></p>';
                    });
                    if (l.sai_sozinho) { html += '<p><button class="edu-btn gate-big" data-act="sozinho">Sai desacompanhado(a)</button></p>'; }
                }
                html += '<p><button class="edu-btn sec" data-act="tentativa">Pessoa sem autorização / divergência: acionar direção</button></p>';
            } else {
                html += '<p><button class="edu-btn gate-big" data-act="entrada">Confirmar ENTRADA</button></p>';
            }
            html += '<p><button class="edu-btn sec" data-act="cancelar">Cancelar</button></p></div>';
            box.innerHTML = html;
            box.querySelectorAll('button').forEach(function (b) {
                b.addEventListener('click', function () {
                    var act = b.getAttribute('data-act');
                    if (act === 'cancelar') { box.innerHTML = ''; input.focus(); return; }
                    if (act === 'tentativa') {
                        var nome = prompt('Nome de quem tentou retirar (opcional):') || '';
                        post('{{ route('educora.portaria.attempt') }}', { person: a.person_id, nome: nome, motivo: 'Pessoa sem autorização ou divergência na portaria' })
                            .then(function (r) { show(r.ok ? 'warn' : 'err', esc(r.mensagem || r.erro)); box.innerHTML = ''; input.focus(); }).catch(offline);
                        return;
                    }
                    b.disabled = true;
                    var data = { person: a.person_id, method: method, client_key: k };
                    if (act === 'pessoa') { data.release_mode = 'pessoa'; data.pickup_id = parseInt(b.getAttribute('data-id'), 10); }
                    if (act === 'sozinho') { data.release_mode = 'sozinho'; }
                    post('{{ route('educora.portaria.register') }}', data).then(function (r) {
                        if (!r.ok) { show('err', esc(r.erro)); b.disabled = false; return; }
                        show('ok', (r.duplicado ? 'Já registrado: ' : '') + (r.tipo === 'entrada' ? 'ENTRADA' : 'SAÍDA') + ' de ' + esc(a.nome) + ' às ' + esc(r.hora) + '. Pronto para o próximo.');
                        box.innerHTML = ''; input.value = ''; input.focus();
                    }).catch(function () { b.disabled = false; offline(); });
                });
            });
        }

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && input.value.trim()) { e.preventDefault(); identify({ token: input.value.trim() }, 'leitor_usb'); input.value = ''; }
        });
        var t;
        busca.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(function () {
                if (busca.value.trim().length < 2) { document.getElementById('resultados').innerHTML = ''; return; }
                fetch('{{ route('educora.portaria.search') }}?termo=' + encodeURIComponent(busca.value.trim()), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); }).then(function (r) {
                        var html = '';
                        (r.resultados || []).forEach(function (s) {
                            html += '<p><button class="edu-btn sec" style="width:100%;text-align:left" data-p="' + s.person + '">' + esc(s.nome) + ' — turma ' + esc(s.turma || '—') + ' · matrícula ' + esc(s.matricula) + ' · ' + esc(s.escola) + '</button></p>';
                        });
                        var el = document.getElementById('resultados'); el.innerHTML = html || '<p>Nenhum aluno encontrado.</p>';
                        el.querySelectorAll('button').forEach(function (b) { b.addEventListener('click', function () { el.innerHTML = ''; busca.value = ''; identify({ person: parseInt(b.getAttribute('data-p'), 10) }, 'manual'); }); });
                    }).catch(offline);
            }, 350);
        });

        document.getElementById('btn-camera').addEventListener('click', function () {
            if (!('BarcodeDetector' in window) || !navigator.mediaDevices) { show('warn', 'Este navegador não lê QR pela câmera. Use um leitor USB ou a busca manual.'); return; }
            var video = document.getElementById('gate-video'), detector = new BarcodeDetector({ formats: ['qr_code'] });
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
                video.srcObject = stream; video.style.display = 'block'; video.play();
                var stop = function () { stream.getTracks().forEach(function (tr) { tr.stop(); }); video.style.display = 'none'; };
                var scan = function () {
                    detector.detect(video).then(function (codes) {
                        if (codes.length) { stop(); identify({ token: codes[0].rawValue }, 'qr'); } else { requestAnimationFrame(scan); }
                    }).catch(function () { requestAnimationFrame(scan); });
                };
                scan();
            }).catch(function () { show('warn', 'Câmera indisponível. Use o leitor ou a busca manual.'); });
        });
    })();
    </script>
@endif
@endsection
