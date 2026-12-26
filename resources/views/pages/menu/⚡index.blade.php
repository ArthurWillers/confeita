<?php

use App\Enums\ProductAvailability;
use App\Jobs\GenerateMenuPdf;
use App\Models\BakerySetting;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Cardápio em PDF')] class extends Component
{
    public function generate(): void
    {
        BakerySetting::current()->update(['menu_pdf_status' => 'generating']);
        GenerateMenuPdf::dispatch();
    }

    public function with(): array
    {
        $setting = BakerySetting::current();
        $products = Product::query()
            ->where('is_active', true)
            ->where('availability', ProductAvailability::Available->value)
            ->orderBy('name')
            ->get();

        $hasFile = $setting->menu_pdf_path !== null
            && Storage::disk('public')->exists($setting->menu_pdf_path);

        return [
            'setting' => $setting,
            'products' => $products,
            'hasFile' => $hasFile,
            'isGenerating' => $setting->menu_pdf_status === 'generating',
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-5" @if ($isGenerating) wire:poll.2s @endif>
    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div>
            <h1 class="text-xl font-bold text-bakery-ink">Cardápio para WhatsApp</h1>
            <p class="mt-1 text-sm text-bakery-muted">
                O PDF junta todos os produtos marcados como <strong>Disponível</strong>, com foto, descrição e preço.
            </p>
        </div>

        <flux:button
            type="button"
            wire:click="generate"
            :disabled="$isGenerating"
            variant="primary"
            class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold"
        >
            @if ($isGenerating)
                Gerando cardápio...
            @else
                Gerar cardápio em PDF
            @endif
        </flux:button>

        @if ($setting->menu_pdf_status === 'failed')
            <p role="alert" class="rounded-xl bg-bakery-danger-soft px-4 py-3 text-sm font-semibold text-bakery-danger">
                Não deu para gerar o PDF agora. Tente de novo em alguns segundos.
            </p>
        @endif

        @if ($hasFile)
            <div class="flex flex-col gap-2 rounded-xl bg-bakery-success-soft p-4">
                <p class="text-sm font-bold text-bakery-success">
                    Cardápio pronto
                    @if ($setting->menu_pdf_generated_at)
                        <span class="whitespace-nowrap">· {{ $setting->menu_pdf_generated_at->format('d/m \à\s H:i') }}</span>
                    @endif
                </p>
                <a
                    href="{{ route('menu.download') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-bakery-success px-4 text-base font-semibold text-white"
                >
                    <flux:icon.document-arrow-down variant="solid" class="size-5" />
                    Abrir e baixar PDF
                </a>
                <p class="text-xs text-bakery-success">
                    Depois de abrir no celular, toque em Compartilhar e envie no WhatsApp.
                </p>
            </div>
        @endif
    </section>

    <section class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-bakery-ink">O que entra no cardápio ({{ $products->count() }})</h2>
            <a href="{{ route('products.index') }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                Editar produtos
            </a>
        </div>

        @if ($products->isEmpty())
            <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-5 text-sm text-bakery-muted">
                Nenhum produto está marcado como disponível. Cadastre ou altere em Produtos e receitas.
            </div>
        @else
            <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
                @foreach ($products as $product)
                    <div wire:key="menu-prod-{{ $product->id }}" class="flex items-start justify-between gap-3 px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-base font-semibold leading-snug text-bakery-ink">{{ $product->name }}</p>
                            @if (filled($product->description))
                                <p class="mt-0.5 text-xs text-bakery-muted">{{ $product->description }}</p>
                            @endif
                        </div>
                        <span class="shrink-0 whitespace-nowrap text-sm font-bold tabular-nums text-bakery-accent">
                            {{ $money::format($product->price_cents) }} / {{ $product->unit->shortLabel() }}
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
