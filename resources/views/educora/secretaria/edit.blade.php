@extends('educora.import.layout')

@php
    use App\Educora\Secretaria\Catalog; use App\Educora\Secretaria\Documents;
    $fields = $tpl ? Catalog::fieldsFor($doc->template_key, $doc->variant) : [];
    $response = json_decode($doc->response ?? '{}', true) ?: [];
    $title = $doc->template_key === 'ocorrencia_familia' ? 'Comunicado ao responsável sobre ocorrência escolar' : ($tpl['code'] . '. ' . $tpl['name']);
@endphp

@section('edu-content')
    <p><a href="{{ route('educora.secretaria.index') }}">← Assistente de Secretaria</a></p>
    <h2 style="color:#053D49;margin:4px 0">{{ $title }}{{ $tpl && isset($tpl['variants'][$doc->variant]) ? ' — ' . $tpl['variants'][$doc->variant] : '' }}</h2>
    <p>Situação: <strong>{{ Documents::STATUS[$doc->status] ?? $doc->status }}</strong>
        @if($doc->number) · Nº <strong>{{ str_pad($doc->number, 3, '0', STR_PAD_LEFT) }}/{{ $doc->number_year }}</strong>@endif
        @if($doc->subject_label) · {{ $doc->subject_label }}@endif
        @if($doc->restricted) · <span class="edu-tag warn">acesso restrito</span>@endif
        @if($doc->response_status === 'waiting') · <span class="edu-tag warn">aguardando resposta</span>@endif
        @if($doc->response_status === 'authorized') · <span class="edu-tag ok">autorizado</span>@endif
        @if($doc->response_status === 'denied') · <span class="edu-tag err">não autorizado</span>@endif
        @if($doc->cancel_reason) · Motivo do cancelamento: {{ $doc->cancel_reason }}@endif
    </p>

    @if($missing)
        <div class="edu-alert warn"><strong>Para emitir, falta:</strong><ul style="margin:4px 0 0 18px">@foreach($missing as $m)<li>{{ $m }}</li>@endforeach</ul></div>
    @endif

    <div class="edu-grid" style="grid-template-columns:minmax(300px,1fr) minmax(300px,1.2fr);align-items:start">
        <div>
            @if($editable)
            <form class="edu-box" method="post" action="{{ route('educora.secretaria.update', $doc->uuid) }}">@csrf
                <h3>Dados</h3>
                @foreach($fields as $key => $def)
                    @if(in_array($def['type'], ['auto', 'parent']))
                        <div class="edu-field" style="margin-bottom:8px"><label>{{ $def['label'] }} <small>(do i-Educar)</small></label>
                            <div style="padding:6px 8px;background:#EAF5F4;border-radius:4px">{{ $values[$key] ?? '— não informado' }}</div></div>
                    @elseif($def['type'] === 'checkbox')
                        <label style="display:block;margin-bottom:8px"><input type="checkbox" name="{{ $key }}" value="1" @checked(!empty($values[$key]))> {{ $def['label'] }}</label>
                    @elseif($def['type'] === 'textarea')
                        <div class="edu-field" style="margin-bottom:8px"><label for="f-{{ $key }}">{{ $def['label'] }}{{ !empty($def['required']) ? ' *' : '' }}</label>
                            <textarea id="f-{{ $key }}" name="{{ $key }}" rows="4" style="width:100%">{{ $values[$key] ?? '' }}</textarea></div>
                    @else
                        <div class="edu-field" style="margin-bottom:8px"><label for="f-{{ $key }}">{{ $def['label'] }}{{ !empty($def['required']) ? ' *' : '' }}</label>
                            <input id="f-{{ $key }}" type="{{ $def['type'] }}" name="{{ $key }}" value="{{ (json_decode($doc->fields, true) ?: [])[$key] ?? '' }}"></div>
                    @endif
                @endforeach
                <p>
                    <button class="edu-btn sec" type="submit">Salvar rascunho</button>
                    @if(!empty($tpl['review']) && $doc->status === 'draft')
                        <button class="edu-btn sec" type="submit" name="_enviar_revisao" value="1">Enviar para revisão</button>
                    @endif
                </p>
            </form>
            <form class="edu-box" method="post" action="{{ route('educora.secretaria.issue', $doc->uuid) }}" onsubmit="this.querySelector('button').disabled=true">@csrf
                <h3>Emitir</h3>
                <p><small>O número é atribuído só agora. A versão emitida fica guardada: mudanças posteriores de turma, diretor ou modelo não a alteram.</small></p>
                <button class="edu-btn" type="submit" @disabled($missing)>Emitir PDF</button>
            </form>
            @else
                <div class="edu-box">
                    <h3>Documento {{ mb_strtolower(Documents::STATUS[$doc->status] ?? '') }}</h3>
                    @if($doc->pdf_path)<p><a class="edu-btn" href="{{ route('educora.secretaria.pdf', $doc->uuid) }}" target="_blank" rel="noopener">Abrir PDF (2ª via = mesma versão emitida)</a></p>@endif
                    @if($doc->status === 'issued')
                        <form method="post" action="{{ route('educora.secretaria.action', $doc->uuid) }}" style="margin-top:10px">@csrf
                            <input type="hidden" name="acao" value="substituir"><button class="edu-btn sec" type="submit">Substituir (corrigir e reemitir)</button></form>
                        <form method="post" action="{{ route('educora.secretaria.action', $doc->uuid) }}" style="margin-top:10px">@csrf
                            <input type="hidden" name="acao" value="cancelar">
                            <div class="edu-field"><label for="motivo">Motivo do cancelamento</label><input id="motivo" name="motivo" required minlength="5"></div>
                            <button class="edu-btn sec" type="submit" onclick="return confirm('Cancelar este documento? O número não será reutilizado.')">Cancelar documento</button></form>
                    @endif
                </div>

                @if($doc->template_key === 'autorizacao' && $doc->status === 'issued')
                    <form class="edu-box" method="post" action="{{ route('educora.secretaria.action', $doc->uuid) }}">@csrf
                        <input type="hidden" name="acao" value="resposta">
                        <h3>Registrar resposta recebida</h3>
                        <label><input type="radio" name="resposta" value="authorized" required> Autorizou</label>
                        <label style="margin-left:12px"><input type="radio" name="resposta" value="denied"> Não autorizou</label>
                        <div class="edu-field"><label for="rdata">Data da resposta</label><input id="rdata" type="date" name="data" required></div>
                        <div class="edu-field"><label for="robs">Observação</label><input id="robs" name="observacao"></div>
                        <button class="edu-btn" type="submit">Registrar</button>
                    </form>
                @endif

                @if($doc->template_key === 'ocorrencia' && $doc->status === 'issued')
                    <form class="edu-box" method="post" action="{{ route('educora.secretaria.action', $doc->uuid) }}">@csrf
                        <input type="hidden" name="acao" value="via_familia">
                        <h3>Via da família</h3>
                        <p><small>Contém só os dados deste aluno, a descrição revisada, a providência, o convite e o contato.
                           Relatos reservados, anotações internas e outros estudantes ficam fora.</small></p>
                        <button class="edu-btn" type="submit">Gerar via da família</button>
                    </form>
                @endif

                @if($doc->template_key === 'ocorrencia_familia')
                    <div class="edu-box">
                        <h3>Entrega, ciência e manifestação (registros separados)</h3>
                        @foreach(['entregue' => 'Entrega à família', 'ciencia' => 'Ciência (recebimento da comunicação)', 'manifestacao' => 'Manifestação da família'] as $ev => $label)
                            <form method="post" action="{{ route('educora.secretaria.action', $doc->uuid) }}" style="margin-bottom:10px">@csrf
                                <input type="hidden" name="acao" value="familia"><input type="hidden" name="evento" value="{{ $ev }}">
                                <strong>{{ $label }}</strong>
                                @if(isset($response[$ev]))<span class="edu-tag ok">registrado em {{ $response[$ev]['data'] ?? '' }}</span>@endif
                                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:4px">
                                    <input type="date" name="data" aria-label="Data: {{ $label }}" required>
                                    @if($ev !== 'entregue')<input name="texto" aria-label="Texto: {{ $label }}" placeholder="{{ $ev === 'ciencia' ? 'Quem assinou a ciência' : 'Manifestação da família (ex.: discorda do relato)' }}" style="flex:1">@endif
                                    <button class="edu-btn sec" type="submit">Registrar</button>
                                </div>
                            </form>
                        @endforeach
                        <p><small>Ciência não significa concordância nem admissão. Nenhuma medida disciplinar é aplicada por este registro.</small></p>
                    </div>
                @endif
            @endif

            @if($children->isNotEmpty())
                <div class="edu-box"><h3>Documentos ligados</h3>
                    @foreach($children as $c)<div><a href="{{ route('educora.secretaria.edit', $c->uuid) }}">{{ $c->template_key === 'ocorrencia_familia' ? 'Via da família' : $c->template_key }}</a> — {{ Documents::STATUS[$c->status] ?? $c->status }}</div>@endforeach
                </div>
            @endif
            @if($doc->template_key === 'requerimento' && $doc->status === 'issued')
                <p><a class="edu-btn sec" href="{{ route('educora.secretaria.create', ['modelo' => 'protocolo']) }}">Emitir comprovante de protocolo</a></p>
            @endif

            <div class="edu-box"><h3>Histórico</h3>
                @foreach($events as $e)<div><small>{{ \Carbon\Carbon::parse($e->created_at)->format('d/m/Y H:i') }} — {{ $e->event }}{{ $e->note ? ': ' . $e->note : '' }}</small></div>@endforeach
            </div>
        </div>

        <div class="edu-box">
            <h3>Prévia {{ $editable ? '(rascunho)' : '(versão emitida)' }}</h3>
            <iframe title="Prévia do documento" src="{{ route('educora.secretaria.preview', $doc->uuid) }}" style="width:100%;height:900px;border:1px solid #CDE8E5;background:#fff" sandbox></iframe>
            <p><a href="{{ route('educora.secretaria.pdf', $doc->uuid) }}" target="_blank" rel="noopener">Ver em PDF</a></p>
        </div>
    </div>
@endsection
