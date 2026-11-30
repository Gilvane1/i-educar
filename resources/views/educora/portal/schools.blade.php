<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Escolas · Educora</title>
    <link rel="icon" href="{{ url('favicon.ico') }}">
    <style>
        :root{--petroleo:#053D49;--agua:#1BB3A4;--link:#0E8074;--fundo:#EEF5F4}
        *{box-sizing:border-box}
        body{margin:0;font-family:"Segoe UI",Arial,Helvetica,sans-serif;background:var(--fundo);color:var(--petroleo)}
        .wrap{display:grid;grid-template-columns:270px 1fr;min-height:100vh}
        aside{background:#fff;border-right:1px solid #d6e9e6}
        .who{background:linear-gradient(150deg,#0a5361,var(--petroleo));color:#fff;padding:22px 18px}
        .who img{height:34px;margin-bottom:14px}
        .avatar{width:64px;height:64px;border-radius:50%;background:#fff;color:var(--link);display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;margin-bottom:10px}
        .who strong{display:block;font-size:15px;line-height:1.25}
        .who span{display:block;font-size:13px;color:#BFEFEA}
        nav.menu a,nav.menu div{display:flex;gap:10px;align-items:center;padding:13px 18px;color:var(--petroleo);text-decoration:none;font-size:15px;border-bottom:1px solid #eef5f4}
        nav.menu a:hover,nav.menu a:focus-visible{background:#EAF5F4}
        nav.menu a.on{font-weight:700;color:var(--link)}
        header{background:var(--petroleo);color:#fff;padding:16px 28px;font-size:14px;letter-spacing:.12em}
        main{padding:26px 28px}
        h1{margin:0 0 18px;font-size:28px;font-weight:600}
        .card{background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 6px rgba(5,61,73,.12);margin-bottom:18px}
        .card h2{margin:0;background:var(--link);color:#fff;font-size:20px;font-weight:600;padding:14px 18px;display:flex;gap:10px;align-items:center}
        .card .body{display:grid;grid-template-columns:1fr 1fr;gap:12px 24px;padding:14px 18px}
        .lbl{font-weight:700;font-size:13px;letter-spacing:.04em;margin-bottom:4px}
        .card form{padding:0 18px 16px}
        .abrir{background:var(--agua);color:#053D49;border:0;border-radius:6px;padding:10px 20px;font-weight:700;font-size:15px;cursor:pointer;display:inline-flex;gap:8px;align-items:center}
        .abrir:hover,.abrir:focus-visible{background:var(--link);color:#fff}
        footer{padding:14px 28px;font-size:13px;color:#4a6670}
        @media (max-width:760px){.wrap{grid-template-columns:1fr}aside{border-right:0}.card .body{grid-template-columns:1fr}main{padding:18px 16px}h1{font-size:23px}}
    </style>
</head>
<body>
<div class="wrap">
    <aside>
        <div class="who">
            <img src="{{ url('intranet/imagens/educora-logo-clara.png') }}" alt="Educora">
            <div class="avatar" aria-hidden="true">{{ \App\Educora\Photos::initials((string) $s['nome']) }}</div>
            <strong>{{ $s['nome'] }}</strong>
            <span>{{ \App\Http\Controllers\Educora\PortalController::PROFILES[$profile]['titulo'] }}</span>
            <span>{{ now()->format('d/m/Y - H:i') }}</span>
        </div>
        <nav class="menu" aria-label="Acesso">
            <div><span aria-hidden="true">📅</span> <strong>ANO LETIVO: {{ date('Y') }}</strong></div>
            @if(count($profiles) > 1)
                @foreach($profiles as $p)
                    <a href="{{ route('educora.portal.schools', $p) }}" class="{{ $p === $profile ? 'on' : '' }}" @if($p === $profile) aria-current="page" @endif>
                        <span aria-hidden="true">👤</span> {{ \App\Http\Controllers\Educora\PortalController::PROFILES[$p]['titulo'] }}</a>
                @endforeach
            @endif
            <a href="{{ route('educora.portal.leave') }}"><span aria-hidden="true">↩</span> Alterar acesso</a>
        </nav>
    </aside>
    <div>
        <header>PLATAFORMA DE GESTÃO ESCOLAR E PEDAGÓGICA</header>
        <main>
            <h1>Lista de Escolas</h1>
            @forelse($schools as $e)
                <section class="card" aria-labelledby="esc-{{ $e->id }}">
                    <h2 id="esc-{{ $e->id }}"><span aria-hidden="true">🏫</span> {{ mb_strtoupper($e->nome) }}</h2>
                    <div class="body">
                        <div><div class="lbl">CONTATO</div>
                            <div><strong>Telefone:</strong> {{ $e->telefone ?: '—' }}</div>
                            <div><strong>E-mail:</strong> {{ $e->email ?: '—' }}</div></div>
                        <div><div class="lbl">ENDEREÇO</div><div>{{ $e->endereco ?: '—' }}</div></div>
                    </div>
                    <form method="post" action="{{ route('educora.portal.open') }}">
                        @csrf
                        <input type="hidden" name="perfil" value="{{ $profile }}">
                        <input type="hidden" name="escola" value="{{ $e->id }}">
                        <button class="abrir" type="submit">ABRIR <span aria-hidden="true">↗</span>
                            <span style="position:absolute;left:-9999px">{{ $profile === 'professor' ? 'Diário' : 'Gestão' }} — {{ $e->nome }}</span></button>
                    </form>
                </section>
            @empty
                <p>Nenhuma escola vinculada a este perfil neste ano.</p>
            @endforelse
        </main>
        <footer>Educora · Secretaria Municipal de Educação</footer>
    </div>
</div>
</body>
</html>
