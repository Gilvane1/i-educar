@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Prontuário do aluno</h2>
    <form method="get" class="edu-box" style="display:flex;gap:10px;align-items:flex-end">
        <div class="edu-field" style="flex:1"><label for="busca">Buscar aluno (nome, código ou matrícula)</label>
            <input id="busca" name="busca" value="{{ request('busca') }}" minlength="2" required></div>
        <button class="edu-btn" type="submit">Buscar</button>
    </form>
    @if($results)
        <div class="edu-box"><table class="edu-table"><thead><tr><th>Aluno</th><th>Matrícula</th><th>Ano</th><th>Turma</th><th>Escola</th></tr></thead><tbody>
            @foreach($results as $r)
                <tr><td><a href="{{ route('educora.prontuario.show', $persons[$r->cod_matricula]) }}">{{ $r->nome }}</a></td>
                    <td>{{ $r->cod_matricula }}</td><td>{{ $r->ano }}</td><td>{{ $r->nm_turma ?? '—' }}</td><td>{{ $ctx->schoolName((int) $r->school_id) }}</td></tr>
            @endforeach
        </tbody></table></div>
    @elseif(request('busca'))
        <p>Nenhum aluno encontrado nas suas escolas.</p>
    @endif
@endsection
