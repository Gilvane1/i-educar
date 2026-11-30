@extends('educora.import.layout')

@php use App\Educora\WhatsApp\Config; use App\Educora\WhatsApp\Gateway; use App\Educora\WhatsApp\Phone; use App\Educora\Birthdays\Settings; @endphp

@section('edu-content')
    <h2 style="color:#053D49;margin:4px 0">Aniversários: configurações e pendências <small style="font-size:13px">(acesso restrito)</small></h2>

    <form method="get" class="edu-field" style="max-width:420px">
        <label for="escola">Escola</label>
        <select id="escola" name="escola" onchange="this.form.submit()">
            @foreach($ctx->allowedSchoolIds as $id)<option value="{{ $id }}" @selected($schoolId === $id)>{{ $ctx->schoolName($id) }}</option>@endforeach
        </select>
    </form>

    <div class="edu-alert {{ $effectiveMode === 'production' ? 'warn' : 'info' }}">
        Modo de envio efetivo: <strong>{{ Config::MODES[$effectiveMode] }}</strong>
        (servidor: {{ Config::MODES[$serverMode] }}{{ $net->production_authorized_by ? '; produção autorizada por administrador' : '; produção não autorizada' }}).
        @if($effectiveMode === 'simulation') Nenhuma mensagem sai: tudo fica registrado como prévia. @endif
        @if($effectiveMode === 'test') Todas as mensagens vão só para o número de teste {{ $testPhone ?? '(não configurado)' }}. @endif
    </div>

    {{-- Pendências --}}
    <div class="edu-box">
        <h3>Pendências cadastrais ({{ count($pending) }})</h3>
        @if($pending === [])<p>Nenhuma pendência na equipe ativa.</p>@else
        <table class="edu-table"><thead><tr><th>Nome</th><th>Pendência</th><th>Onde corrigir</th></tr></thead><tbody>
            @foreach($pending as $p)
                <tr><td>{{ $p->person->name }}</td><td>{{ implode(', ', $p->issues) }}</td>
                    <td><a href="/intranet/atendidos_cad.php?cod_pessoa_fj={{ $p->person->id }}">Cadastro da pessoa</a> ou nova importação</td></tr>
            @endforeach
        </tbody></table>@endif
    </div>

    {{-- Equipe e preferências --}}
    <form class="edu-box" method="post" action="{{ route('educora.birthdays.preferences', ['escola' => $schoolId]) }}">@csrf
        <h3>Equipe ativa e preferências ({{ count($team) }})</h3>
        <p><small>Importar um telefone não ativa a felicitação. Marque só com o consentimento da pessoa.</small></p>
        <div style="overflow-x:auto"><table class="edu-table">
            <thead><tr><th>Nome</th><th>Nascimento</th><th>Celular</th><th>Função / categoria</th><th>Aparece na lista</th><th>Recebe felicitação no WhatsApp</th></tr></thead>
            <tbody>
            @foreach($team as $t)
                <tr>
                    <td>{{ $t->person->name }}@if($t->person->preferred_name !== $t->person->name)<br><small>prefere: {{ $t->person->preferred_name }}</small>@endif</td>
                    <td>{{ $t->person->birth ? \Carbon\Carbon::parse($t->person->birth)->format('d/m/Y') : '—' }}</td>
                    <td>{{ Phone::pretty($t->person->phone) ?? '—' }}</td>
                    <td>{{ implode(' e ', $t->roles) ?: '—' }}<br><small>{{ implode(', ', $t->categories) }}</small></td>
                    <td><input type="checkbox" aria-label="Aparece na lista: {{ $t->person->name }}" name="pessoas[{{ $t->person->id }}][lista]" value="1" @checked($t->person->show_in_list)></td>
                    <td><input type="checkbox" aria-label="Recebe felicitação: {{ $t->person->name }}" name="pessoas[{{ $t->person->id }}][whatsapp]" value="1" @checked($t->person->receive_whatsapp)></td>
                </tr>
            @endforeach
            </tbody></table></div>
        <p><button class="edu-btn" type="submit">Salvar preferências</button></p>
    </form>

    {{-- Resumo da direção --}}
    <form class="edu-box" method="post" action="{{ route('educora.birthdays.school', ['escola' => $schoolId]) }}">@csrf
        <h3>A. Resumo da direção desta escola</h3>
        <p>No horário escolhido, os aniversariantes do dia aparecem no painel e, se ativado, vão por WhatsApp aos destinatários
           administrativos autorizados abaixo. Sem aniversariantes, nada é enviado.</p>
        <label><input type="checkbox" name="summary_enabled" value="1" @checked($school->summary_enabled)> Enviar o resumo pelo WhatsApp</label>
        <div class="edu-field" style="max-width:160px;margin-top:8px"><label for="summary_time">Horário local</label>
            <input id="summary_time" type="time" name="summary_time" value="{{ $school->summary_time }}"></div>
        <table class="edu-table" style="max-width:620px;margin-top:8px"><thead><tr><th>Destinatário autorizado</th><th>Celular</th></tr></thead><tbody>
            @foreach(array_pad($school->summary_recipients, max(3, count($school->summary_recipients) + 1), []) as $i => $r)
                <tr><td><input aria-label="Nome do destinatário {{ $i + 1 }}" type="text" maxlength="120" name="recipients[{{ $i }}][nome]" value="{{ $r['nome'] ?? '' }}"></td>
                    <td><input aria-label="Celular do destinatário {{ $i + 1 }}" type="text" maxlength="30" name="recipients[{{ $i }}][telefone]" value="{{ isset($r['telefone']) ? Phone::pretty($r['telefone']) : '' }}" placeholder="(11) 90000-0000"></td></tr>
            @endforeach
        </tbody></table>
        <p><button class="edu-btn" type="submit">Salvar resumo da escola</button></p>
    </form>

    {{-- Rede --}}
    @if($ctx->canManageNetwork)
    <form class="edu-box" method="post" action="{{ route('educora.birthdays.network', ['escola' => $schoolId]) }}">@csrf
        <h3>B. Felicitação individual (configuração da rede)</h3>
        <p>Mensagem privada a quem tem vínculo ativo, celular válido e aceitou receber. Uma por pessoa no ano, mesmo com
           vínculos em várias escolas (nesse caso, assinada pela rede).</p>
        <label><input type="checkbox" name="greeting_enabled" value="1" @checked($net->greeting_enabled)> Enviar felicitações</label>
        <div class="edu-grid" style="margin-top:8px">
            <div class="edu-field"><label for="greeting_time">Horário local</label><input id="greeting_time" type="time" name="greeting_time" value="{{ $net->greeting_time }}"></div>
            <div class="edu-field"><label for="network_name">Nome da rede (assinatura)</label><input id="network_name" name="network_name" maxlength="191" value="{{ $net->network_name }}"></div>
            <div class="edu-field"><label for="time_zone">Fuso horário</label><input id="time_zone" name="time_zone" value="{{ $net->time_zone }}"></div>
            <div class="edu-field"><label for="feb29_rule">Nascidos em 29 de fevereiro</label>
                <select id="feb29_rule" name="feb29_rule">@foreach(Settings::FEB29_RULES as $k => $label)<option value="{{ $k }}" @selected($net->feb29_rule === $k)>{{ $label }}</option>@endforeach</select></div>
        </div>
        <div class="edu-field" style="margin-top:8px"><label for="greeting_template">Texto (use {nome} e {escola_ou_rede})</label>
            <textarea id="greeting_template" name="greeting_template" rows="3" maxlength="600" style="width:100%">{{ $net->greeting_template }}</textarea></div>
        <p style="margin-bottom:4px"><strong>Prévia</strong> (pessoa de uma escola):</p>
        <pre style="white-space:pre-wrap;font-family:inherit;background:#EAF5F4;padding:8px;border-radius:6px">{{ $greetingPreview }}</pre>
        <p style="margin-bottom:4px">(pessoa em duas escolas):</p>
        <pre style="white-space:pre-wrap;font-family:inherit;background:#EAF5F4;padding:8px;border-radius:6px">{{ $greetingPreviewNetwork }}</pre>
        <p><button class="edu-btn" type="submit">Salvar configuração da rede</button></p>
    </form>
    @endif

    @if($isAdmin)
    <form class="edu-box" method="post" action="{{ route('educora.birthdays.production', ['escola' => $schoolId]) }}">@csrf
        <h3>Envios reais (somente administrador)</h3>
        <p>Produção só vale com as duas chaves: <code>EDUCORA_WHATSAPP_MODE=production</code> no servidor <strong>e</strong> esta autorização.</p>
        @if($net->production_authorized_by)
            <input type="hidden" name="autorizar" value="0">
            <p>Autorizado em {{ \Carbon\Carbon::parse($net->production_authorized_at)->format('d/m/Y H:i') }}.</p>
            <button class="edu-btn sec" type="submit">Remover autorização</button>
        @else
            <input type="hidden" name="autorizar" value="1">
            <button class="edu-btn" type="submit" onclick="return confirm('Autorizar envios reais de WhatsApp para a rede?')">Autorizar envios reais</button>
        @endif
    </form>
    @endif

    {{-- Mensagens --}}
    <div class="edu-box">
        <h3>Mensagens recentes</h3>
        <p><small>"Aceita pela W-API" significa que a API recebeu; ainda não confirma a entrega.</small></p>
        @if($messages->isEmpty())<p>Nenhuma mensagem registrada.</p>@else
        <table class="edu-table"><thead><tr><th>#</th><th>Data</th><th>Tipo</th><th>Modo</th><th>Destinatário</th><th>Destino</th><th>Situação</th><th></th></tr></thead><tbody>
            @foreach($messages as $m)
                <tr><td>{{ $m->id }}</td><td>{{ \Carbon\Carbon::parse($m->reference_date)->format('d/m/Y') }}</td>
                    <td>{{ $m->purpose === 'birthday_greeting' ? 'Felicitação' : 'Resumo' }}</td><td>{{ Config::MODES[$m->mode] ?? $m->mode }}</td>
                    <td>{{ $m->recipient_label }}</td><td>{{ $m->masked_destination ?? '—' }}</td>
                    <td>{{ Gateway::STATUS_LABELS[$m->status] ?? $m->status }}@if($m->error)<br><small>{{ $m->error }}</small>@endif</td>
                    <td>@if(in_array($m->status, ['failed', 'uncertain']))
                        <form method="post" action="{{ route('educora.birthdays.requeue', ['id' => $m->id, 'escola' => $schoolId]) }}">@csrf
                            @if($m->status === 'uncertain')<input type="hidden" name="confirmar_incerto" value="1">@endif
                            <button class="edu-btn sec" type="submit" @if($m->status === 'uncertain') onclick="return confirm('Confira antes se a pessoa já recebeu. Reenviar mesmo assim?')" @endif>Reenviar</button></form>
                    @endif</td></tr>
            @endforeach
        </tbody></table>@endif
    </div>
@endsection
