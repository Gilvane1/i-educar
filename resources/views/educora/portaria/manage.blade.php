@extends('educora.import.layout')

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Portaria — gestão</h2>
    <form method="get" style="display:flex;gap:8px;margin-bottom:8px">
        <select name="escola" aria-label="Escola" onchange="this.form.submit()">@foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($schoolId === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach</select>
    </form>

    <form class="edu-box" method="post" action="{{ route('educora.portaria.settings') }}">@csrf
        <input type="hidden" name="escola" value="{{ $schoolId }}">
        <h3>Avisos por WhatsApp (habilite entrada e saída separadamente)</h3>
        <label><input type="checkbox" name="notify_entry" value="1" @checked($settings->notify_entry)> Avisar entrada</label>
        <label style="margin-left:12px"><input type="checkbox" name="notify_exit" value="1" @checked($settings->notify_exit)> Avisar saída</label>
        <div class="edu-field"><label for="et">Modelo de entrada ({escola}, {nome_preferido_do_aluno}, {data}, {hora_do_evento})</label><textarea id="et" name="entry_template" rows="2" style="width:100%">{{ $settings->entry_template }}</textarea></div>
        <div class="edu-field"><label for="xt">Modelo de saída</label><textarea id="xt" name="exit_template" rows="2" style="width:100%">{{ $settings->exit_template }}</textarea></div>
        <div class="edu-field" style="max-width:260px"><label for="tz">Fuso horário</label><input id="tz" name="time_zone" value="{{ $settings->time_zone }}"></div>
        <p><small>A mensagem padrão não inclui CPF, endereço, foto nem dados de quem retirou. Os envios reais seguem o modo da Educora (simulação/teste/produção).</small></p>
        <button class="edu-btn" type="submit">Salvar avisos</button>
    </form>

    <form method="get" class="edu-box" style="display:flex;gap:8px;align-items:flex-end">
        <input type="hidden" name="escola" value="{{ $schoolId }}">
        <div class="edu-field" style="flex:1"><label for="busca">Aluno (carteirinha e autorizações)</label><input id="busca" name="busca" value="{{ request('busca') }}"></div>
        <button class="edu-btn sec" type="submit">Buscar</button>
    </form>
    @foreach($results as $r)<div><a href="{{ route('educora.portaria.manage', ['escola' => $schoolId, 'aluno' => $persons[$r->cod_matricula]]) }}">{{ $r->nome }} — {{ $r->nm_turma ?? 'sem turma' }} — matrícula {{ $r->cod_matricula }}</a></div>@endforeach

    <form method="post" target="_blank" action="{{ route('educora.portaria.class.cards') }}" class="edu-box" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">@csrf
        <input type="hidden" name="escola" value="{{ $schoolId }}">
        <div class="edu-field"><label for="turma-lote">Carteirinhas da turma inteira (com foto)</label>
            <select id="turma-lote" name="turma" required>@foreach($classes as $t)<option value="{{ $t->cod_turma }}">{{ $t->nm_turma }}</option>@endforeach</select></div>
        <button class="edu-btn" type="submit">Imprimir carteirinhas da turma</button>
        <small style="flex-basis:100%;color:#555">Quem ainda não tem carteirinha ativa recebe a primeira via. Folha A4 com cartões em tamanho real.</small>
    </form>

    @if($student)
        <div class="edu-box">
            <h3>{{ $student['nome'] }} — turma {{ $student['turma'] ?? '—' }}</h3>
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:6px 0">
                @if($student['foto'])<img src="{{ $student['foto'] }}" alt="Foto de {{ $student['nome'] }}" width="66" height="84" style="object-fit:cover;border-radius:6px">@else<span class="edu-tag warn">sem foto</span>@endif
                <form method="post" enctype="multipart/form-data" action="{{ route('educora.photo.store', $student['person_id']) }}" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">@csrf
                    <label for="foto-aluno">Foto do aluno (aparece na carteirinha e na portaria)</label>
                    <input id="foto-aluno" type="file" name="foto" accept="image/jpeg,image/png,image/gif,image/webp" required>
                    <button class="edu-btn sec" type="submit">Salvar foto</button></form>
            </div>
            <h4>Carteirinhas</h4>
            @foreach($student['cartoes'] as $c)
                <div>{{ $c->status === 'active' ? 'ATIVA' : 'revogada' }} — emitida em {{ \Carbon\Carbon::parse($c->issued_at)->format('d/m/Y H:i') }}{{ $c->revoked_reason ? ' — ' . $c->revoked_reason : '' }}
                    @if($c->status === 'active')
                        <a href="{{ route('educora.portaria.card', ['id' => $c->id, 'escola' => $schoolId]) }}" target="_blank" rel="noopener">imprimir</a>
                        <form method="post" action="{{ route('educora.portaria.card.revoke', $c->id) }}" style="display:inline">@csrf<input type="hidden" name="motivo" value="perda/extravio"><button class="edu-btn sec" type="submit">Revogar</button></form>
                    @endif</div>
            @endforeach
            <form method="post" action="{{ route('educora.portaria.card.issue') }}" style="margin-top:6px">@csrf
                <input type="hidden" name="escola" value="{{ $schoolId }}"><input type="hidden" name="aluno" value="{{ $student['person_id'] }}">
                <input name="motivo" placeholder="Motivo (ex.: perda)" aria-label="Motivo"><button class="edu-btn" type="submit">Emitir nova carteirinha (revoga a anterior)</button></form>

            <h4 style="margin-top:14px">Avisos, retirada e saída desacompanhada</h4>
            <table class="edu-table"><thead><tr><th>Tipo</th><th>Nome</th><th>Vínculo</th><th>Celular</th><th>Validade</th><th>Restrição</th><th></th></tr></thead><tbody>
                @foreach($student['pessoas'] as $p)
                    <tr style="{{ $p->active ? '' : 'opacity:.5' }}"><td>{{ ['aviso' => 'Recebe avisos', 'retirada' => 'Pode retirar', 'sozinho' => 'Sai desacompanhado', 'emergencia' => 'Contato de emergência (não recebe avisos)'][$p->kind] }}</td>
                        <td>{{ $p->name }}</td><td>{{ $p->relation }}</td><td>{{ \App\Educora\WhatsApp\Phone::mask($p->phone) ?? '—' }}</td>
                        <td>{{ $p->valid_from ? \Carbon\Carbon::parse($p->valid_from)->format('d/m/Y') : '—' }} a {{ $p->valid_until ? \Carbon\Carbon::parse($p->valid_until)->format('d/m/Y') : '—' }}</td>
                        <td>{{ $p->restricted ? 'SIM: ' . $p->restriction_note : '—' }}</td>
                        <td>@if($p->active)<form method="post" action="{{ route('educora.portaria.person.off', $p->id) }}">@csrf<button class="edu-btn sec" type="submit">Desativar</button></form>@endif</td></tr>
                @endforeach
            </tbody></table>
            <form method="post" action="{{ route('educora.portaria.person') }}" style="margin-top:8px">@csrf
                <input type="hidden" name="escola" value="{{ $schoolId }}"><input type="hidden" name="aluno" value="{{ $student['person_id'] }}">
                <div class="edu-grid">
                    <div class="edu-field"><label for="k">Tipo</label><select id="k" name="kind"><option value="aviso">Recebe avisos</option><option value="retirada">Pode retirar</option><option value="sozinho">Sai desacompanhado</option><option value="emergencia">Contato de emergência</option></select></div>
                    <div class="edu-field"><label for="n">Nome</label><input id="n" name="name"></div>
                    <div class="edu-field"><label for="rel">Vínculo</label><input id="rel" name="relation"></div>
                    <div class="edu-field"><label for="doc">Documento (final, p/ conferência)</label><input id="doc" name="document_hint" maxlength="20"></div>
                    <div class="edu-field"><label for="ph">Celular</label><input id="ph" name="phone"></div>
                    <div class="edu-field"><label for="vf">Válido de</label><input id="vf" type="date" name="valid_from"></div>
                    <div class="edu-field"><label for="vu">até</label><input id="vu" type="date" name="valid_until"></div>
                    <div class="edu-field"><label for="rn">Restrição (se houver)</label><input id="rn" name="restriction_note"></div>
                </div>
                <label><input type="checkbox" name="restricted" value="1"> Há restrição vigente (portaria encaminha à direção)</label>
                <p><button class="edu-btn" type="submit">Adicionar</button></p>
            </form>
        </div>
    @endif
@endsection
