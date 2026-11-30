<?php

namespace App\Educora\Portaria;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\DB;

/**
 * Carteirinha com identificador aleatório e revogável. O QR contém só o token
 * (ex.: EDU-7K2M...): quem ler fora do sistema não vê nenhum dado do aluno.
 */
class Cards
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sem 0/O/1/I

    public static function newToken(): string
    {
        $t = '';
        for ($i = 0; $i < 20; $i++) {
            $t .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return 'EDU-' . $t;
    }

    /** Emite nova carteirinha e revoga a(s) anterior(es) do aluno. */
    public static function issue(int $institutionId, int $studentPersonId, int $userId, string $reason = 'nova via'): object
    {
        return DB::transaction(function () use ($institutionId, $studentPersonId, $userId, $reason) {
            DB::table('educora_student_cards')->where('student_person_id', $studentPersonId)->where('institution_id', $institutionId)
                ->where('status', 'active')->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => mb_substr($reason, 0, 200)]);
            $id = DB::table('educora_student_cards')->insertGetId([
                'institution_id' => $institutionId, 'student_person_id' => $studentPersonId, 'token' => self::newToken(),
                'status' => 'active', 'issued_by' => $userId, 'issued_at' => now(),
            ]);

            return DB::table('educora_student_cards')->find($id);
        });
    }

    public static function revoke(int $cardId, int $institutionId, string $reason): void
    {
        DB::table('educora_student_cards')->where('id', $cardId)->where('institution_id', $institutionId)->where('status', 'active')
            ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => mb_substr($reason, 0, 200)]);
    }

    public static function qrSvg(string $token): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'svgUseFillAttributes' => true,
        ]);

        return (new QRCode($options))->render($token);
    }
}
