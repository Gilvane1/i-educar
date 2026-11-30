<?php

namespace App\Educora\Secretaria;

use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Monta o HTML do documento (cópia fiel guardada na emissão) e o PDF A4. */
class Renderer
{
    public static function settings(int $institutionId, ?int $schoolId): object
    {
        $net = DB::table('educora_doc_settings')->where('institution_id', $institutionId)->whereNull('school_id')->first();
        $school = $schoolId ? DB::table('educora_doc_settings')->where('institution_id', $institutionId)->where('school_id', $schoolId)->first() : null;
        $schoolName = $schoolId ? trim((string) DB::selectOne('select relatorio.get_nome_escola(?) as n', [$schoolId])?->n) : null;
        $institution = DB::table('pmieducar.instituicao')->where('cod_instituicao', $institutionId)->first(['nm_instituicao', 'cidade']);
        $pick = fn ($field) => $school?->{$field} ?: $net?->{$field};

        return (object) [
            'city_hall' => $pick('city_hall') ?: ($institution?->nm_instituicao ? trim($institution->nm_instituicao) : null),
            'department' => $pick('department') ?: 'Secretaria Municipal de Educação',
            'school_name' => $school?->school_name ?: $schoolName,
            'address' => $pick('address'),
            'contacts' => $pick('contacts'),
            'footer' => $pick('footer'),
            'logo_path' => $pick('logo_path'),
            'city' => $institution?->cidade ? trim($institution->cidade) : null,
            'signers' => json_decode($school?->signers ?? $net?->signers ?? '[]', true) ?: [],
        ];
    }

    /** Texto final com {{campos}} substituídos (valores sempre escapados). */
    public static function text(string $template, array $values): string
    {
        $escaped = htmlspecialchars($template, ENT_QUOTES, 'UTF-8');

        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', function ($m) use ($values) {
            $v = $values[$m[1]] ?? '';

            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        }, $escaped);
    }

    public static function html(object $doc, array $values, string $bodyTemplate, string $title, array $signatures): string
    {
        $s = self::settings((int) $doc->institution_id, $doc->school_id ? (int) $doc->school_id : null);
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $body = nl2br(self::text($bodyTemplate, $values));
        $logo = '';
        if ($s->logo_path && Storage::disk('educora_private')->exists($s->logo_path)) {
            $data = base64_encode(Storage::disk('educora_private')->get($s->logo_path));
            $mime = str_ends_with(strtolower($s->logo_path), '.png') ? 'image/png' : 'image/jpeg';
            $logo = '<img src="data:' . $mime . ';base64,' . $data . '" style="height:60px;margin-bottom:4px" alt="">';
        }
        $issuedAt = $doc->issued_at ? Carbon::parse($doc->issued_at) : now();
        $dateLine = ($s->city ? $e($s->city) . ', ' : '') . $issuedAt->locale('pt_BR')->isoFormat('D [de] MMMM [de] YYYY');
        $number = $doc->number ? ' Nº ' . str_pad((string) $doc->number, 3, '0', STR_PAD_LEFT) . '/' . $doc->number_year : '';
        $signBlocks = '';
        $signers = $s->signers;
        foreach ($signatures as $i => $role) {
            $name = $signers[$i]['nome'] ?? '';
            $signBlocks .= '<div class="sig"><div class="line"></div>' . ($name ? $e($name) . '<br>' : '') . $e($signers[$i]['cargo'] ?? $role) . '</div>';
        }
        $verify = strtoupper(substr(str_replace('-', '', (string) $doc->uuid), 0, 10));
        $status = $doc->status === 'draft' || $doc->status === 'review' ? '<div class="draft">RASCUNHO — SEM VALIDADE</div>' : '';

        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>
            @page { margin: 2.2cm 2cm 2.6cm 2.5cm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; color: #111; line-height: 1.5; }
            .head { text-align: center; border-bottom: 1px solid #053D49; padding-bottom: 8px; margin-bottom: 18px; }
            .head .l1 { font-weight: bold; font-size: 11pt; } .head .l2 { font-size: 10pt; } .head .l3 { font-size: 10.5pt; font-weight: bold; }
            .head .l4 { font-size: 8.5pt; color: #333; }
            h1 { text-align: center; font-size: 13pt; margin: 12px 0 18px; text-transform: uppercase; letter-spacing: .5px; }
            .body { text-align: justify; } .date { margin-top: 26px; text-align: right; }
            .sigs { margin-top: 48px; } .sig { display: inline-block; width: 45%; margin: 0 2% 36px; text-align: center; font-size: 10pt; vertical-align: top; page-break-inside: avoid; }
            .sig .line { border-top: 1px solid #000; margin-bottom: 4px; height: 1px; }
            .draft { position: fixed; top: 40%; left: 0; right: 0; text-align: center; font-size: 34pt; color: rgba(160,0,0,.15); transform: rotate(-25deg); }
            .foot { position: fixed; bottom: -1.8cm; left: 0; right: 0; font-size: 8pt; color: #555; text-align: center; }
        </style></head><body>'
            . $status
            . '<div class="head">' . $logo
            . ($s->city_hall ? '<div class="l1">' . $e($s->city_hall) . '</div>' : '')
            . ($s->department ? '<div class="l2">' . $e($s->department) . '</div>' : '')
            . ($s->school_name ? '<div class="l3">' . $e($s->school_name) . '</div>' : '')
            . (($s->address || $s->contacts) ? '<div class="l4">' . $e(trim(($s->address ?? '') . ' ' . ($s->contacts ? '• ' . $s->contacts : ''))) . '</div>' : '')
            . '</div>'
            . '<h1>' . $e($title) . $e($number) . '</h1>'
            . '<div class="body">' . $body . '</div>'
            . '<div class="date">' . $dateLine . '.</div>'
            . ($signBlocks ? '<div class="sigs">' . $signBlocks . '</div>' : '')
            . '<div class="foot">' . ($s->footer ? $e($s->footer) . ' • ' : '') . 'Documento gerado pela Educora • modelo v' . (int) $doc->template_version
            . ' • verificação ' . $verify . '</div>'
            . '</body></html>';
    }

    public static function pdf(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);   // nenhum recurso externo é buscado
        $options->set('isPhpEnabled', false);       // nunca executar código embutido (a paginação usa a API do canvas)
        $options->set('isJavascriptEnabled', false);
        $options->set('chroot', storage_path('app/educora-private'));
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 40, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0.3, 0.3, 0.3]);

        return $dompdf->output();
    }
}
