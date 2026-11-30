@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Associar colunas — {{ $batch->file_name }}</h2>
    <p>Para cada aba, confira o tipo de dado e associe as colunas do seu arquivo aos campos da Educora.
       Campos com * são obrigatórios. Veja nas amostras se os acentos e as colunas foram lidos corretamente.</p>
    @if(!empty($meta['encoding']))
        <div class="edu-alert info">CSV lido como <strong>{{ $meta['encoding'] }}</strong>, separador <strong>"{{ $meta['delimiter'] }}"</strong>.
            Se os acentos aparecerem estranhos nas amostras, salve o arquivo como "CSV UTF-8" no Excel e envie de novo.</div>
    @endif

    <form method="post" action="{{ route('educora.import.mapping.save', $batch) }}">
        @csrf
        @foreach($sheets as $name => $sheet)
            <div class="edu-box">
                <h3>Aba "{{ $name }}" — {{ $sheet['rows'] }} linha(s){{ !empty($sheet['truncated']) ? ' (limite de 5.000 linhas atingido: divida o arquivo)' : '' }}</h3>
                <div class="edu-field" style="max-width:360px">
                    <label for="cat-{{ $loop->index }}">Tipo de dado desta aba</label>
                    <select id="cat-{{ $loop->index }}" name="sheets[{{ $name }}][category]">
                        <option value="">Ignorar esta aba</option>
                        @foreach(\App\Educora\Import\Fields::CATEGORIES as $key => $def)
                            <option value="{{ $key }}" @selected($sheet['category'] === $key)>{{ $def['label'] }}{{ $def['writable'] ? '' : ' (somente conferência)' }}</option>
                        @endforeach
                    </select>
                </div>
                @if($sheet['category'])
                    <p><small>{{ \App\Educora\Import\Fields::category($sheet['category'])['help'] }}</small></p>
                    <table class="edu-table" style="max-width:820px">
                        <thead><tr><th>Campo da Educora</th><th>Coluna do seu arquivo</th></tr></thead>
                        <tbody>
                        @foreach(\App\Educora\Import\Fields::fields($sheet['category']) as $field => [$label, $required])
                            <tr>
                                <td><label for="f-{{ $loop->parent->index }}-{{ $field }}">{{ $label }}{{ $required ? ' *' : '' }}</label></td>
                                <td>
                                    <select id="f-{{ $loop->parent->index }}-{{ $field }}" name="sheets[{{ $name }}][fields][{{ $field }}]">
                                        <option value="">— não informar —</option>
                                        @foreach($sheet['headers'] as $i => $header)
                                            <option value="{{ $i }}" @selected(isset($mapping[$name][$field]) && (int) $mapping[$name][$field] === $i)>{{ $header !== '' ? $header : 'Coluna ' . ($i + 1) }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                @if($sheet['sample'])
                    <p style="margin:10px 0 4px"><strong>Amostra das primeiras linhas</strong></p>
                    <div style="overflow-x:auto">
                        <table class="edu-table">
                            <thead><tr>@foreach($sheet['headers'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                            <tbody>@foreach($sheet['sample'] as $r)<tr>@foreach($sheet['headers'] as $i => $h)<td>{{ \Illuminate\Support\Str::after($r[$i] ?? '', '{excel}') }}</td>@endforeach</tr>@endforeach</tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
        <label><input type="checkbox" name="save_mapping" value="1" checked> Salvar esta associação para a origem "{{ $batch->source_system }}"</label>
        <p><button class="edu-btn" type="submit">Validar e ver a prévia</button>
           <a class="edu-btn sec" href="{{ route('educora.import.index') }}">Voltar</a></p>
        <p><small>A validação não altera nenhum cadastro. Só a confirmação grava.</small></p>
    </form>
@endsection
