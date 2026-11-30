@extends('layout.public')

@section('content')
    <p style="margin:0 0 4px;font-size:12px;letter-spacing:.18em;color:#4a6670;text-align:center">PLATAFORMA DE GESTÃO ESCOLAR E PEDAGÓGICA</p>
    <h2>Escolha seu perfil de acesso</h2>
    @if($s['nome'])<p style="margin:-6px 0 14px;color:#4a6670">Olá, {{ \Illuminate\Support\Str::of($s['nome'])->explode(' ')->first() }}!</p>@endif

    <nav aria-label="Perfis" style="display:grid;gap:10px">
        @foreach($profiles as $p)
            @php $info = \App\Http\Controllers\Educora\PortalController::PROFILES[$p]; @endphp
            <a href="{{ route('educora.portal.schools', $p) }}"
               style="display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid #CDE8E5;border-radius:8px;padding:14px 16px;text-decoration:none;color:#053D49;background:#fff">
                <span><strong style="display:block;font-size:17px;color:#0E8074">{{ $info['titulo'] }}</strong><span style="font-size:13px">{{ $info['descricao'] }}</span></span>
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M3 20.5 21 12 3 3.5v6.6L15 12 3 13.9z" fill="#0E8074"/></svg>
            </a>
        @endforeach
    </nav>
    <p style="margin-top:14px;font-size:13px;text-align:center"><a href="{{ route('educora.portal.leave') }}">Sair</a></p>
@endsection
