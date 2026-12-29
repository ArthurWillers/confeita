<?php

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\RaffleTicketStatus;
use App\Models\BakerySetting;
use App\Models\Order;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\RaffleTicket;
use App\Support\Money;
use Illuminate\Support\Collection;

class WhatsAppMessageBuilder
{
    public function url(string $phone, string $message): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        $normalized = str_starts_with($digits, '55') ? $digits : '55'.$digits;

        return 'https://wa.me/'.$normalized.'?text='.rawurlencode($message);
    }

    public function orderConfirmation(Order $order): string
    {
        $bakery = BakerySetting::current()->bakery_name;
        $date = $order->delivery_at->format('d/m \à\s H:i');
        $type = $order->delivery_type === DeliveryType::Delivery ? 'entrega' : 'retirada';
        $items = $order->items
            ->map(fn ($item): string => '- '.$item->formattedQuantity().' '.$item->unit.' de '.$item->product_name
                .(filled($item->notes) ? ' ('.$item->notes.')' : ''))
            ->implode("\n");

        return "Oi, {$order->customer->name}! Anotei sua encomenda na {$bakery}:\n\n"
            ."{$items}\n\n"
            ."Data de {$type}: {$date}\n"
            .'Total: '.Money::format($order->total_cents)
            .($order->deposit_cents > 0 ? "\nSinal: ".Money::format($order->deposit_cents) : '')
            ."\n\nQualquer dúvida, me chama por aqui.";
    }

    public function orderDepositRequest(Order $order, ?string $pixCode = null): string
    {
        $date = $order->delivery_at->format('d/m');
        $amount = Money::format($order->deposit_cents > 0 ? $order->deposit_cents : $order->total_cents);

        $message = "Oi, {$order->customer->name}! Para confirmar sua encomenda do dia {$date}, o sinal é de {$amount}.";

        if ($pixCode !== null && $pixCode !== '') {
            $message .= "\n\nPix copia e cola:\n{$pixCode}";
        }

        return $message."\n\nQuando pagar, me manda o comprovante por aqui.";
    }

    public function orderBalanceRequest(Order $order, ?string $pixCode = null): string
    {
        $date = $order->delivery_at->format('d/m');
        $amount = Money::format($order->remainingCents());

        $message = "Oi, {$order->customer->name}! O restante da sua encomenda do dia {$date} é de {$amount}.";

        if ($pixCode !== null && $pixCode !== '') {
            $message .= "\n\nPix copia e cola:\n{$pixCode}";
        }

        return $message."\n\nQuando pagar, me manda o comprovante por aqui.";
    }

    public function orderPixChargeUrl(Order $order, BakerySetting $setting, PixPayload $pix, bool $isDeposit): string
    {
        $phone = (string) ($order->customer->phone ?? '');
        if (trim($phone) === '') {
            return '';
        }

        $amountCents = $isDeposit
            ? ($order->deposit_cents > 0 ? $order->deposit_cents : $order->total_cents)
            : $order->remainingCents();

        if ($amountCents <= 0) {
            return '';
        }

        $pixCode = null;
        if ($setting->hasValidPixConfiguration()) {
            $pixCode = $pix->generate(
                pixKey: $setting->pix_key,
                merchantName: $setting->pixMerchantName(),
                merchantCity: $setting->pix_city,
                amountCents: $amountCents,
                txid: 'ENC'.$order->id,
            );
        }

        $message = $isDeposit
            ? $this->orderDepositRequest($order, $pixCode)
            : $this->orderBalanceRequest($order, $pixCode);

        return $this->url($phone, $message);
    }

    public function orderPickupReminder(Order $order): string
    {
        $date = $order->delivery_at->format('d/m \à\s H:i');
        $action = $order->delivery_type === DeliveryType::Delivery
            ? "sai para entrega em {$order->delivery_address}"
            : 'estará pronta para retirada';

        $remaining = $order->remainingCents();
        $balanceText = $remaining > 0 ? "\nFalta acertar: ".Money::format($remaining) : '';

        return "Oi, {$order->customer->name}! Passando para lembrar que sua encomenda {$action} no dia {$date}.{$balanceText}";
    }

    public function orderThankYou(Order $order): string
    {
        $bakery = BakerySetting::current()->bakery_name;

        return "Oi, {$order->customer->name}! Muito obrigado pela encomenda na {$bakery}. Espero que gostem! Quando precisar, estou por aqui.";
    }

    /**
     * @param  array<int, int>  $numbers
     */
    public function raffleConfirmation(
        string $raffleTitle,
        string $buyerName,
        array $numbers,
        int $totalCents,
        bool $isPaid,
        ?string $pixCode = null,
    ): string {
        sort($numbers);
        $list = implode(', ', array_map(fn (int $n): string => str_pad((string) $n, 2, '0', STR_PAD_LEFT), $numbers));
        $total = Money::format($totalCents);

        if ($isPaid) {
            return "Oi, {$buyerName}! Pagamento confirmado na rifa \"{$raffleTitle}\".\nSeus números: {$list}\nTotal pago: {$total}\n\nBoa sorte!";
        }

        $message = "Oi, {$buyerName}! Separei seus números na rifa \"{$raffleTitle}\":\nNúmeros: {$list}\nTotal: {$total}";

        if ($pixCode !== null && $pixCode !== '') {
            $message .= "\n\nPix copia e cola:\n{$pixCode}";
        }

        return $message."\n\nQuando pagar, me avisa que eu já marco como pago.";
    }

    public function raffleWinner(string $raffleTitle, string $winnerName, int $winnerNumber): string
    {
        $formatted = str_pad((string) $winnerNumber, 2, '0', STR_PAD_LEFT);

        return "Parabéns, {$winnerName}! Você ganhou a rifa \"{$raffleTitle}\" com o número {$formatted}! Me chama aqui para combinarmos a entrega do prêmio.";
    }

    /**
     * @param  Collection<int, RaffleTicket>  $tickets
     * @param  Collection<int, RafflePrize>  $prizes
     */
    public function raffleStatusPost(Raffle $raffle, Collection $tickets, Collection $prizes, string $pixKey = ''): string
    {
        $lines = ["*{$raffle->title}*"];

        if ($prizes->count() > 1) {
            $lines[] = '';
            $lines[] = '*Prêmios:*';
            foreach ($prizes as $prize) {
                $lines[] = "{$prize->position}º {$prize->description}";
            }
        } elseif ($prizes->count() === 1) {
            $firstPrize = $prizes->first();
            if ($firstPrize !== null && $firstPrize->description !== $raffle->title) {
                $lines[] = "Prêmio: {$firstPrize->description}";
            }
        }

        $lines[] = '';
        $lines[] = 'Valor: '.Money::format($raffle->ticket_price_cents).' por número';
        $lines[] = 'Sorteio: '.$raffle->draw_date->format('d/m/Y');

        $availableCount = $tickets->where('status', RaffleTicketStatus::Available)->count();
        $lines[] = "Números livres: {$availableCount} de {$raffle->total_numbers}";
        $lines[] = '';

        $chunks = $tickets->chunk(5);
        foreach ($chunks as $chunk) {
            $row = $chunk->map(function (RaffleTicket $ticket): string {
                $num = $ticket->formattedNumber();

                return $ticket->status === RaffleTicketStatus::Available ? $num : "~{$num}~";
            })->implode('  ');
            $lines[] = $row;
        }

        $lines[] = '';
        $lines[] = 'Livres: número normal | Ocupados: ~riscado~';

        if (trim($pixKey) !== '') {
            $lines[] = 'Chave Pix: '.trim($pixKey);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, RafflePrize>  $prizes
     */
    public function raffleResultsPost(Raffle $raffle, Collection $prizes): string
    {
        $lines = ["*Resultado da rifa: {$raffle->title}*"];

        if ($raffle->drawn_at !== null) {
            $lines[] = 'Sorteio realizado em '.$raffle->drawn_at->format('d/m/Y \à\s H:i');
        }

        $lines[] = '';

        if ($prizes->isNotEmpty()) {
            foreach ($prizes as $prize) {
                $lines[] = "{$prize->position}º prêmio ({$prize->description}): nº {$prize->formattedWinnerNumber()} - {$prize->winner_name}";
            }
        } elseif ($raffle->winner_number !== null) {
            $num = str_pad((string) $raffle->winner_number, 2, '0', STR_PAD_LEFT);
            $lines[] = "Ganhador: nº {$num} - {$raffle->winner_name}";
        }

        $lines[] = '';
        $lines[] = 'Obrigado a todos que participaram!';

        return implode("\n", $lines);
    }
}
