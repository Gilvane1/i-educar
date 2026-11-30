@extends('layout.default')

@push('styles')
    <link rel="stylesheet" href="{{ Asset::get('css/ieducar.css') }}"/>
    <style>
        .edu-box{border:1px solid #CDE8E5;border-radius:8px;padding:16px 18px;margin:12px 0;background:#fff}
        .edu-box h3{margin:0 0 8px;color:#053D49;font-size:17px}
        .edu-steps{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 14px;padding:0;list-style:none}
        .edu-steps li{background:#EAF5F4;color:#053D49;border-radius:16px;padding:4px 12px;font-size:13px}
        .edu-steps li.on{background:#053D49;color:#fff}
        .edu-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}
        .edu-field label{display:block;font-weight:600;margin-bottom:4px;color:#053D49}
        .edu-field input,.edu-field select{width:100%;max-width:100%;box-sizing:border-box}
        .edu-btn{display:inline-block;background:#0E8074;color:#fff!important;border:0;border-radius:6px;padding:9px 16px;font-weight:600;cursor:pointer;text-decoration:none}
        .edu-btn:hover,.edu-btn:focus-visible{background:#053D49}
        .edu-btn.sec{background:#fff;color:#0E8074!important;border:1px solid #0E8074}
        .edu-btn[disabled]{background:#9fb3b5;cursor:not-allowed}
        .edu-alert{padding:10px 12px;border-radius:6px;margin:8px 0}
        .edu-alert.err{background:#ffeeee;color:#a33}
        .edu-alert.info{background:#EAF5F4;color:#053D49}
        .edu-alert.warn{background:#fff7e0;color:#7a5b00}
        .edu-table{width:100%;border-collapse:collapse}
        .edu-table th,.edu-table td{padding:7px 8px;border-bottom:1px solid #e3efee;text-align:left;font-size:13px;vertical-align:top}
        .edu-table th{background:#EAF5F4;color:#053D49}
        .edu-cards{display:flex;flex-wrap:wrap;gap:10px;margin:10px 0}
        .edu-card{border:1px solid #CDE8E5;border-radius:8px;padding:10px 14px;min-width:130px;text-decoration:none;color:#053D49!important;background:#fff}
        .edu-card strong{display:block;font-size:22px}
        .edu-card.on{border-color:#053D49;box-shadow:0 0 0 2px #053D49 inset}
        .edu-tag{display:inline-block;border-radius:10px;padding:1px 8px;font-size:12px;background:#EAF5F4;color:#053D49}
        .edu-tag.err{background:#ffeeee;color:#a33}.edu-tag.warn{background:#fff7e0;color:#7a5b00}.edu-tag.ok{background:#e6f6ec;color:#1d6b3a}
        .edu-old{color:#8a3b3b;text-decoration:line-through}.edu-new{color:#1d6b3a;font-weight:600}
    </style>
@endpush

@section('content')
<div style="padding:4px 2px">
    @if($errors->any())
        <div class="edu-alert err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @foreach(['success' => 'info', 'info' => 'info'] as $k => $cls)
        @if(session($k))<div class="edu-alert {{ $cls }}" role="status">{{ session($k) }}</div>@endif
    @endforeach
    @yield('edu-content')
</div>
@endsection
