@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Importação de dados</h2>
    <ol class="edu-steps" aria-label="Etapas">
        <li>1. Escolher escola e arquivo</li><li>2. Associar colunas</li><li>3. Conferir prévia</li>
        <li>4. Confirmar</li><li>5. Resultado e pendências</li>
    </ol>


    <div class="edu-box">
        <h3>Como começar</h3>
        <p><strong>Baixar modelo Educora</strong> — planilha com abas, campos obrigatórios marcados com * e exemplos fictícios
           (linhas "EXEMPLO-..." são ignoradas). Você pode preencher só as abas que precisar.</p>
        <p>
            <a class="edu-btn" href="{{ route('educora.import.template') }}">Baixar modelo completo</a>
            <a class="edu-btn sec" href="{{ route('educora.import.template', ['tipos' => 'profissionais,vinculos']) }}">Modelo só de profissionais e colaboradores</a>
        </p>
        <p style="margin-bottom:0"><strong>Usar minha própria planilha</strong> — envie o arquivo que a prefeitura já usa; na próxima etapa você associa cada coluna
           (por exemplo "Educando" ou "Nome do estudante") ao campo da Educora, e pode salvar essa associação para a próxima vez.</p>
    </div>

    <form class="edu-box" method="post" action="{{ route('educora.import.store') }}" enctype="multipart/form-data">
        @csrf
        <h3>Nova importação</h3>
        <div class="edu-grid">
            <div class="edu-field">
                <label for="school_id">Escola{{ $ctx->canManageNetwork ? ' (opcional: deixe em branco para a rede toda)' : '' }}</label>
                <select id="school_id" name="school_id" {{ $ctx->canManageNetwork ? '' : 'required' }}>
                    <option value="">{{ $ctx->canManageNetwork ? 'Toda a rede' : 'Selecione' }}</option>
                    @foreach($ctx->allowedSchoolIds as $id)
                        <option value="{{ $id }}" @selected(old('school_id') == $id)>{{ $ctx->schoolName($id) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="edu-field">
                <label for="year">Ano letivo</label>
                <input id="year" name="year" type="number" min="2000" max="{{ date('Y') + 1 }}" value="{{ old('year', date('Y')) }}">
            </div>
            <div class="edu-field">
                <label for="source_system">Origem dos dados</label>
                <input id="source_system" name="source_system" list="sources" maxlength="60" required value="{{ old('source_system', 'planilha-prefeitura') }}">
                <datalist id="sources">@foreach($sources as $s)<option value="{{ $s }}">@endforeach</datalist>
                <small>Use sempre o mesmo nome para a mesma origem (os códigos são reconhecidos por origem).</small>
            </div>
            <div class="edu-field">
                <label for="kind">Formato</label>
                <select id="kind" name="kind" onchange="document.getElementById('cat').style.display=this.value==='csv'?'block':'none'">
                    <option value="modelo" @selected(old('kind') !== 'csv')>Excel (.xlsx) com abas</option>
                    <option value="csv" @selected(old('kind') === 'csv')>CSV — um tipo de dado por arquivo</option>
                </select>
            </div>
            <div class="edu-field" id="cat" style="display:{{ old('kind') === 'csv' ? 'block' : 'none' }}">
                <label for="category">Tipo de dado do CSV</label>
                <select id="category" name="category">
                    @foreach(\App\Educora\Import\Fields::CATEGORIES as $key => $def)
                        <option value="{{ $key }}" @selected(old('category') === $key)>{{ $def['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="edu-field">
                <label for="file">Arquivo (até 10 MB, até 5.000 linhas por aba)</label>
                <input id="file" name="file" type="file" accept=".xlsx,.csv" required>
            </div>
        </div>
        <p style="margin-top:12px"><button type="submit" class="edu-btn">Enviar e associar colunas</button></p>
        <p style="margin:0;color:#5b6b6f"><small>PDF: a extração automática de PDF ainda não está disponível nesta instalação (não há leitor de PDF/OCR local).
            Use o modelo Excel. Nenhum documento é enviado a serviços externos.</small></p>
    </form>

    <div class="edu-box">
        <h3>Lotes anteriores</h3>
        @if($batches->isEmpty())
            <p>Nenhuma importação ainda.</p>
        @else
        <table class="edu-table">
            <thead><tr><th>Data</th><th>Arquivo</th><th>Escola</th><th>Origem</th><th>Situação</th><th>Resumo</th><th></th></tr></thead>
            <tbody>
            @foreach($batches as $b)
                <tr>
                    <td>{{ $b->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $b->file_name }}</td>
                    <td>{{ $b->school_id ? $ctx->schoolName($b->school_id) : 'Rede' }}</td>
                    <td>{{ $b->source_system }}</td>
                    <td>{{ $b->statusLabel() }}</td>
                    <td>@if($b->counts){{ ($b->counts['create'] ?? 0) }} novos, {{ ($b->counts['update'] ?? 0) }} atualizações, {{ ($b->counts['invalid'] ?? 0) + ($b->counts['review'] ?? 0) }} pendentes @endif</td>
                    <td><a href="{{ in_array($b->status, ['uploaded']) ? route('educora.import.mapping', $b) : route('educora.import.show', $b) }}">Abrir</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
@endsection
