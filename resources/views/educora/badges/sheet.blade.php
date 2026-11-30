<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>{{ $kind === 'equipe' ? 'Crachás da equipe' : 'Carteiras estudantis' }}</title>
<style>
    @page { size: A4; margin: 10mm; }
    *{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{margin:0;font-family:"Segoe UI",Arial,Helvetica,sans-serif}
    .sheet{display:flex;flex-wrap:wrap;gap:5mm}
    .card{width:86mm;height:54mm;border-radius:3.2mm;overflow:hidden;position:relative;break-inside:avoid;page-break-inside:avoid}
    .lbl{font-size:5.2pt;font-weight:700;letter-spacing:.04em;text-transform:uppercase}
    .val{font-size:8.4pt;line-height:1.15;margin-bottom:1.1mm;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .initials{display:flex;align-items:center;justify-content:center;font-weight:700;font-size:18pt}

    /* ---------- Modelo 1 · PROFESSOR/EQUIPE: petróleo escuro, foto à direita ---------- */
    .eq{color:#fff;background:#053D49;
        background-image:radial-gradient(circle at 18% 30%,rgba(27,179,164,.22) 0 1.2mm,transparent 1.3mm),
            radial-gradient(circle at 70% 75%,rgba(27,179,164,.16) 0 .9mm,transparent 1mm),
            repeating-linear-gradient(135deg,rgba(255,255,255,.045) 0 .6mm,transparent .6mm 3.2mm),
            linear-gradient(160deg,#0a5361 0%,#053D49 55%,#032b33 100%);
        background-size:9mm 9mm,7mm 7mm,auto,auto}
    .eq .logo{position:absolute;left:4mm;top:3.2mm;height:8.5mm}
    .eq .tag{position:absolute;right:4mm;top:3mm;text-align:right;font-weight:700;font-size:6.8pt;line-height:1.15;color:#BFEFEA}
    .eq .tag b{display:block;font-size:11pt;color:#fff}
    .eq .info{position:absolute;left:4mm;top:15.5mm;width:52mm}
    .eq .lbl{color:#7FD9CF}
    .eq .grid{display:grid;grid-template-columns:1fr 1fr;column-gap:3mm}
    .eq .photo{position:absolute;right:4mm;top:15mm;width:22mm;height:28.5mm;border:.5mm solid #fff;border-radius:1.4mm;object-fit:cover;background:#0E8074;color:#fff}
    .eq .bar{position:absolute;left:0;right:0;bottom:0;height:2.2mm;background:linear-gradient(90deg,#1BB3A4,#0E8074)}

    /* ---------- Modelo 2 · ALUNO: fundo decorado claro, foto + QR à esquerda ---------- */
    .al{color:#053D49;background:#EAF7F5;
        background-image:radial-gradient(circle at 50% 50%,transparent 0 2.2mm,rgba(14,128,116,.38) 2.3mm 2.7mm,transparent 2.8mm),
            radial-gradient(circle at 0 0,rgba(27,179,164,.45) 0 1.1mm,transparent 1.2mm),
            radial-gradient(circle at 100% 100%,rgba(27,179,164,.45) 0 1.1mm,transparent 1.2mm),
            linear-gradient(45deg,transparent 46%,rgba(5,61,73,.12) 47% 53%,transparent 54%),
            linear-gradient(-45deg,transparent 46%,rgba(5,61,73,.12) 47% 53%,transparent 54%);
        background-size:8mm 8mm}
    .al .title{position:absolute;left:3mm;top:2.6mm;background:#fff;border:.4mm solid #053D49;border-radius:5mm;padding:.6mm 3.2mm;font-weight:800;font-size:8pt;letter-spacing:.02em}
    .al .logo{position:absolute;right:3mm;top:2.2mm;height:7mm;background:#fff;border-radius:1.6mm;padding:.6mm 1.2mm}
    .al .photo{position:absolute;left:3mm;top:11mm;width:19mm;height:24mm;border-radius:2mm;object-fit:cover;border:.4mm solid #fff;background:#fff;color:#0E8074}
    .al .qr{position:absolute;left:4mm;top:36.2mm;width:16.5mm;height:16.5mm;background:#fff;padding:.6mm;border-radius:1mm}
    .al .qr svg{width:100%;height:100%;display:block}
    .al .panel{position:absolute;left:24mm;top:11mm;right:3mm;bottom:3mm;background:#fff;border:.4mm solid #053D49;border-radius:3.2mm;padding:2mm 2.6mm}
    .al .lbl{color:#0E8074}
    .al .lbl::before{content:"";display:inline-block;width:1.2mm;height:1.2mm;background:#0E8074;margin-right:.8mm;vertical-align:middle}
    .al .row{display:flex;gap:3mm}.al .row>div{flex:1;min-width:0}
    .al .tok{position:absolute;right:2.6mm;bottom:1.4mm;font-family:Consolas,monospace;font-size:4.6pt;color:#5b7479}

    @media screen{body{padding:16px;background:#e9efef}.hint{font:13px Arial;color:#333;margin:0 0 10px}}
    @media print{.hint{display:none}}
</style></head>
<body>
<p class="hint">{{ count($items) }} {{ $kind === 'equipe' ? 'crachá(s)' : 'carteira(s)' }} · {{ $escola }} · imprima em A4, tamanho real (sem "ajustar à página"), de preferência em papel cartão, e recorte.</p>
<div class="sheet">
@forelse($items as $it)
    @if($kind === 'equipe')
        <div class="card eq">
            <img class="logo" src="{{ $logoClara }}" alt="Educora">
            <div class="tag">CRACHÁ DA EQUIPE<b>{{ $ano }}</b></div>
            <div class="info">
                <div class="lbl">Nome</div><div class="val" style="font-size:9.6pt;font-weight:700">{{ $it['nome'] }}</div>
                <div class="lbl">Função</div><div class="val">{{ $it['funcao'] }}</div>
                <div class="lbl">Unidade</div><div class="val">{{ $escola }}</div>
                <div class="grid">
                    <div><div class="lbl">Matrícula</div><div class="val">{{ $it['matricula'] ?: '—' }}</div></div>
                    <div><div class="lbl">Validade</div><div class="val">31/12/{{ $ano }}</div></div>
                </div>
            </div>
            @if($it['foto'])<img class="photo" src="{{ $it['foto'] }}" alt="">@else<div class="photo initials" aria-hidden="true">{{ $it['iniciais'] }}</div>@endif
            <div class="bar"></div>
        </div>
    @else
        <div class="card al">
            <div class="title">CARTEIRA ESTUDANTIL {{ $ano }}</div>
            <img class="logo" src="{{ $logo }}" alt="Educora">
            @if($it['foto'])<img class="photo" src="{{ $it['foto'] }}" alt="">@else<div class="photo initials" aria-hidden="true">{{ $it['iniciais'] }}</div>@endif
            <div class="qr">{!! $it['qr'] !!}</div>
            <div class="panel">
                <div class="lbl">Nome</div><div class="val" style="font-weight:700">{{ $it['nome'] }}</div>
                <div class="lbl">Escola</div><div class="val">{{ $escola }}</div>
                <div class="lbl">Etapa · turma</div><div class="val">{{ str_contains($it['turma'], (string) $it['etapa']) ? $it['turma'] : $it['etapa'] . ' · ' . $it['turma'] }}</div>
                <div class="row">
                    <div><div class="lbl">Nascimento</div><div class="val">{{ $it['nascimento'] ?: '—' }}</div></div>
                    <div><div class="lbl">Matrícula</div><div class="val">{{ $it['matricula'] }}</div></div>
                    <div><div class="lbl">Validade</div><div class="val">31/12/{{ $ano }}</div></div>
                </div>
            </div>
            <div class="tok">{{ $it['token'] }}</div>
        </div>
    @endif
@empty
    <p>Nada para imprimir.</p>
@endforelse
</div>
</body></html>
