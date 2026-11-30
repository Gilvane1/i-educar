@extends('educora.import.layout')

@php use App\Educora\Secretaria\Catalog; use App\Educora\Secretaria\Documents; $catalog = Catalog::all(); @endphp

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Assistente de Secretaria</h2>
    <p>Escolha o documento → selecione a pessoa ou turma → confira os dados → pré-visualize → emita o PDF A4.
       Os dados de aluno, turma, escola e ano letivo vêm do i-Educar: não é preciso digitá-los de novo.</p>
    <p>
        <a class="edu-btn sec" href="{{ route('educora.secretaria.settings') }}">Cabeçalho, logo e signatários</a>
        <a class="edu-btn sec" href="{{ route('educora.secretaria.payslips') }}">Contracheques (2ª via)</a>
    </p>

    <div class="edu-box">
        <h3>Catálogo</h3>
        <div class="edu-grid">
        @foreach($catalog as $key => $t)
            @continue(!empty($t['restricted']) && !$restricted && empty($t['special']))
            <div style="border:1px solid #CDE8E5;border-radius:8px;padding:10px">
                <strong>{{ $t['code'] }}. {{ $t['name'] }}</strong><br>
                <small>Para: {{ $t['recipient'] }} · Emite: {{ $t['issuer'] }}</small><br>
                @if(!empty($t['variants']))<small>Variantes: {{ implode(', ', $t['variants']) }}</small><br>@endif
                @if(!empty($t['official']))
                    <a href="{{ $t['official'] }}">Abrir relatório oficial</a>
                @elseif(!empty($t['availability']))
                    <small class="edu-tag warn" style="display:inline-block;margin-top:6px">Depende de recurso não instalado</small>
                @elseif(($t['special'] ?? null) === 'payslip')
                    <a href="{{ route('educora.secretaria.payslips') }}">Abrir</a>
                @else
                    <a href="{{ route('educora.secretaria.create', ['modelo' => $key]) }}">Novo documento</a>
                @endif
            </div>
        @endforeach
        </div>
    </div>

    <div class="edu-cards" role="navigation" aria-label="Filtros rápidos">
        <a class="edu-card {{ !$filter ? 'on' : '' }}" href="{{ route('educora.secretaria.index') }}"><strong>☰</strong>Todos</a>
        <a class="edu-card {{ $filter === 'rascunhos' ? 'on' : '' }}" href="{{ route('educora.secretaria.index', ['filtro' => 'rascunhos']) }}"><strong>✎</strong>Meus rascunhos</a>
        <a class="edu-card {{ $filter === 'revisao' ? 'on' : '' }}" href="{{ route('educora.secretaria.index', ['filtro' => 'revisao']) }}"><strong>⏳</strong>Aguardando revisão</a>
        @if($restricted)<a class="edu-card {{ $filter === 'restritos' ? 'on' : '' }}" href="{{ route('educora.secretaria.index', ['filtro' => 'restritos']) }}"><strong>🔒</strong>Restritos</a>@endif
    </div>

    <form method="get" class="edu-box" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <input type="hidden" name="filtro" value="{{ $filter }}">
        <div class="edu-field"><label for="tipo">Tipo</label><select id="tipo" name="tipo"><option value="">Todos</option>
            @foreach($catalog as $k => $t)<option value="{{ $k }}" @selected(request('tipo') === $k)>{{ $t['code'] }}. {{ $t['name'] }}</option>@endforeach</select></div>
        <div class="edu-field"><label for="escola">Escola</label><select id="escola" name="escola"><option value="">Todas</option>
            @foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected((int) request('escola') === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach</select></div>
        <div class="edu-field"><label for="numero">Número</label><input id="numero" name="numero" value="{{ request('numero') }}" style="width:90px"></div>
        <div class="edu-field"><label for="pessoa">Pessoa</label><input id="pessoa" name="pessoa" value="{{ request('pessoa') }}"></div>
        <div class="edu-field"><label for="data">Data</label><input id="data" type="date" name="data" value="{{ request('data') }}"></div>
        <button class="edu-btn" type="submit">Pesquisar</button>
    </form>

    <div class="edu-box" style="overflow-x:auto">
        <table class="edu-table">
            <thead><tr><th>Documento</th><th>Nº</th><th>Pessoa / assunto</th><th>Escola</th><th>Situação</th><th>Criado</th></tr></thead>
            <tbody>
            @forelse($documents as $d)
                <tr>
                    <td><a href="{{ route('educora.secretaria.edit', $d->uuid) }}">{{ $d->template_key === 'ocorrencia_familia' ? 'Comunicado à família (ocorrência)' : ($catalog[$d->template_key]['name'] ?? $d->template_key) }}</a>
                        @if($d->restricted)<span class="edu-tag warn">restrito</span>@endif</td>
                    <td>{{ $d->number ? str_pad($d->number, 3, '0', STR_PAD_LEFT) . '/' . $d->number_year : '—' }}</td>
                    <td>{{ $d->subject_label ?? '—' }}</td>
                    <td>{{ $d->school_id ? $ctx->schoolName((int) $d->school_id) : 'Rede' }}</td>
                    <td>{{ Documents::STATUS[$d->status] ?? $d->status }}
                        @if($d->response_status === 'waiting')<br><span class="edu-tag warn">aguardando resposta</span>@endif</td>
                    <td>{{ \Carbon\Carbon::parse($d->created_at)->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Nenhum documento encontrado.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $documents->links() }}
    </div>
@endsection
