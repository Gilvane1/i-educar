<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>Carteirinha</title>
<style>
    @page { size: 86mm 54mm; margin: 0; }
    body{margin:0;font-family:Arial,sans-serif}
    .card{width:86mm;height:54mm;box-sizing:border-box;border:1px solid #053D49;border-radius:3mm;padding:3mm;display:flex;gap:3mm;align-items:center}
    .qr{width:26mm;height:26mm;flex:none}.qr svg{width:100%;height:100%}
    .info{font-size:9pt;color:#053D49;line-height:1.3}.info strong{font-size:11pt;display:block;margin-bottom:1mm}
    .brand{font-weight:700;color:#0E8074;font-size:10pt;margin-bottom:2mm}
    .tok{font-family:monospace;font-size:7pt;color:#555;word-break:break-all}
    @media screen{body{padding:20px;background:#eee}.card{background:#fff}}
</style></head>
<body>
    <div class="card">
        @if($foto)<img src="{{ $foto }}" alt="" style="width:22mm;height:28mm;object-fit:cover;border-radius:1.5mm;flex:none">@else<div aria-hidden="true" style="width:22mm;height:28mm;border-radius:1.5mm;background:#EAF5F4;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16pt;color:#0E8074;flex:none">{{ $info['iniciais'] ?? '' }}</div>@endif
        <div class="qr">{!! $svg !!}</div>
        <div class="info">
            <div class="brand">Educora · Carteirinha escolar</div>
            <strong>{{ $info['nome'] }}</strong>
            Turma {{ $info['turma'] ?? '—' }}<br>{{ $info['escola'] }}<br>
            <span class="tok">{{ $card->token }}</span>
        </div>
    </div>
    <p style="font-size:12px;color:#555">O código não contém dados pessoais e pode ser revogado. Imprima em tamanho real (cartão 86 × 54 mm).</p>
</body></html>
