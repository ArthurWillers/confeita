<?php

use App\Services\PixPayload;

test('generates valid EMVCo BR Code payload with known CRC16', function () {
    $pix = new PixPayload;

    // Known CRC16-CCITT (0x1021, init 0xFFFF) standard test vector
    expect($pix->crc16('123456789'))->toBe('29B1');

    // Known reference vector from Banco Central do Brasil manual (Static Pix)
    $withoutCrc = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***6304';
    expect($pix->crc16($withoutCrc))->toBe('1D3D');

    $payload = $pix->generate(
        pixKey: '11999998888',
        merchantName: 'Doces da Maria',
        merchantCity: 'São Paulo',
        amountCents: 6050,
        txid: 'ENC12',
    );

    expect($payload)->toStartWith('000201')
        ->toContain('br.gov.bcb.pix')
        ->toContain('11999998888')
        ->toContain('540560.50')
        ->toContain('5914DOCES DA MARIA')
        ->toContain('6009SAO PAULO')
        ->toContain('0505ENC12')
        ->and(substr($payload, -4))->toBe($pix->crc16(substr($payload, 0, -4)));
});

test('renders QR code as SVG data URI', function () {
    $pix = new PixPayload;
    $payload = $pix->generate('11999998888', 'Confeita', 'Brasil', 5000);
    $svgUri = $pix->qrSvgDataUri($payload);

    expect($svgUri)->toStartWith('data:image/svg+xml;base64,');
});
