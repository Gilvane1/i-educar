@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Apuração de ocorrências <small style="font-size:13px">(acesso restrito)</small></h2>
    <p>Registre o fato uma vez e acompanhe cada estudante separadamente. Abrir um registro não atribui responsabilidade.
       A decisão é sempre humana; a Educora não recomenda medidas.</p>
    @if(!$settings || !$settings->procedure_name || !$settings->regulation)
        <div class="edu-alert warn">Rito da rede ainda não configurado: o registro e o acompanhamento funcionam, mas a abertura formal fica pendente
            até a Secretaria Municipal informar nome do procedimento, norma e prazos.</div>
    @endif

    <div class="edu-box" style="overflow-x:auto">
        <h3>Registros das suas escolas</h3>
        <table class="edu-table"><thead><tr><th>Data</th><th>Escola</th><th>Situação</th><th>Protocolo</th><th></th></tr></thead><tbody>
            @forelse($cases as $c)<tr><td>{{ \Carbon\Carbon::parse($c->fact_date)->format('d/m/Y') }}</td><td>{{ $ctx->schoolName((int) $c->school_id) }}</td>
                <td>{{ $c->status }}</td><td>{{ $c->protocol_number ? $c->protocol_number . '/' . $c->protocol_year : '—' }}</td>
                <td><a href="{{ route('educora.apuracao.show', $c->uuid) }}">Abrir</a></td></tr>
            @empty<tr><td colspan="5">Nenhum registro.</td></tr>@endforelse
        </tbody></table>{{ $cases->links() }}
    </div>

    <form method="get" class="edu-box" style="display:flex;gap:10px;align-items:flex-end">
        <div class="edu-field" style="flex:1"><label for="busca">Novo registro — buscar estudantes envolvidos</label><input id="busca" name="busca" value="{{ request('busca') }}"></div>
        <button class="edu-btn sec" type="submit">Buscar</button>
    </form>
    @if($results)
    <form class="edu-box" method="post" action="{{ route('educora.apuracao.store') }}">@csrf
        <h3>Registro inicial</h3>
        @foreach($results as $r)<label style="display:block"><input type="checkbox" name="matriculas[]" value="{{ $r->cod_matricula }}"> {{ $r->nome }} — {{ $r->nm_turma ?? 'sem turma' }} — {{ $ctx->schoolName((int) $r->school_id) }}</label>@endforeach
        <div class="edu-grid" style="margin-top:8px">
            <div class="edu-field"><label for="school_id">Escola</label><select id="school_id" name="school_id">@foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}">{{ $ctx->schoolName($id) }}</option>@endforeach</select></div>
            <div class="edu-field"><label for="fact_date">Data</label><input id="fact_date" type="date" name="fact_date" required></div>
            <div class="edu-field"><label for="fact_time">Horário</label><input id="fact_time" type="time" name="fact_time"></div>
            <div class="edu-field"><label for="place">Local</label><input id="place" name="place"></div>
        </div>
        @foreach(['description' => 'Descrição objetiva *', 'observed_facts' => 'Fatos observados diretamente', 'third_party_reports' => 'Relatos de terceiros', 'unconfirmed_info' => 'Informações ainda não confirmadas'] as $k => $l)
            <div class="edu-field"><label for="{{ $k }}">{{ $l }}</label><textarea id="{{ $k }}" name="{{ $k }}" rows="2" style="width:100%" {{ $k === 'description' ? 'required' : '' }}></textarea></div>
        @endforeach
        <button class="edu-btn" type="submit">Registrar</button>
    </form>
    @endif

    @if($ctx->canManageNetwork)
    <form class="edu-box" method="post" action="{{ route('educora.apuracao.settings') }}">@csrf
        <h3>Configuração do rito (Secretaria Municipal)</h3>
        <p><small>Preencha com as regras oficiais da rede. A Educora não cria artigos, prazos, comissões ou medidas.</small></p>
        <div class="edu-grid">
            <div class="edu-field"><label for="procedure_name">Nome oficial do procedimento</label><input id="procedure_name" name="procedure_name" value="{{ $settings->procedure_name ?? '' }}"></div>
            <div class="edu-field"><label for="regulation">Norma/regimento aplicável</label><input id="regulation" name="regulation" value="{{ $settings->regulation ?? '' }}"></div>
            <div class="edu-field"><label for="regulation_version">Versão do regimento</label><input id="regulation_version" name="regulation_version" value="{{ $settings->regulation_version ?? '' }}"></div>
            <div class="edu-field"><label for="statement_days">Prazo de manifestação (dias)</label><input id="statement_days" type="number" name="statement_days" value="{{ $settings->statement_days ?? '' }}"></div>
            <div class="edu-field"><label for="review_authority">Autoridade revisora</label><input id="review_authority" name="review_authority" value="{{ $settings->review_authority ?? '' }}"></div>
            <div class="edu-field"><label for="appeal_days">Prazo de recurso (dias)</label><input id="appeal_days" type="number" name="appeal_days" value="{{ $settings->appeal_days ?? '' }}"></div>
            <div class="edu-field"><label for="protection_protocol">Protocolo de proteção imediata</label><input id="protection_protocol" name="protection_protocol" value="{{ $settings->protection_protocol ?? '' }}"></div>
            <div class="edu-field"><label for="retention">Guarda e destinação dos registros</label><input id="retention" name="retention" value="{{ $settings->retention ?? '' }}"></div>
        </div>
        <label><input type="checkbox" name="appeal_allowed" value="1" @checked($settings->appeal_allowed ?? false)> Há previsão local de reconsideração/recurso</label>
        <p><button class="edu-btn" type="submit">Salvar configuração</button></p>
    </form>
    @endif
@endsection
