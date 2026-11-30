@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Crachás da equipe</h2>
    <p>Crachá com foto para professores, gestão, secretaria, merendeiras, porteiros, limpeza e terceirizados com lotação ativa.
        A foto é a mesma do cadastro da pessoa no i-Educar.</p>

    <form method="get" class="edu-box" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
        <div class="edu-field"><label for="escola">Escola</label>
            <select id="escola" name="escola">@foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($schoolId === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach</select></div>
        <div class="edu-field"><label for="ano">Ano</label><input id="ano" name="ano" type="number" value="{{ $year }}" style="width:100px"></div>
        <button class="edu-btn sec" type="submit">Mostrar</button>
        <a class="edu-btn" target="_blank" rel="noopener" href="{{ route('educora.badges.print', ['escola' => $schoolId, 'ano' => $year]) }}">Imprimir todos os crachás</a>
    </form>

    <div class="edu-box">
        <h3>{{ count($staff) }} pessoa(s) com lotação ativa</h3>
        @if(!$staff)
            <p>Nenhuma lotação ativa nesta escola e ano.</p>
        @else
        <table class="edu-table">
            <thead><tr><th scope="col">Foto</th><th scope="col">Nome</th><th scope="col">Função</th><th scope="col">Crachá</th>@if($canEdit)<th scope="col">Trocar foto</th>@endif</tr></thead>
            <tbody>
            @foreach($staff as $s)
                <tr>
                    <td>@if($s->tem_foto)<img src="{{ route('educora.photo', $s->person) }}" alt="Foto de {{ $s->nome }}" width="44" height="56" style="object-fit:cover;border-radius:4px">@else<span class="edu-tag warn">sem foto</span>@endif</td>
                    <td>{{ $s->nome }}</td>
                    <td>{{ $s->funcoes }}</td>
                    <td><a target="_blank" rel="noopener" href="{{ route('educora.badges.print', ['escola' => $schoolId, 'ano' => $year, 'pessoas' => [$s->person]]) }}">imprimir</a></td>
                    @if($canEdit)
                        <td><form method="post" enctype="multipart/form-data" action="{{ route('educora.photo.store', $s->person) }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf
                            <input type="file" name="foto" accept="image/jpeg,image/png,image/gif,image/webp" required aria-label="Foto de {{ $s->nome }}">
                            <button class="edu-btn sec" type="submit">Salvar</button></form></td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
        <p style="font-size:12px;color:#555;margin-top:8px">Foto é dado pessoal: use só com autorização da pessoa e para identificação na escola.</p>
    </div>
@endsection
