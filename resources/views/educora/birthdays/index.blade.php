@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Equipe e aniversariantes</h2>
    <p>Professores, gestão, secretaria, apoio, limpeza, portaria, terceirizados e demais colaboradores com vínculo ativo.
       A lista mostra nome preferido, dia e mês, função e escola. Ano de nascimento e telefone ficam na área restrita.</p>

    <form method="get" class="edu-box" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
        <input type="hidden" name="ver" value="{{ $view }}">
        <div class="edu-field"><label for="escola">Escola</label>
            <select id="escola" name="escola" style="min-width:260px">
                @if(count($ctx->allowedSchoolIds) > 1)<option value="">Todas as minhas escolas</option>@endif
                @foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($requested === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach
            </select></div>
        <div class="edu-field"><label for="funcao">Função</label>
            <select id="funcao" name="funcao"><option value="">Todas</option>
                @foreach($roles as $r)<option value="{{ $r->cod_funcao }}" @selected($roleId === (int) $r->cod_funcao)>{{ $r->nm_funcao }}</option>@endforeach
            </select></div>
        @if($view === 'mes')
            <div class="edu-field"><label for="mes">Mês</label>
                <select id="mes" name="mes">@foreach(range(1, 12) as $m)<option value="{{ $m }}" @selected($month === $m)>{{ ucfirst(\Carbon\Carbon::create(2000, $m, 1)->locale('pt_BR')->monthName) }}</option>@endforeach</select></div>
        @endif
        <button class="edu-btn" type="submit">Filtrar</button>
    </form>

    <div class="edu-cards" role="navigation" aria-label="Período">
        @foreach(['hoje' => 'Hoje', 'semana' => 'Próximos 7 dias', 'mes' => 'Do mês'] as $k => $label)
            <a class="edu-card {{ $view === $k ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['ver' => $k]) }}"><strong>{{ $view === $k ? count($entries) : '·' }}</strong>{{ $label }}</a>
        @endforeach
        @if($canRestricted)
            <a class="edu-card" href="{{ route('educora.birthdays.settings', ['escola' => $requested]) }}"><strong>⚙</strong>Configurações e pendências</a>
        @endif
    </div>

    <div class="edu-box">
        @if($entries === [])
            <p>Nenhum aniversariante {{ $view === 'hoje' ? 'hoje' : ($view === 'semana' ? 'nos próximos 7 dias' : 'neste mês') }}.</p>
        @else
            <table class="edu-table">
                <thead><tr><th>Dia</th><th>Nome</th><th>Função</th><th>Escola</th></tr></thead>
                <tbody>
                @foreach($entries as $e)
                    <tr>
                        <td>{{ $e->date->format('d/m') }}{{ $e->date->isSameDay($today) ? ' 🎂' : '' }}</td>
                        <td>{{ $e->person->preferred_name }}</td>
                        <td>{{ implode(' e ', $e->roles) ?: '—' }}</td>
                        <td>{{ $ctx->schoolName($e->school_id) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if($summaries)
        <div class="edu-box">
            <h3>Resumo do dia (como a direção recebe)</h3>
            @foreach($summaries as $text)
                <pre style="white-space:pre-wrap;font-family:inherit;background:#EAF5F4;border:1px solid #CDE8E5;padding:10px;border-radius:6px">{{ $text }}</pre>
            @endforeach
        </div>
    @endif
    <p><small>Regra para nascidos em 29/02: {{ \App\Educora\Birthdays\Settings::FEB29_RULES[$net->feb29_rule] }}.</small></p>
@endsection
