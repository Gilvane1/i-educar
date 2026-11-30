<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>Vista do procedimento</title>
<style>body{font-family:Arial,sans-serif;max-width:780px;margin:24px auto;padding:0 16px;color:#111;line-height:1.5}h1{font-size:18px;color:#053D49}.r{border-bottom:1px solid #ddd;padding:6px 0}</style></head>
<body>
    <h1>Cópia para o envolvido — registro de {{ \Carbon\Carbon::parse($case->fact_date)->format('d/m/Y') }}</h1>
    <p><strong>Fato em análise:</strong> {{ $copy['descricao'] }}</p>
    @foreach($copy['registros'] as $r)<div class="r"><small>{{ $r['tipo'] }} — {{ \Carbon\Carbon::parse($r['data'])->format('d/m/Y H:i') }}</small><br>{{ $r['texto'] }}</div>@endforeach
    @if($copy['decisao'])<p><strong>Decisão:</strong> {{ $copy['decisao']['rotulo'] }} — {{ $copy['decisao']['justificativa'] }}</p>@endif
    <p><small>Dados de outros estudantes foram ocultados. Ciência não significa concordância.</small></p>
</body></html>
