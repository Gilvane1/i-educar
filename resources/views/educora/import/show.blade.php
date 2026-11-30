@extends('educora.import.layout')

@php
    use App\Educora\Import\Fields;
    use App\Educora\Import\Models\ImportRow;
    $counts = $batch->counts ?? [];
    $processing = $batch->status === 'processing';
    $editable = $batch->status === 'validated';
    $blocking = ($counts['invalid'] ?? 0) + $pendingReview;
@endphp

@section('edu-content')
    @if($processing)<script>setTimeout(function(){ location.reload(); }, 4000);</script>@endif
    <h2 style="color:#053D49;margin:4px 0">{{ $batch->file_name }}</h2>
    <ol class="edu-steps" aria-label="Etapas">
        <li>1. Arquivo</li><li>2. Colunas</li>
        <li class="{{ $editable ? 'on' : '' }}">3. Prévia</li><li class="{{ $processing ? 'on' : '' }}">4. Gravação</li>
        <li class="{{ in_array($batch->status, ['completed','partial','failed']) ? 'on' : '' }}">5. Resultado</li>
    </ol>
    <p>
        Situação: <strong>{{ $batch->statusLabel() }}</strong> ·
        Escola: <strong>{{ $batch->school_id ? $ctx->schoolName($batch->school_id) : 'toda a rede' }}</strong> ·
        Origem: <strong>{{ $batch->source_system }}</strong> · Ano: <strong>{{ $batch->year }}</strong> ·
        Lote {{ \Illuminate\Support\Str::limit($batch->uuid, 8, '') }}
        @if($batch->confirmed_at) · Confirmado em {{ $batch->confirmed_at->format('d/m/Y H:i') }} @endif
    </p>

    @if($processing)
        <div class="edu-alert info" role="status">Gravando os registros… Esta página se atualiza sozinha. Pode fechar: a gravação continua.</div>
    @endif
    @if($batch->status === 'failed' || ($batch->status === 'partial' && ($counts['erros_gravacao'] ?? 0) > 0))
        <div class="edu-alert warn">{{ $batch->error ?? 'Algumas linhas não puderam ser gravadas.' }}
            <form method="post" action="{{ route('educora.import.resume', $batch) }}" style="display:inline">@csrf
                <button class="edu-btn" type="submit">Retomar gravação</button></form>
            <small>O que já foi gravado não será repetido.</small></div>
    @endif
    @if(in_array($batch->status, ['completed','partial']))
        <div class="edu-alert info">Gravados: <strong>{{ $counts['gravados'] ?? 0 }}</strong>.
            @if($batch->status === 'partial') Ficaram pendências: baixe o relatório, corrija e importe de novo (é seguro reimportar o mesmo arquivo). @endif
            @if(collect(['vinculos','profissionais','alunos','responsaveis'])->isNotEmpty())
                A sincronização com o i-Diário é um passo separado: se ela falhar, não é preciso importar de novo.
            @endif
        </div>
    @endif

    <div class="edu-cards" role="navigation" aria-label="Filtrar linhas">
        <a class="edu-card {{ $filter === 'resumo' ? 'on' : '' }}" href="{{ route('educora.import.show', [$batch, 'ver' => 'resumo']) }}"><strong>{{ array_sum(array_intersect_key($counts, ImportRow::ACTION_LABELS)) }}</strong>Todas as linhas</a>
        @foreach(['create' => 'Novos', 'update' => 'Atualizações', 'unchanged' => 'Sem alteração', 'review' => 'Revisar correspondência', 'invalid' => 'Linhas com pendência', 'unsupported' => 'Não gravadas nesta versão', 'example' => 'Exemplos ignorados'] as $key => $label)
            @if(($counts[$key] ?? 0) > 0 || in_array($key, ['create','update','invalid']))
                <a class="edu-card {{ $filter === $key ? 'on' : '' }}" href="{{ route('educora.import.show', [$batch, 'ver' => $key]) }}"><strong>{{ $counts[$key] ?? 0 }}</strong>{{ $label }}</a>
            @endif
        @endforeach
    </div>

    <p>
        <a class="edu-btn sec" href="{{ route('educora.import.pending', $batch) }}">Baixar relatório de pendências (Excel)</a>
        @if($editable)
            <a class="edu-btn sec" href="{{ route('educora.import.mapping', $batch) }}">Voltar e ajustar colunas</a>
        @endif
    </p>

    @if($editable && $filter === 'review' && $rows->count())
        <form method="post" action="{{ route('educora.import.decisions', $batch) }}">@csrf
    @endif

    <div class="edu-box" style="overflow-x:auto">
        <table class="edu-table">
            <thead><tr><th>Aba / linha</th><th>Código</th><th>Registro</th><th>Situação</th><th>O que será gravado / motivo</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php $d = $row->data ?? []; @endphp
                <tr>
                    <td>{{ Fields::CATEGORIES[$row->category]['sheet'] ?? $row->sheet }}<br><small>linha {{ $row->row_number }}</small></td>
                    <td>{{ $row->external_id }}</td>
                    <td>{{ $d['nome'] ?? ($d['funcao'] ?? '') }}
                        @if($row->category === 'vinculos' && !empty($d['school_id']))<br><small>{{ $ctx->schoolName((int) $d['school_id']) }} · {{ $d['ano'] ?? '' }}</small>@endif
                    </td>
                    <td>
                        <span class="edu-tag {{ in_array($row->action, ['invalid']) ? 'err' : (in_array($row->action, ['review','unsupported']) ? 'warn' : 'ok') }}">{{ $row->actionLabel() }}</span>
                        @if($row->result === 'done')<br><span class="edu-tag ok">gravado</span>@endif
                        @if($row->result === 'error')<br><span class="edu-tag err">não gravado</span>@endif
                    </td>
                    <td>
                        @foreach($row->changes ?? [] as $field => [$old, $new])
                            <div>{{ $field }}: @if($old !== null)<span class="edu-old">{{ $old }}</span> → @endif<span class="edu-new">{{ $new }}</span></div>
                        @endforeach
                        @foreach($row->messages ?? [] as $m)
                            <div class="{{ ($m['level'] ?? '') === 'erro' ? 'edu-old' : '' }}" style="text-decoration:none">{{ ($m['level'] ?? '') === 'erro' ? '⚠️' : 'ℹ️' }} {{ !empty($m['field']) ? $m['field'] . ': ' : '' }}{{ $m['text'] }}</div>
                        @endforeach
                        @if($row->result_message)<div class="edu-old" style="text-decoration:none">⚠️ {{ $row->result_message }}</div>@endif
                        @if($row->action === 'review')
                            <div style="margin-top:6px">
                                @foreach($row->candidates ?? [] as $c)
                                    <label style="display:block">
                                        <input type="radio" name="decision[{{ $row->id }}]" value="link:{{ $c['id'] }}" @checked($row->decision === 'link' && (int) $row->target_id === (int) $c['id']) @disabled(!$editable)>
                                        É a mesma pessoa: {{ $c['nome'] }}{{ $c['nascimento'] ? ', nascida(o) em ' . $c['nascimento'] : '' }} ({{ $c['motivo'] }})
                                    </label>
                                @endforeach
                                <label style="display:block"><input type="radio" name="decision[{{ $row->id }}]" value="create" @checked($row->decision === 'create') @disabled(!$editable)> É outra pessoa: criar cadastro novo</label>
                                <label style="display:block"><input type="radio" name="decision[{{ $row->id }}]" value="skip" @checked($row->decision === 'skip') @disabled(!$editable)> Não importar esta linha agora</label>
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Nenhuma linha neste filtro.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $rows->links() }}
    </div>

    @if($editable && $filter === 'review' && $rows->count())
        <button class="edu-btn" type="submit">Salvar decisões</button></form>
    @endif

    @if($editable)
        <form class="edu-box" method="post" action="{{ route('educora.import.confirm', $batch) }}" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Confirmando…';">
            @csrf
            <input type="hidden" name="fingerprint" value="{{ $batch->validation_fingerprint }}">
            <h3>Confirmar a importação</h3>
            <p>Serão gravados <strong>{{ $counts['create'] ?? 0 }}</strong> novos e <strong>{{ $counts['update'] ?? 0 }}</strong> atualizações.
               Linhas sem alteração, exemplos e tipos "não gravados nesta versão" não mudam nada.</p>
            @if($blocking > 0)
                <div class="edu-alert warn">Há {{ $counts['invalid'] ?? 0 }} linha(s) com pendência e {{ $pendingReview }} aguardando sua decisão de revisão.
                    Registros que dependem delas (por exemplo, o vínculo de um profissional rejeitado) também ficam pendentes.</div>
                <label><input type="checkbox" name="only_valid" value="1"> Importar apenas registros válidos (as pendências ficam para depois)</label>
            @endif
            <p><button class="edu-btn" type="submit">Confirmar e gravar</button>
               <button class="edu-btn sec" type="submit" form="cancel-form">Cancelar lote</button></p>
        </form>
        <form id="cancel-form" method="post" action="{{ route('educora.import.cancel', $batch) }}">@csrf</form>
    @endif
@endsection
