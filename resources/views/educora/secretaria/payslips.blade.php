@extends('educora.import.layout')

@section('edu-content')
    <p><a href="{{ route('educora.secretaria.index') }}">← Assistente de Secretaria</a></p>
    <h2 style="color:#053D49;margin:4px 0">03. Contracheque (2ª via)</h2>
    <p>A Educora apenas guarda e entrega a <strong>segunda via do documento emitido pela folha oficial</strong>.
       Nenhum salário ou desconto é calculado com dados do cadastro escolar.</p>
    @if(!$configured)
        <div class="edu-alert warn"><strong>Fonte de folha não configurada.</strong> A prefeitura ainda não forneceu os contracheques oficiais.</div>
    @endif

    @if($manage)
        <form class="edu-box" method="post" action="{{ route('educora.secretaria.payslips.upload') }}" enctype="multipart/form-data">@csrf
            <h3>Importar contracheque oficial (setor autorizado)</h3>
            <div class="edu-grid">
                <div class="edu-field"><label for="servidor">Código do servidor (pessoa)</label><input id="servidor" name="servidor" type="number" required></div>
                <div class="edu-field"><label for="competencia">Competência</label><input id="competencia" name="competencia" type="month" required></div>
                <div class="edu-field"><label for="fonte">Fonte oficial</label><input id="fonte" name="fonte" required placeholder="Ex.: Folha da Prefeitura — sistema X"></div>
                <div class="edu-field"><label for="arquivo">PDF oficial</label><input id="arquivo" name="arquivo" type="file" accept="application/pdf" required></div>
            </div>
            <p><button class="edu-btn" type="submit">Importar</button></p>
        </form>
    @endif

    <div class="edu-box">
        <h3>{{ $manage ? 'Contracheques importados' : 'Meus contracheques' }}</h3>
        @if($rows->isEmpty())<p>Nenhum contracheque disponível.</p>@else
        <table class="edu-table"><thead><tr><th>Competência</th>@if($manage)<th>Servidor</th>@endif<th>Fonte</th><th></th></tr></thead><tbody>
            @foreach($rows as $r)
                <tr><td>{{ $r->competence }}</td>@if($manage)<td>{{ $r->nome }}</td>@endif<td>{{ $r->source }}</td>
                    <td><a href="{{ route('educora.secretaria.payslips.download', $r->id) }}" target="_blank" rel="noopener">Abrir</a></td></tr>
            @endforeach
        </tbody></table>@endif
    </div>
@endsection
