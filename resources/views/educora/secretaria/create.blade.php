@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Novo documento</h2>
    @if(!$tpl)
        <p><a href="{{ route('educora.secretaria.index') }}">Escolha um documento no catálogo.</a></p>
    @else
        <h3 style="color:#053D49">{{ $tpl['code'] }}. {{ $tpl['name'] }}</h3>
        @if(!empty($tpl['availability']))
            <div class="edu-alert warn">{{ $tpl['availability'] }}
                @if(!empty($tpl['official']))<br><a href="{{ $tpl['official'] }}">Abrir o relatório oficial</a>@endif
            </div>
        @else
            <form method="post" action="{{ route('educora.secretaria.store') }}" class="edu-box">@csrf
                <input type="hidden" name="modelo" value="{{ $key }}">
                @if(!empty($tpl['variants']))
                    <div class="edu-field" style="max-width:320px"><label for="variante">Variante</label>
                        <select id="variante" name="variante">@foreach($tpl['variants'] as $k => $v)<option value="{{ $k }}" @selected(request('variante') === $k)>{{ $v }}</option>@endforeach</select></div>
                @endif

                @if(!empty($tpl['parent']))
                    <div class="edu-field" style="margin-top:10px"><label for="origem">Requerimento de origem (emitido)</label>
                        <select id="origem" name="origem" required>
                            @forelse($parents as $p)<option value="{{ $p->id }}">Nº {{ str_pad($p->number, 3, '0', STR_PAD_LEFT) }}/{{ $p->number_year }} — {{ $p->subject_label }}</option>
                            @empty<option value="">Nenhum requerimento emitido</option>@endforelse
                        </select></div>
                @elseif($tpl['subject'] === 'aluno')
                    <p style="margin-top:10px"><strong>Selecione o aluno</strong> (somente das suas escolas, matrícula ativa):</p>
                    @forelse($results as $r)
                        <label style="display:block"><input type="radio" name="matricula" value="{{ $r->cod_matricula }}" required>
                            {{ $r->nome }} — matrícula {{ $r->cod_matricula }} · {{ $r->ano }} · {{ $r->nm_turma ?? 'sem turma' }} · {{ $ctx->schoolName((int) $r->school_id) }}</label>
                    @empty
                        <p><small>Use a busca abaixo (nome, código do aluno ou número da matrícula).</small></p>
                    @endforelse
                @else
                    <div class="edu-field" style="max-width:420px;margin-top:10px"><label for="escola">Unidade emissora</label>
                        <select id="escola" name="escola">
                            @if($ctx->canManageNetwork)<option value="">Secretaria Municipal (rede)</option>@endif
                            @foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}">{{ $ctx->schoolName($id) }}</option>@endforeach
                        </select></div>
                @endif
                <p style="margin-top:12px"><button class="edu-btn" type="submit">Criar rascunho</button></p>
            </form>

            @if($tpl['subject'] === 'aluno' && empty($tpl['parent']))
                <form method="get" class="edu-box" style="display:flex;gap:10px;align-items:flex-end">
                    <input type="hidden" name="modelo" value="{{ $key }}">
                    <div class="edu-field" style="flex:1"><label for="busca">Buscar aluno</label>
                        <input id="busca" name="busca" value="{{ request('busca') }}" placeholder="Nome, código do aluno ou matrícula" minlength="2"></div>
                    <button class="edu-btn sec" type="submit">Buscar</button>
                </form>
            @endif
        @endif
    @endif
@endsection
