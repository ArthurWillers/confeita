<?php

namespace App\Services;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Str;

class PixPayload
{
    /**
     * Build a static EMVCo / Banco Central BR Code payload for Pix Copia e Cola.
     */
    public function generate(
        string $pixKey,
        string $merchantName,
        string $merchantCity,
        int $amountCents,
        string $txid = '***',
    ): string {
        $key = trim($pixKey);
        $name = $this->sanitizeText($merchantName, 25, 'CONFEITA');
        $city = $this->sanitizeText($merchantCity, 15, 'BRASIL');
        $cleanTxid = $this->sanitizeTxid($txid);

        $merchantAccount = $this->tlv('00', 'br.gov.bcb.pix').$this->tlv('01', $key);
        $additionalData = $this->tlv('05', $cleanTxid);

        $payload = $this->tlv('00', '01')
            .$this->tlv('26', $merchantAccount)
            .$this->tlv('52', '0000')
            .$this->tlv('53', '986');

        if ($amountCents > 0) {
            $payload .= $this->tlv('54', number_format($amountCents / 100, 2, '.', ''));
        }

        $payload .= $this->tlv('58', 'BR')
            .$this->tlv('59', $name)
            .$this->tlv('60', $city)
            .$this->tlv('62', $additionalData)
            .'6304';

        return $payload.$this->crc16($payload);
    }

    /**
     * Render a Pix payload as an inline SVG data URI (no GD required).
     */
    public function qrSvgDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'scale' => 6,
            'outputBase64' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Compute CRC16-CCITT (polynomial 0x1021, initial value 0xFFFF).
     */
    public function crc16(string $payload): string
    {
        $polynomial = 0x1021;
        $result = 0xFFFF;
        $length = strlen($payload);

        for ($offset = 0; $offset < $length; $offset++) {
            $result ^= (ord($payload[$offset]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($result <<= 1) & 0x10000) {
                    $result ^= $polynomial;
                }
                $result &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($result), 4, '0', STR_PAD_LEFT));
    }

    private function tlv(string $id, string $value): string
    {
        $length = str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT);

        return $id.$length.$value;
    }

    private function sanitizeText(string $value, int $maxLength, string $fallback): string
    {
        $ascii = Str::ascii(trim($value));
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $ascii) ?? '');
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        if ($clean === '') {
            return $fallback;
        }

        return substr($clean, 0, $maxLength);
    }

    private function sanitizeTxid(string $txid): string
    {
        $clean = trim($txid);
        if ($clean === '' || $clean === '***') {
            return '***';
        }

        $alnum = preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($clean)) ?? '';

        return $alnum !== '' ? substr($alnum, 0, 25) : '***';
    }
}
