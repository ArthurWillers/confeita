<?php

use App\Enums\ProductAvailability;
use App\Jobs\GenerateMenuPdf;
use App\Models\BakerySetting;
use App\Models\Product;
use App\Support\Money;
use App\Support\Phone;
use App\Support\PixKeyValidator;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Cardápio em PDF')] class extends Component
{
    public function generate(): void
    {
        $setting = BakerySetting::current();
        $issues = $setting->menuIssues();
        if ($issues !== []) {
            $this->addError('menu', implode(' ', $issues));

            return;
        }

        $setting->update(['menu_pdf_status' => 'generating']);
        GenerateMenuPdf::dispatch();
    }

    public function with(): array
    {
        $setting = BakerySetting::current();
        $products = Product::query()
            ->where('is_active', true)
            ->where('availability', ProductAvailability::Available->value)
            ->orderByRaw("CASE WHEN category IS NULL OR category = '' THEN 1 ELSE 0 END")
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $groupedProducts = $products->groupBy(fn (Product $product): string => filled($product->category) ? (string) $product->category : 'Cardápio');

        $hasFile = $setting->menu_pdf_path !== null
            && Storage::disk('public')->exists($setting->menu_pdf_path);

        $displayBakeryName = $setting->displayBakeryName();
        $menuIssues = $setting->menuIssues();
        $isOutdated = $hasFile && $setting->isMenuPdfOutdated();

        $generatedAtBr = $setting->menu_pdf_generated_at?->copy()->timezone('America/Sao_Paulo');
        $previewTimestamp = (! $hasFile || $isOutdated)
            ? 'Prévia ao vivo · '.now('America/Sao_Paulo')->format('d/m/Y \à\s H:i').' (Brasília)'
            : 'Atualizado em '.($generatedAtBr?->format('d/m/Y \à\s H:i') ?? now('America/Sao_Paulo')->format('d/m/Y \à\s H:i')).' (Brasília)';

        return [
            'setting' => $setting,
            'displayBakeryName' => $displayBakeryName,
            'menuIssues' => $menuIssues,
            'isOutdated' => $isOutdated,
            'previewTimestamp' => $previewTimestamp,
            'formattedPhone' => Phone::format($setting->whatsapp),
            'products' => $products,
            'groupedProducts' => $groupedProducts,
            'hasFile' => $hasFile,
            'generatedAtBr' => $generatedAtBr,
            'isGenerating' => $setting->menu_pdf_status === 'generating',
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-5" @if ($isGenerating) wire:poll.2s @endif>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
        <div class="flex flex-col gap-5 lg:col-span-5">
            <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <div>
                    <h1 class="text-xl font-bold text-bakery-ink">Cardápio para WhatsApp</h1>
                    <p class="mt-1 text-sm text-bakery-muted">
                        Formato vertical feito para ler no celular. Entra tudo que está marcado como <strong>Disponível</strong>, organizado por categoria.
                    </p>
                </div>

                @if ($menuIssues !== [])
                    <div role="alert" class="rounded-xl border border-bakery-danger/40 bg-bakery-danger-soft px-4 py-3 text-sm text-bakery-danger">
                        <p class="font-bold">Corrija antes de gerar o cardápio:</p>
                        <ul class="mt-1 list-disc pl-5 text-xs">
                            @foreach ($menuIssues as $issue)
                                <li>{{ $issue }}</li>
                            @endforeach
                        </ul>
                        <a href="{{ route('bakery.settings') }}" wire:navigate class="mt-2 inline-block text-xs font-bold underline">Abrir configurações</a>
                    </div>
                @endif

                @error('menu')
                    <p role="alert" class="rounded-xl bg-bakery-danger-soft px-4 py-3 text-xs font-semibold text-bakery-danger">{{ $message }}</p>
                @enderror

                <flux:button
                    type="button"
                    wire:click="generate"
                    :disabled="$isGenerating || $menuIssues !== []"
                    variant="primary"
                    class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold disabled:opacity-50"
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
                    @if ($isOutdated)
                        <div role="alert" class="rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft px-4 py-3 text-sm text-bakery-warning">
                            <p class="font-bold">O PDF salvo está desatualizado</p>
                            <p class="mt-0.5 text-xs">Você alterou produtos depois de gerar o arquivo anterior. Gere um novo PDF antes de enviar.</p>
                        </div>
                    @endif

                    <div
                        x-data="{
                            sharing: false,
                            async shareMenu() {
                                const url = @js(route('menu.download'));
                                const title = @js('Cardápio · '.$displayBakeryName);
                                if (typeof navigator === 'undefined' || !navigator.share) {
                                    window.open(url, '_blank', 'noopener,noreferrer');
                                    return;
                                }
                                this.sharing = true;
                                try {
                                    const res = await fetch(url, { credentials: 'same-origin' });
                                    const blob = await res.blob();
                                    const file = new File([blob], 'cardapio-confeita.pdf', { type: 'application/pdf' });
                                    if (navigator.canShare && navigator.canShare({ files: [file] })) {
                                        await navigator.share({
                                            title,
                                            text: 'Confira nosso cardápio atualizado!',
                                            files: [file],
                                        });
                                        return;
                                    }
                                    window.open(url, '_blank', 'noopener,noreferrer');
                                } catch (e) {
                                    if (e?.name !== 'AbortError') {
                                        window.open(url, '_blank', 'noopener,noreferrer');
                                    }
                                } finally {
                                    this.sharing = false;
                                }
                            },
                        }"
                        class="flex flex-col gap-2 rounded-xl {{ $isOutdated ? 'bg-bakery-bg border border-bakery-border' : 'bg-bakery-success-soft' }} p-4"
                    >
                        <p class="text-sm font-bold {{ $isOutdated ? 'text-bakery-ink' : 'text-bakery-success' }}">
                            {{ $isOutdated ? 'Último PDF salvo (desatualizado)' : 'Cardápio pronto' }}
                            @if ($generatedAtBr)
                                <span class="whitespace-nowrap">· {{ $generatedAtBr->format('d/m \à\s H:i') }} (Brasília)</span>
                            @endif
                        </p>

                        <button
                            type="button"
                            x-on:click="shareMenu()"
                            x-bind:disabled="sharing"
                            class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl {{ $isOutdated ? 'bg-bakery-ink' : 'bg-bakery-success' }} px-4 text-base font-semibold text-white transition hover:opacity-90 active:scale-[0.98] disabled:opacity-60"
                        >
                            <flux:icon.share variant="solid" class="size-5 shrink-0" />
                            <span x-show="!sharing">Compartilhar cardápio</span>
                            <span x-show="sharing" x-cloak>Preparando arquivo...</span>
                        </button>

                        <a
                            href="{{ route('menu.download') }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            download="cardapio-confeita.pdf"
                            class="flex min-h-[44px] w-full items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-surface px-4 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
                        >
                            <flux:icon.document-arrow-down variant="solid" class="size-4 text-bakery-accent" />
                            {{ $isOutdated ? 'Baixar PDF antigo mesmo assim' : 'Abrir ou baixar PDF' }}
                        </a>
                        <p class="text-xs {{ $isOutdated ? 'text-bakery-muted' : 'text-bakery-success' }}">
                            No celular, toque em Compartilhar para mandar direto no WhatsApp. No computador, use Abrir ou baixar PDF.
                        </p>
                    </div>
                @endif

                <a href="{{ route('products.index') }}" wire:navigate class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted">
                    Editar produtos e categorias ({{ $products->count() }})
                </a>
            </section>
        </div>

        <section class="flex flex-col gap-3 lg:col-span-7">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-bakery-ink">Prévia visual do cardápio</h2>
                <span class="text-xs font-medium text-bakery-muted">Formato celular (WhatsApp)</span>
            </div>

            <div class="mx-auto w-full max-w-[390px] rounded-2xl border border-bakery-border bg-bakery-bg p-4 shadow-sm">
                <div class="rounded-xl bg-bakery-accent px-4 py-5 text-center text-white">
                    <div class="mx-auto mb-2 flex size-10 items-center justify-center rounded-xl bg-white/20 text-lg font-bold">
                        {{ mb_strtoupper(mb_substr($displayBakeryName, 0, 1)) }}
                    </div>
                    <p class="text-xl font-bold leading-tight">{{ $displayBakeryName }}</p>
                    <p class="mt-1 text-[11px] font-semibold tracking-wider text-white/85 uppercase">Cardápio para encomendas</p>
                </div>

                @if ($products->isEmpty())
                    <div class="mt-4 rounded-xl border border-bakery-border bg-bakery-surface p-5 text-center text-sm text-bakery-muted">
                        Nenhum produto marcado como disponível. Marque produtos como Disponível para montar o cardápio.
                    </div>
                @else
                    <div class="mt-4 flex flex-col gap-4">
                        @foreach ($groupedProducts as $categoryName => $groupItems)
                            <div wire:key="preview-cat-{{ md5($categoryName) }}" class="flex flex-col gap-2.5">
                                <p class="border-b border-bakery-border pb-1 text-xs font-bold tracking-wider text-bakery-accent uppercase">
                                    {{ $categoryName }}
                                </p>
                                @foreach ($groupItems as $product)
                                    <div wire:key="preview-prod-{{ $product->id }}" class="overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                                        @if ($product->photoUrl())
                                            <img
                                                src="{{ $product->photoUrl() }}"
                                                alt="{{ $product->name }}"
                                                class="h-44 w-full border-b border-bakery-border object-cover"
                                            />
                                        @endif
                                        <div class="flex items-start justify-between gap-3 p-3.5">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-base font-bold leading-snug text-bakery-ink">{{ $product->name }}</p>
                                                @if (filled($product->description))
                                                    <p class="mt-1 text-xs leading-relaxed text-bakery-muted">{{ $product->description }}</p>
                                                @endif
                                                @if ($product->min_lead_days > 0)
                                                    <p class="mt-1.5 text-[11px] font-semibold text-bakery-warning">
                                                        Pedir com {{ $product->min_lead_days }} {{ $product->min_lead_days === 1 ? 'dia' : 'dias' }} de antecedência
                                                    </p>
                                                @endif
                                            </div>
                                            <div class="shrink-0 rounded-lg bg-bakery-accent-soft px-2.5 py-1.5 text-right">
                                                <p class="whitespace-nowrap text-base font-bold tabular-nums text-bakery-accent">
                                                    {{ $money::format($product->price_cents) }}
                                                </p>
                                                <p class="text-[10px] text-bakery-muted">por {{ $product->unit->label() }}</p>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 rounded-xl border border-bakery-border bg-bakery-surface px-3 py-3 text-center">
                    <p class="text-sm font-bold text-bakery-ink">{{ $displayBakeryName }}</p>
                    @if ($formattedPhone !== '')
                        <p class="mt-0.5 text-xs font-bold text-bakery-accent">WhatsApp: {{ $formattedPhone }}</p>
                    @endif
                    <p class="mt-1 text-[11px] text-bakery-muted">
                        {{ $previewTimestamp }}
                    </p>
                </div>
            </div>
        </section>
    </div>
</div>
