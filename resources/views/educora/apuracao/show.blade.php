@extends('educora.import.layout')

@php use App\Educora\Prontuario\Cases; $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y H:i') : '—'; @endphp

@section('edu-content')
    <p><a href="{{ route('educora.apuracao.index') }}">← Apuração de ocorrências</a></p>
    <h2 style="color:#053D49;margin:4px 0">Registro de {{ \Carbon\Carbon::parse($case->fact_date)->format('d/m/Y') }} {{ $case->fact_time }} — {{ $case->place }}</h2>
    <p>Situação: <strong>{{ $case->status }}</strong> · {{ $ctx->schoolName((int) $case->school_id) }}
        @if($case->protocol_number) · Protocolo <strong>{{ $case->protocol_number }}/{{ $case->protocol_year }}</strong>@endif</p>
    @if(session('comunicacao'))<div class="edu-alert info"><strong>Comunicação gerada:</strong><pre style="white-space:pre-wrap;font-family:inherit">{{ session('comunicacao') }}</pre></div>@endif

    <div class="edu-box">
        <h3>Fato</h3>
        <p><strong>Descrição objetiva:</strong> {{ $case->description }}</p>
        <p><strong>Observado diretamente:</strong> {{ $case->observed_facts ?? '—' }}</p>
        <p><strong>Relatos de terceiros:</strong> {{ $case->third_party_reports ?? '—' }}</p>
        <p><strong>Não confirmado:</strong> {{ $case->unconfirmed_info ?? '—' }}</p>
        @if($case->triage)<p><strong>Triagem:</strong> {{ Cases::TRIAGE[json_decode($case->triage, true)['decisao']] ?? '' }} — {{ json_decode($case->triage, true)['justificativa'] }}</p>@endif
        @if($case->protection)<p><strong>Proteção imediata:</strong> {{ json_decode($case->protection, true)['encaminhamento'] }}</p>@endif
        <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf
            <input type="hidden" name="acao" value="corrigir">
            <select name="campo" aria-label="Campo a corrigir"><option value="description">Descrição</option><option value="observed_facts">Observado</option><option value="third_party_reports">Relatos de terceiros</option><option value="unconfirmed_info">Não confirmado</option></select>
            <input name="valor" placeholder="Texto corrigido" required aria-label="Texto corrigido"><input name="motivo" placeholder="Motivo da correção" required aria-label="Motivo">
            <button class="edu-btn sec" type="submit">Corrigir (com histórico)</button>
        </form>
    </div>

    <div class="edu-box">
        <h3>Triagem e encaminhamentos</h3>
        <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}">@csrf<input type="hidden" name="acao" value="triagem">
            <select name="decisao" aria-label="Decisão de triagem">@foreach(Cases::TRIAGE as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <select name="participante" aria-label="Estudante (para corrigir identificação)"><option value="">—</option>@foreach($participants as $p)<option value="{{ $p->id }}">{{ $p->nome }}</option>@endforeach</select>
            <input name="justificativa" placeholder="Quem analisou e por quê" required aria-label="Justificativa" style="min-width:300px">
            <button class="edu-btn" type="submit">Registrar triagem</button></form>
        <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" style="margin-top:8px">@csrf<input type="hidden" name="acao" value="protecao">
            <input name="encaminhamento" placeholder="Encaminhamento de proteção (protocolo da rede: {{ $settings->protection_protocol ?? 'não configurado' }})" required aria-label="Encaminhamento de proteção" style="min-width:420px">
            <button class="edu-btn sec" type="submit">Registrar proteção imediata</button></form>
        <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" style="margin-top:8px">@csrf<input type="hidden" name="acao" value="formal">
            <input name="objeto" placeholder="Objeto delimitado" aria-label="Objeto"><input name="autoridade" placeholder="Autoridade competente" aria-label="Autoridade">
            <input name="designados" placeholder="Responsáveis designados" aria-label="Designados"><input name="prazos" placeholder="Prazos" aria-label="Prazos">
            <button class="edu-btn sec" type="submit">Abrir apuração formal</button></form>
    </div>

    @foreach($participants as $p)
        @php $d = $p->decision ? json_decode($p->decision, true) : null; $hist = json_decode($p->decision_history ?? '[]', true) ?: []; @endphp
        <div class="edu-box" style="border-left:4px solid #1BB3A4">
            <h3>{{ $p->nome }} {!! $p->participation === 'identificacao_incorreta' ? '<span class="edu-tag ok">identificado por engano</span>' : '' !!}</h3>
            <p>Decisão vigente: <strong>{{ $d['rotulo'] ?? 'sem decisão' }}</strong>{{ $d ? ' — ' . $d['justificativa'] : '' }}
                @if($hist)<br><small>{{ count($hist) }} versão(ões) anterior(es) preservada(s) (acesso restrito).</small>@endif</p>
            <p><a href="{{ route('educora.apuracao.copy', [$case->uuid, $p->id]) }}" target="_blank" rel="noopener">Vista/cópia para este envolvido (dados de outros ocultos)</a></p>
            <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" style="display:inline">@csrf<input type="hidden" name="acao" value="comunicar"><input type="hidden" name="participante" value="{{ $p->id }}">
                <button class="edu-btn sec" type="submit">Gerar comunicação individual</button></form>
            <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" enctype="multipart/form-data" style="margin-top:8px">@csrf
                <input type="hidden" name="acao" value="registro"><input type="hidden" name="participante" value="{{ $p->id }}">
                <select name="tipo" aria-label="Tipo de registro"><option value="versao_estudante">Versão do estudante</option><option value="manifestacao_familia">Manifestação da família</option><option value="comunicacao_entregue">Comunicação entregue</option><option value="ciencia">Ciência</option><option value="documento_apresentado">Documento apresentado</option><option value="relato">Relato</option><option value="nota_interna">Nota interna</option></select>
                <input name="origem" placeholder="Quem / meio" aria-label="Origem"><input name="conteudo" placeholder="Conteúdo" aria-label="Conteúdo" style="min-width:260px">
                <select name="visibilidade" aria-label="Visibilidade"><option value="interno">Interno</option><option value="envolvido">Pode constar na via deste envolvido</option></select>
                <input type="file" name="anexo" aria-label="Anexo"><button class="edu-btn sec" type="submit">Registrar</button></form>
            <form method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}" style="margin-top:8px">@csrf
                <input type="hidden" name="acao" value="decidir"><input type="hidden" name="participante" value="{{ $p->id }}">
                <select name="desfecho" aria-label="Desfecho">@foreach(Cases::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                <input name="fatos" placeholder="Fatos considerados" aria-label="Fatos considerados"><input name="manifestacoes" placeholder="Manifestações analisadas" aria-label="Manifestações">
                <input name="fundamento" placeholder="Fundamento local" aria-label="Fundamento"><input name="justificativa" placeholder="Justificativa" required aria-label="Justificativa">
                <button class="edu-btn" type="submit">Registrar decisão (autoridade)</button></form>
        </div>
    @endforeach

    <form class="edu-box" method="post" action="{{ route('educora.apuracao.action', $case->uuid) }}">@csrf<input type="hidden" name="acao" value="encerrar">
        <h3>Encerramento</h3><input name="acompanhamento" placeholder="Acompanhamento pedagógico (responsável e prazo)" aria-label="Acompanhamento" style="min-width:420px">
        <button class="edu-btn sec" type="submit">Encerrar</button></form>

    <div class="edu-box"><h3>Instrução (relatos, manifestações, comunicações)</h3>
        @foreach($records as $r)<div><small>{{ $fmt($r->created_at) }} · {{ $r->kind }} · {{ $r->origin }} · {{ $r->visibility }}</small> — {{ $r->content }}
            @if($r->attachment_path) <a href="{{ route('educora.apuracao.attachment', [$case->uuid, $r->id]) }}">anexo</a>@endif</div>@endforeach</div>
    <div class="edu-box"><h3>Quem consultou, exportou ou alterou</h3>
        @foreach($log as $l)<div><small>{{ $fmt($l->created_at) }} — usuário {{ $l->user_id }} — {{ $l->action }}{{ $l->detail ? ': ' . $l->detail : '' }}</small></div>@endforeach</div>
@endsection
