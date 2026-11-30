@extends('educora.import.layout')

@php
    use App\Educora\Prontuario\Extract;
    $t = $data['tabs']; $s = $data['student']; $role = $data['role'];
    $labels = ['identificacao' => 'Identificação e responsáveis', 'trajetoria' => 'Trajetória escolar', 'academica' => 'Vida acadêmica',
        'acompanhamento' => 'Acompanhamento pedagógico', 'familia' => 'Família e atendimentos', 'documentos' => 'Documentos',
        'ocorrencias' => 'Ocorrências e encaminhamentos', 'entrada_saida' => 'Entrada e saída', 'linha_do_tempo' => 'Linha do tempo'];
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
@endphp

@section('edu-content')
    <div class="edu-box" style="border-left:4px solid #053D49">
        <h2 style="color:#053D49;margin:0">{{ $s['nome_aluno'] ?? 'Aluno' }}</h2>
        <p style="margin:6px 0 0">Matrícula {{ $s['matricula'] ?? '—' }} · {{ isset($s['school_id']) ? $ctx->schoolName($s['school_id']) : '—' }} ·
            Turma {{ $s['turma'] ?? '—' }} · Ano letivo {{ $s['ano_letivo'] ?? '—' }}
            @if(!empty($s['nome_responsavel'])) · Responsável: {{ $s['nome_responsavel'] }}@endif</p>
        <p style="margin:4px 0 0"><small>Informações atualizadas em {{ now()->format('d/m/Y H:i') }}
            @if($role === 'teacher') · Você vê apenas as orientações pedagógicas da sua turma.@endif</small></p>
    </div>

    <style>
        .edu-tabs{display:flex;flex-wrap:wrap;gap:4px;margin:10px 0;border-bottom:2px solid #CDE8E5}
        .edu-tabs button{border:0;background:#EAF5F4;color:#053D49;padding:8px 12px;border-radius:6px 6px 0 0;cursor:pointer;font-size:13px}
        .edu-tabs button[aria-selected="true"]{background:#053D49;color:#fff}
        .edu-tabs button:focus-visible{outline:3px solid #1BB3A4;outline-offset:1px}
        .tab-pane{display:none}.tab-pane.active{display:block}
    </style>
    <div class="edu-tabs" role="tablist" aria-label="Seções do prontuário">
        @foreach($t as $key => $v)<button type="button" role="tab" id="btn-{{ $key }}" aria-controls="tab-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $labels[$key] }}</button>@endforeach
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var tabs = Array.prototype.slice.call(document.querySelectorAll('.edu-tabs [role=tab]'));
            function show(btn) {
                tabs.forEach(function (b) {
                    var on = b === btn; b.setAttribute('aria-selected', on); b.tabIndex = on ? 0 : -1;
                    document.getElementById(b.getAttribute('aria-controls')).classList.toggle('active', on);
                });
                btn.focus();
            }
            tabs.forEach(function (b, i) {
                b.addEventListener('click', function () { show(b); });
                b.addEventListener('keydown', function (e) {
                    if (e.key === 'ArrowRight') show(tabs[(i + 1) % tabs.length]);
                    if (e.key === 'ArrowLeft') show(tabs[(i - 1 + tabs.length) % tabs.length]);
                });
            });
            if (location.search.indexOf('ano=') > -1 || location.search.indexOf('tipo=') > -1) { var tl = document.getElementById('btn-linha_do_tempo'); if (tl) show(tl); }
        });
    </script>
    <div class="tab-content">
    @foreach($t as $key => $v)
        <div class="tab-pane {{ $loop->first ? 'active' : '' }}" id="tab-{{ $key }}" role="tabpanel" aria-labelledby="btn-{{ $key }}"><div class="edu-box">
        @switch($key)
            @case('identificacao')
                <p><strong>{{ $v['nome'] }}</strong>{{ $v['nome'] !== $v['nome_civil'] ? ' (nome civil: ' . $v['nome_civil'] . ')' : '' }} · nascimento {{ $fmt($v['nascimento']) }}</p>
                <table class="edu-table"><thead><tr><th>Vínculo</th><th>Nome</th><th>Contato</th><th>Recebe documentos</th><th>Contato de emergência</th></tr></thead><tbody>
                    @forelse($v['responsaveis'] as $g)<tr><td>{{ $g['vinculo'] }}</td><td>{{ $g['nome'] }}</td><td>{{ $g['contato'] ?? '—' }}</td><td>{{ $g['recebe_documentos'] }}</td><td>{{ $g['emergencia'] }}</td></tr>
                    @empty<tr><td colspan="5">Nenhum responsável cadastrado.</td></tr>@endforelse
                </tbody></table>
                <p><strong>Autorizações:</strong> @forelse($v['autorizacoes'] as $a){{ ['waiting' => 'aguardando resposta', 'authorized' => 'autorizado', 'denied' => 'não autorizado'][$a->response_status] ?? '—' }} ({{ $fmt($a->issued_at) }}); @empty nenhuma. @endforelse</p>
                <p><small>Cadastro atualizado em {{ $fmt($v['atualizado_em']) }}.</small></p>
                @break
            @case('trajetoria')
                @foreach($v as $m)
                    <p><strong>{{ $m['ano'] }}</strong> — {{ $m['escola'] }} — {{ $m['serie'] ?? '' }} — {{ $m['situacao'] }} (matrícula em {{ $fmt($m['data_matricula']) }}{{ $m['encerramento'] ? ', encerrada em ' . $fmt($m['encerramento']) : '' }})</p>
                    <ul>@foreach($m['turmas'] as $mt)<li>{{ trim($mt->nm_turma) }} — desde {{ $fmt($mt->data_enturmacao) }}{{ $mt->ativo ? '' : ' até ' . $fmt($mt->data_exclusao) }}{{ $mt->transferido ? ' · transferido' : '' }}{{ $mt->remanejado ? ' · remanejado' : '' }}</li>@endforeach</ul>
                @endforeach
                @break
            @case('academica')
                <p><small>Origem: {{ $v['origem'] }}</small></p>
                @if($v['pendente'])<div class="edu-alert warn">{{ $v['mensagem'] }}</div>
                @else
                    <table class="edu-table"><thead><tr><th>Componente</th><th>Etapa</th><th>Nota</th><th>Recuperação</th></tr></thead><tbody>
                        @foreach($v['notas'] as $n)<tr><td>{{ $n->nome }}</td><td>{{ $n->etapa }}</td><td>{{ $n->nota_arredondada ?? 'sem lançamento' }}</td><td>{{ $n->nota_recuperacao ?? '—' }}</td></tr>@endforeach
                    </tbody></table>
                @endif
                @break
            @case('acompanhamento')
                @forelse($v as $a)
                    <div style="border-bottom:1px solid #e3efee;padding:6px 0">
                        <strong>{{ $a['titulo'] }}</strong> <span class="edu-tag">{{ $a['tipo'] }}</span> <span class="edu-tag {{ $a['situacao'] === 'concluido' ? 'ok' : 'warn' }}">{{ $a['situacao'] }}</span>
                        @if($a['orientacao'])<div>Orientação: {{ $a['orientacao'] }}</div>@endif
                        <small>Responsável: {{ $a['responsavel'] ?? '—' }} · prazo {{ $fmt($a['prazo']) }}</small>
                        @if($role === 'restricted' && !empty($a['reservado']))<div class="edu-alert warn" style="margin:4px 0">Reservado: {{ $a['reservado'] }}</div>@endif
                        @if($role === 'restricted' && !empty($a['tem_anexo']))<a href="{{ route('educora.prontuario.notes.attachment', [$person, $a['id']]) }}">Anexo (restrito)</a>@endif
                        @if($role !== 'teacher' && $a['situacao'] !== 'concluido')
                            <form method="post" action="{{ route('educora.prontuario.notes.conclude', [$person, $a['id']]) }}" style="display:inline">@csrf<button class="edu-btn sec" type="submit">Concluir</button></form>
                        @endif
                    </div>
                @empty<p>Nenhum acompanhamento registrado.</p>@endforelse
                @if($role !== 'teacher')
                    <form method="post" action="{{ route('educora.prontuario.notes', $person) }}" enctype="multipart/form-data" style="margin-top:10px">@csrf
                        <h3>Registrar acompanhamento</h3>
                        <div class="edu-grid">
                            <div class="edu-field"><label for="kind">Tipo</label><select id="kind" name="kind">@foreach(['atendimento' => 'Atendimento', 'estrategia' => 'Estratégia de apoio', 'adaptacao' => 'Adaptação', 'pei' => 'Plano individual', 'retorno' => 'Retorno', 'conquista' => 'Conquista'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="edu-field"><label for="title">Título</label><input id="title" name="title" required></div>
                            <div class="edu-field"><label for="responsible">Responsável</label><input id="responsible" name="responsible"></div>
                            <div class="edu-field"><label for="due_date">Prazo</label><input id="due_date" type="date" name="due_date"></div>
                        </div>
                        <div class="edu-field"><label for="guidance">Orientação ao professor (visível à equipe da turma)</label><textarea id="guidance" name="guidance" rows="2" style="width:100%"></textarea></div>
                        @if($role === 'restricted')
                            <div class="edu-field"><label for="restricted_notes">Relatório reservado (restrito)</label><textarea id="restricted_notes" name="restricted_notes" rows="2" style="width:100%"></textarea></div>
                            <div class="edu-field"><label for="attachment">Anexo (restrito)</label><input id="attachment" type="file" name="attachment"></div>
                        @endif
                        <button class="edu-btn" type="submit">Registrar</button>
                    </form>
                @endif
                @break
            @case('familia')
                @forelse($v as $f)<div><a href="{{ route('educora.secretaria.edit', $f->uuid) }}">{{ $f->tipo }}</a> — {{ $fmt($f->data) }} — {{ $f->status }}{{ $f->resposta ? ' · resposta: ' . $f->resposta : '' }}</div>
                @empty<p>Nenhuma convocação ou atendimento.</p>@endforelse
                <p><small>Convocação enviada não é atendimento realizado: cada um aparece separado.</small></p>
                @break
            @case('documentos')
                @forelse($v as $d)<div><a href="{{ route('educora.secretaria.edit', $d->uuid) }}">{{ $d->template_key }}</a>{{ $d->number ? ' nº ' . $d->number . '/' . $d->number_year : '' }} — {{ $d->status }}{{ $d->cancel_reason ? ' (' . $d->cancel_reason . ')' : '' }}{{ $d->replaced_by_id ? ' · substituído' : '' }}</div>
                @empty<p>Nenhum documento.</p>@endforelse
                @break
            @case('ocorrencias')
                @forelse($v as $o)<div>{{ $fmt($o->date) }} — {{ $o->status }}{{ $o->protocol ? ' · protocolo ' . $o->protocol : '' }}{{ $o->outcome ? ' · ' . $o->outcome : '' }}{{ $o->incorrect ? ' · estudante identificado por engano (sem efeito)' : '' }}
                    @can('view', \App\Process::EDUCORA_APURACAO) <a href="{{ route('educora.apuracao.show', $o->uuid) }}">abrir autos</a>@endcan</div>
                @empty<p>Nenhum registro que você possa consultar.</p>@endforelse
                <p><small>Relatos, anexos e informações sobre terceiros ficam no procedimento restrito.</small></p>
                @break
            @case('entrada_saida')
                <form method="get" style="display:flex;gap:8px;margin-bottom:8px"><label for="desde">Desde</label><input id="desde" type="date" name="desde" value="{{ request('desde') }}"><button class="edu-btn sec" type="submit">Consultar</button></form>
                <p><small>Movimentação da portaria. Não marca presença nem falta nas disciplinas.</small></p>
                @forelse($v as $g)<div>{{ \Carbon\Carbon::parse($g->occurred_at)->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }} — {{ $g->kind }} ({{ $g->method }}){{ $g->status !== 'valido' ? ' · ' . $g->status : '' }} — {{ $ctx->schoolName((int) $g->school_id) }}</div>
                @empty<p>Nenhuma movimentação no período.</p>@endforelse
                @break
            @case('linha_do_tempo')
                <form method="get" style="display:flex;gap:8px;margin-bottom:8px">
                    <input type="number" name="ano" value="{{ $year }}" placeholder="Ano letivo" aria-label="Ano letivo" style="width:120px">
                    <select name="tipo" aria-label="Tipo"><option value="">Todos</option>@foreach(['trajetoria' => 'Trajetória', 'apoio' => 'Apoios', 'conquista' => 'Conquistas', 'documento' => 'Documentos', 'ocorrencia' => 'Registros encerrados'] as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach</select>
                    <button class="edu-btn sec" type="submit">Filtrar</button></form>
                @forelse($v as $e)<div>{{ $fmt($e['data']) }} — {{ $e['texto'] }}</div>@empty<p>Nenhum evento.</p>@endforelse
                @break
        @endswitch
        </div></div>
    @endforeach
    </div>

    @if($role !== 'teacher')
        <form class="edu-box" method="post" action="{{ route('educora.prontuario.extract', $person) }}" target="_blank">@csrf
            <h3>Extrato do prontuário</h3>
            <p><small>Ocorrências, anotações reservadas e anexos pedagógicos nunca entram no extrato.</small></p>
            <div class="edu-grid">
                <div class="edu-field"><label for="finalidade">Finalidade</label><input id="finalidade" name="finalidade" required placeholder="Ex.: matrícula em outra escola"></div>
                <div class="edu-field"><label for="ano">Ano letivo (opcional)</label><input id="ano" name="ano" type="number"></div>
            </div>
            @foreach(Extract::SECTIONS as $k => $l)<label style="margin-right:12px"><input type="checkbox" name="secoes[]" value="{{ $k }}" {{ in_array($k, ['trajetoria', 'academica']) ? 'checked' : '' }}> {{ $l }}</label>@endforeach
            <p><button class="edu-btn sec" type="submit" name="formato" value="previa">Prévia</button>
               <button class="edu-btn" type="submit" name="formato" value="pdf">Emitir PDF</button></p>
        </form>
    @endif
@endsection
