<?php

namespace App\Jobs;

use App\Enums\ProductAvailability;
use App\Models\BakerySetting;
use App\Models\Product;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateMenuPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function handle(): void
    {
        $setting = BakerySetting::current();
        $setting->update(['menu_pdf_status' => 'generating']);

        $products = Product::query()
            ->where('is_active', true)
            ->where('availability', ProductAvailability::Available->value)
            ->orderByRaw("CASE WHEN category IS NULL OR category = '' THEN 1 ELSE 0 END")
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product): array {
                $photoUri = null;
                if ($product->photo_path !== null && Storage::disk('public')->exists($product->photo_path)) {
                    $fullPath = Storage::disk('public')->path($product->photo_path);
                    $mime = @mime_content_type($fullPath) ?: 'image/jpeg';
                    $bytes = @file_get_contents($fullPath);
                    if ($bytes !== false) {
                        $photoUri = 'data:'.$mime.';base64,'.base64_encode($bytes);
                    }
                }

                return [
                    'product' => $product,
                    'category' => filled($product->category) ? $product->category : 'Cardápio',
                    'price' => Money::format($product->price_cents),
                    'photo_uri' => $photoUri,
                ];
            });

        $groupedProducts = $products->groupBy('category');
        $generatedNow = now('America/Sao_Paulo');
        $withPhotoCount = $products->filter(fn (array $item): bool => $item['photo_uri'] !== null)->count();
        $withoutPhotoCount = $products->count() - $withPhotoCount;
        $dynamicHeight = max(380, min(1400, 220 + ($withPhotoCount * 260) + ($withoutPhotoCount * 110) + ($groupedProducts->count() * 38)));

        $pdf = Pdf::loadView('pdf.menu', [
            'setting' => $setting,
            'products' => $products,
            'groupedProducts' => $groupedProducts,
            'generatedAt' => $generatedNow->format('d/m/Y \à\s H:i'),
        ])->setPaper([0, 0, 390, $dynamicHeight], 'portrait');

        $path = 'cardapio.pdf';
        Storage::disk('public')->put($path, $pdf->output());

        $setting->update([
            'menu_pdf_path' => $path,
            'menu_pdf_generated_at' => $generatedNow,
            'menu_pdf_status' => 'ready',
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        BakerySetting::current()->update([
            'menu_pdf_status' => 'failed',
        ]);
    }
}
