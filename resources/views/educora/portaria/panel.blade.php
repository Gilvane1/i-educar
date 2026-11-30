@extends('educora.import.layout')

@php $t = fn ($d) => \Carbon\Carbon::parse($d)->setTimezone($tz)->format('H:i'); $statusLabels = \App\Educora\WhatsApp\Gateway::STATUS_LABELS; @endphp

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Portaria — {{ $ctx->schoolName($schoolId) }} — {{ $day->format('d/m/Y') }}</h2>
    <form method="get" style="display:flex;gap:8px;margin-bottom:8px">
        <select name="escola" aria-label="Escola">@foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($schoolId === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach</select>
        <input type="date" name="dia" value="{{ $day->format('Y-m-d') }}" aria-label="Dia"><button class="edu-btn sec" type="submit">Ver</button>
        <a class="edu-btn sec" href="{{ route('educora.portaria.index') }}">Voltar ao atendimento</a>
    </form>

    <div class="edu-box">
        <h3>Alunos com entrada registrada e sem saída registrada ({{ count($open) }})</h3>
        <p><small>Uma saída esquecida também deixa o registro em aberto.</small></p>
        @forelse($open as $e)<div>{{ $allNames[$e->student_person_id] ?? $e->student_person_id }} — entrada às {{ $t($e->occurred_at) }}</div>@empty<p>Nenhum.</p>@endforelse
    </div>

    <div class="edu-box" style="overflow-x:auto">
        <h3>Movimentações do dia</h3>
        <table class="edu-table"><thead><tr><th>Hora real</th><th>Aluno</th><th>Tipo</th><th>Forma</th><th>Liberação</th><th>Digitado às</th><th>Situação</th>@if($manager)<th>Corrigir</th>@endif</tr></thead><tbody>
            @forelse($events as $e)
                @php $r = $e->release ? json_decode($e->release, true) : null; @endphp
                <tr>
                    <td>{{ $t($e->occurred_at) }}</td><td>{{ $allNames[$e->student_person_id] ?? '' }}</td><td>{{ $e->kind }}</td><td>{{ $e->method }}</td>
                    <td>{{ $r ? ($r['modalidade'] === 'retirada' ? 'retirado por ' . ($r['retirado_por'] ?? '—') : $r['modalidade']) : '—' }}</td>
                    <td>{{ $t($e->recorded_at) }}</td>
                    <td>{{ $e->status }}{{ $e->correction_reason ? ' — ' . $e->correction_reason : '' }}</td>
                    @if($manager)<td>@if($e->status === 'valido')
                        <form method="post" action="{{ route('educora.portaria.correct', $e->uuid) }}" style="display:flex;gap:4px;flex-wrap:wrap">@csrf
                            <input type="time" name="hora" required aria-label="Hora correta"><input name="motivo" placeholder="Justificativa" required minlength="5" aria-label="Justificativa">
                            <label><input type="checkbox" name="retificar" value="1"> enviar retificação</label><button class="edu-btn sec" type="submit">Corrigir</button></form>@endif</td>@endif
                </tr>
            @empty<tr><td colspan="8">Nenhuma movimentação.</td></tr>@endforelse
        </tbody></table>
    </div>

    <div class="edu-box"><h3>Tentativas de retirada encaminhadas à direção</h3>
        @forelse($attempts as $a)<div>{{ $t($a->occurred_at) }} — {{ $allNames[$a->student_person_id] ?? '' }} — {{ $a->person_name ?? 'sem nome' }} — {{ $a->reason }} ({{ $a->status }})</div>@empty<p>Nenhuma.</p>@endforelse
    </div>

    <div class="edu-box"><h3>Avisos às famílias</h3>
        <p><small>Pendente · Aceito pela API · Falhou · Resultado incerto (não há reenvio automático). Entrega confirmada depende de webhook (não configurado).</small></p>
        @forelse($notices as $n)<div>#{{ $n->id }} — {{ $n->recipient_label }} {{ $n->masked_destination }} — {{ $statusLabels[$n->status] ?? $n->status }}{{ $n->error ? ' — ' . $n->error : '' }}</div>@empty<p>Nenhum aviso.</p>@endforelse
    </div>

    @if($manager)
    <form class="edu-box" method="post" action="{{ route('educora.portaria.late') }}">@csrf
        <h3>Lançamento posterior autorizado</h3>
        <p><small>Para quando o terminal ficou sem conexão: informe a hora real da passagem. A hora de digitação fica registrada à parte.</small></p>
        <input type="hidden" name="escola" value="{{ $schoolId }}">
        <div class="edu-grid">
            <div class="edu-field"><label for="lp-person">Código do aluno (pessoa)</label><input id="lp-person" name="person" type="number" required></div>
            <div class="edu-field"><label for="lp-tipo">Tipo</label><select id="lp-tipo" name="tipo"><option value="entrada">Entrada</option><option value="saida">Saída</option></select></div>
            <div class="edu-field"><label for="lp-dh">Data e hora reais</label><input id="lp-dh" type="datetime-local" name="data_hora" required></div>
            <div class="edu-field"><label for="lp-j">Justificativa</label><input id="lp-j" name="justificativa" required minlength="5"></div>
        </div>
        <button class="edu-btn" type="submit">Registrar</button>
    </form>
    @endif
@endsection
