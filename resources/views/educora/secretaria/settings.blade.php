@extends('educora.import.layout')

@php $signers = json_decode($row->signers ?? '[]', true) ?: []; @endphp

@section('edu-content')
    <p><a href="{{ route('educora.secretaria.index') }}">← Assistente de Secretaria</a></p>
    <h2 style="color:#053D49;margin:4px 0">Cabeçalho, logo e signatários</h2>
    <form method="get" class="edu-field" style="max-width:420px">
        <label for="escola">Configuração de</label>
        <select id="escola" name="escola" onchange="this.form.submit()">
            @if($ctx->canManageNetwork)<option value="">Rede (padrão para todas as escolas)</option>@endif
            @foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($schoolId === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach
        </select>
    </form>
    <form class="edu-box" method="post" action="{{ route('educora.secretaria.settings.save', ['escola' => $schoolId]) }}" enctype="multipart/form-data">@csrf
        <div class="edu-grid">
            <div class="edu-field"><label for="city_hall">Prefeitura</label><input id="city_hall" name="city_hall" value="{{ $row->city_hall ?? '' }}"></div>
            <div class="edu-field"><label for="department">Secretaria</label><input id="department" name="department" value="{{ $row->department ?? 'Secretaria Municipal de Educação' }}"></div>
            @if($schoolId)<div class="edu-field"><label for="school_name">Nome da escola no documento</label><input id="school_name" name="school_name" value="{{ $row->school_name ?? '' }}"></div>@endif
            <div class="edu-field"><label for="address">Endereço</label><input id="address" name="address" value="{{ $row->address ?? '' }}"></div>
            <div class="edu-field"><label for="contacts">Contatos</label><input id="contacts" name="contacts" value="{{ $row->contacts ?? '' }}"></div>
            <div class="edu-field"><label for="footer">Rodapé</label><input id="footer" name="footer" value="{{ $row->footer ?? '' }}"></div>
            <div class="edu-field"><label for="logo">Brasão ou logo autorizado (PNG/JPG até 1 MB)</label><input id="logo" name="logo" type="file" accept="image/png,image/jpeg"></div>
        </div>
        <h3 style="margin-top:12px">Signatários (na ordem das assinaturas)</h3>
        @foreach(array_pad($signers, 3, []) as $i => $s)
            <div style="display:flex;gap:8px;margin-bottom:6px">
                <input aria-label="Nome do signatário {{ $i + 1 }}" name="signers[{{ $i }}][nome]" value="{{ $s['nome'] ?? '' }}" placeholder="Nome">
                <input aria-label="Cargo do signatário {{ $i + 1 }}" name="signers[{{ $i }}][cargo]" value="{{ $s['cargo'] ?? '' }}" placeholder="Cargo">
            </div>
        @endforeach
        <p><small>A Educora identifica o sistema no rodapé; o documento identifica a instituição emissora. Documentos já emitidos não mudam.</small></p>
        <button class="edu-btn" type="submit">Salvar</button>
    </form>
@endsection
