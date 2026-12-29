<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductAvailability;
use App\Enums\ProductUnit;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\RecipeIngredient;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CsvCatalogService
{
    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            'customers' => 'Clientes',
            'ingredients' => 'Insumos',
            'products' => 'Produtos',
            'recipes' => 'Receitas (ingredientes)',
        ];
    }

    public static function fileSlug(string $type): string
    {
        return match ($type) {
            'customers' => 'clientes',
            'ingredients' => 'insumos',
            'products' => 'produtos',
            'recipes' => 'receitas',
            default => $type,
        };
    }

    public function templateCsv(string $type): string
    {
        return match ($type) {
            'customers' => $this->buildCsv(
                ['nome', 'whatsapp', 'observacoes', 'aniversario'],
                [
                    ['Ana Paula Silva', '11999998888', 'Gosta de bolo de chocolate', '1992-05-14'],
                ],
            ),
            'ingredients' => $this->buildCsv(
                ['nome', 'unidade', 'quantidade_embalagem', 'preco_embalagem'],
                [
                    ['Farinha de trigo', 'g', '1000', '10,00'],
                    ['Leite condensado', 'g', '395', '7,90'],
                ],
            ),
            'products' => $this->buildCsv(
                ['nome', 'categoria', 'descricao', 'preco', 'unidade', 'disponibilidade', 'prazo_dias', 'embalagem', 'energia', 'rendimento'],
                [
                    ['Bolo de chocolate', 'Bolos', 'Massa fofinha com brigadeiro', '85,00', 'kg', 'disponivel', '2', '5,00', '3,00', '1'],
                ],
            ),
            'recipes' => $this->buildCsv(
                ['produto', 'insumo', 'quantidade_usada', 'custo_avulso'],
                [
                    ['Bolo de chocolate', 'Farinha de trigo', '250', ''],
                    ['Bolo de chocolate', 'Ovos (item avulso)', '3 un', '3,50'],
                ],
            ),
            default => '',
        };
    }

    public function exportCsv(string $type): string
    {
        return match ($type) {
            'customers' => $this->buildCsv(
                ['nome', 'whatsapp', 'observacoes', 'aniversario'],
                Customer::query()->orderBy('name')->get()->map(fn (Customer $c): array => [
                    $c->name,
                    $c->phone,
                    $c->notes ?? '',
                    $c->birthday?->format('Y-m-d') ?? '',
                ])->all(),
            ),
            'ingredients' => $this->buildCsv(
                ['nome', 'unidade', 'quantidade_embalagem', 'preco_embalagem'],
                Ingredient::query()->orderBy('name')->get()->map(fn (Ingredient $i): array => [
                    $i->name,
                    $i->unit,
                    fmod($i->package_quantity, 1.0) === 0.0
                        ? (string) (int) $i->package_quantity
                        : str_replace('.', ',', rtrim(rtrim(number_format($i->package_quantity, 3, '.', ''), '0'), '.')),
                    Money::toInput($i->package_price_cents),
                ])->all(),
            ),
            'products' => $this->buildCsv(
                ['nome', 'categoria', 'descricao', 'preco', 'unidade', 'disponibilidade', 'prazo_dias', 'embalagem', 'energia', 'rendimento'],
                Product::query()->orderBy('name')->get()->map(fn (Product $p): array => [
                    $p->name,
                    $p->category ?? '',
                    $p->description ?? '',
                    Money::toInput($p->price_cents),
                    $p->unit->value,
                    $p->availability === ProductAvailability::Available ? 'disponivel' : 'encomenda',
                    (string) $p->min_lead_days,
                    Money::toInput($p->packaging_cost_cents),
                    Money::toInput($p->energy_cost_cents),
                    (string) $p->yield_quantity,
                ])->all(),
            ),
            'recipes' => $this->buildCsv(
                ['produto', 'insumo', 'quantidade_usada', 'custo_avulso'],
                RecipeIngredient::query()
                    ->whereHas('product')
                    ->with(['product', 'ingredient'])
                    ->get()
                    ->map(fn (RecipeIngredient $r): array => [
                        $r->product->name,
                        $r->ingredient !== null ? $r->ingredient->name : $r->name,
                        $r->used_quantity !== null
                            ? (fmod((float) $r->used_quantity, 1.0) === 0.0
                                ? (string) (int) $r->used_quantity
                                : str_replace('.', ',', rtrim(rtrim(number_format((float) $r->used_quantity, 3, '.', ''), '0'), '.')))
                            : $r->quantity_label,
                        $r->ingredient_id === null ? Money::toInput($r->cost_cents) : '',
                    ])->values()->all(),
            ),
            default => '',
        };
    }

    /**
     * @return array{
     *     rows: array<int, array{line: int, status: string, summary: string, message: string, existing_id: ?int, in_file_duplicate?: bool, payload: array<string, mixed>}>,
     *     valid_count: int,
     *     duplicate_count: int,
     *     error_count: int
     * }
     */
    public function preview(string $type, string $content): array
    {
        $parsed = $this->parseCsv($content);
        $rows = [];
        $validCount = 0;
        $duplicateCount = 0;
        $errorCount = 0;

        $existingCustomers = $type === 'customers' ? Customer::query()->get() : collect();
        $existingIngredients = in_array($type, ['ingredients', 'recipes'], true) ? Ingredient::query()->get() : collect();
        $existingProducts = in_array($type, ['products', 'recipes'], true) ? Product::query()->with('ingredients')->get() : collect();
        /** @var array<string, int> $seenKeys */
        $seenKeys = [];

        foreach ($parsed as $entry) {
            $line = $entry['line'];
            $data = $entry['data'];

            $result = match ($type) {
                'customers' => $this->previewCustomerRow($line, $data, $existingCustomers),
                'ingredients' => $this->previewIngredientRow($line, $data, $existingIngredients),
                'products' => $this->previewProductRow($line, $data, $existingProducts),
                'recipes' => $this->previewRecipeRow($line, $data, $existingProducts, $existingIngredients),
                default => [
                    'line' => $line,
                    'status' => 'error',
                    'summary' => '',
                    'message' => 'Tipo de importação inválido.',
                    'existing_id' => null,
                    'in_file_duplicate' => false,
                    'dedupe_keys' => [],
                    'payload' => [],
                ],
            };

            if ($result['status'] !== 'error' && ! empty($result['dedupe_keys'])) {
                $firstSeenLine = null;
                foreach ($result['dedupe_keys'] as $dedupeKey) {
                    if (isset($seenKeys[$dedupeKey])) {
                        $firstSeenLine = $seenKeys[$dedupeKey];
                        break;
                    }
                }

                if ($firstSeenLine !== null) {
                    $result['status'] = 'duplicate';
                    $result['existing_id'] = null;
                    $result['in_file_duplicate'] = true;
                    $result['message'] = "Linha repetida no próprio arquivo CSV (já apareceu na linha {$firstSeenLine}). Será ignorada.";
                } else {
                    foreach ($result['dedupe_keys'] as $dedupeKey) {
                        $seenKeys[$dedupeKey] = $line;
                    }
                }
            }

            $rows[] = $result;
            match ($result['status']) {
                'ok' => $validCount++,
                'duplicate' => $duplicateCount++,
                default => $errorCount++,
            };
        }

        return [
            'rows' => $rows,
            'valid_count' => $validCount,
            'duplicate_count' => $duplicateCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * @param  array<int, array{line: int, status: string, summary: string, message: string, existing_id: ?int, in_file_duplicate?: bool, payload: array<string, mixed>}>  $previewRows
     * @return array{created: int, updated: int, skipped: int}
     */
    public function commit(string $type, array $previewRows, bool $updateDuplicates = false): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($previewRows as $row) {
            if ($row['status'] === 'error') {
                $skipped++;

                continue;
            }

            if (! empty($row['in_file_duplicate'])) {
                $skipped++;

                continue;
            }

            if ($row['status'] === 'duplicate' && ! $updateDuplicates) {
                $skipped++;

                continue;
            }

            $payload = $row['payload'];
            $existingId = $row['existing_id'];

            match ($type) {
                'customers' => $this->saveCustomer($payload, $existingId),
                'ingredients' => $this->saveIngredient($payload, $existingId),
                'products' => $this->saveProduct($payload, $existingId),
                'recipes' => $this->saveRecipe($payload, $existingId),
                default => null,
            };

            if ($row['status'] === 'duplicate' && $existingId !== null) {
                $updated++;
            } else {
                $created++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @param  Collection<int, Customer>  $existing
     * @return array{line: int, status: string, summary: string, message: string, existing_id: ?int, payload: array<string, mixed>}
     */
    private function previewCustomerRow(int $line, array $data, $existing): array
    {
        $name = trim($data['nome'] ?? '');
        $phone = trim($data['whatsapp'] ?? $data['telefone'] ?? '');
        $notes = trim($data['observacoes'] ?? '');
        $birthday = trim($data['aniversario'] ?? '');

        if ($name === '') {
            return ['line' => $line, 'status' => 'error', 'summary' => '(sem nome)', 'message' => 'Coluna "nome" está vazia.', 'existing_id' => null, 'payload' => []];
        }

        if ($birthday !== '' && strtotime($birthday) === false) {
            return ['line' => $line, 'status' => 'error', 'summary' => $name, 'message' => 'Data de aniversário inválida (use AAAA-MM-DD).', 'existing_id' => null, 'payload' => []];
        }

        $digits = Phone::digits($phone);
        $nameKey = $this->normalizeKey($name);
        $dedupeKeys = array_filter([
            $digits !== '' ? 'phone:'.$digits : null,
            'name:'.$nameKey,
        ]);

        $match = $existing->first(function (Customer $c) use ($digits, $nameKey): bool {
            if ($digits !== '' && Phone::digits($c->phone) === $digits) {
                return true;
            }

            return $this->normalizeKey($c->name) === $nameKey;
        });

        $payload = [
            'name' => $name,
            'phone' => $phone,
            'notes' => $notes !== '' ? $notes : null,
            'birthday' => $birthday !== '' ? date('Y-m-d', (int) strtotime($birthday)) : null,
        ];

        if ($match !== null) {
            return [
                'line' => $line,
                'status' => 'duplicate',
                'summary' => $name.($phone !== '' ? ' · '.Phone::format($phone) : ''),
                'message' => "Já existe cliente parecido ({$match->name}). Não será apagado.",
                'existing_id' => $match->id,
                'in_file_duplicate' => false,
                'dedupe_keys' => array_values($dedupeKeys),
                'payload' => $payload,
            ];
        }

        return [
            'line' => $line,
            'status' => 'ok',
            'summary' => $name.($phone !== '' ? ' · '.Phone::format($phone) : ''),
            'message' => 'Pronto para cadastrar.',
            'existing_id' => null,
            'in_file_duplicate' => false,
            'dedupe_keys' => array_values($dedupeKeys),
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @param  Collection<int, Ingredient>  $existing
     * @return array{line: int, status: string, summary: string, message: string, existing_id: ?int, payload: array<string, mixed>}
     */
    private function previewIngredientRow(int $line, array $data, $existing): array
    {
        $name = trim($data['nome'] ?? '');
        $unit = mb_strtolower(trim($data['unidade'] ?? 'g'));
        $qty = (float) str_replace(',', '.', trim($data['quantidade_embalagem'] ?? ''));
        $priceCents = Money::parseToCents($data['preco_embalagem'] ?? '0');

        if ($name === '') {
            return ['line' => $line, 'status' => 'error', 'summary' => '(sem nome)', 'message' => 'Coluna "nome" está vazia.', 'existing_id' => null, 'payload' => []];
        }

        if (! in_array($unit, ['g', 'ml', 'un'], true)) {
            return ['line' => $line, 'status' => 'error', 'summary' => $name, 'message' => 'Unidade inválida (use g, ml ou un).', 'existing_id' => null, 'payload' => []];
        }

        if ($qty <= 0 || $priceCents <= 0) {
            return ['line' => $line, 'status' => 'error', 'summary' => $name, 'message' => 'Informe quantidade e preço da embalagem maiores que zero.', 'existing_id' => null, 'payload' => []];
        }

        $nameKey = $this->normalizeKey($name);
        $match = $existing->first(fn (Ingredient $i): bool => $this->normalizeKey($i->name) === $nameKey);
        $payload = [
            'name' => $name,
            'unit' => $unit,
            'package_quantity' => $qty,
            'package_price_cents' => $priceCents,
        ];

        $summary = "{$name} · ".Money::format($priceCents)." / {$qty} {$unit}";

        if ($match !== null) {
            return [
                'line' => $line,
                'status' => 'duplicate',
                'summary' => $summary,
                'message' => "Insumo \"{$match->name}\" já cadastrado.",
                'existing_id' => $match->id,
                'in_file_duplicate' => false,
                'dedupe_keys' => ['name:'.$nameKey],
                'payload' => $payload,
            ];
        }

        return [
            'line' => $line,
            'status' => 'ok',
            'summary' => $summary,
            'message' => 'Pronto para cadastrar.',
            'existing_id' => null,
            'in_file_duplicate' => false,
            'dedupe_keys' => ['name:'.$nameKey],
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @param  Collection<int, Product>  $existing
     * @return array{line: int, status: string, summary: string, message: string, existing_id: ?int, payload: array<string, mixed>}
     */
    private function previewProductRow(int $line, array $data, $existing): array
    {
        $name = trim($data['nome'] ?? '');
        $priceCents = Money::parseToCents($data['preco'] ?? '0');
        $unit = mb_strtolower(trim($data['unidade'] ?? 'un'));

        if ($name === '') {
            return ['line' => $line, 'status' => 'error', 'summary' => '(sem nome)', 'message' => 'Coluna "nome" está vazia.', 'existing_id' => null, 'payload' => []];
        }

        if ($priceCents <= 0) {
            return ['line' => $line, 'status' => 'error', 'summary' => $name, 'message' => 'Preço de venda precisa ser maior que zero.', 'existing_id' => null, 'payload' => []];
        }

        if (! in_array($unit, array_column(ProductUnit::cases(), 'value'), true)) {
            $unit = 'un';
        }

        $availRaw = mb_strtolower(trim($data['disponibilidade'] ?? 'disponivel'));
        $availability = in_array($availRaw, ['encomenda', 'order_only', 'so encomenda'], true)
            ? ProductAvailability::OrderOnly->value
            : ProductAvailability::Available->value;

        $payload = [
            'name' => $name,
            'category' => trim($data['categoria'] ?? '') ?: null,
            'description' => trim($data['descricao'] ?? '') ?: null,
            'price_cents' => $priceCents,
            'unit' => $unit,
            'availability' => $availability,
            'min_lead_days' => max(0, (int) ($data['prazo_dias'] ?? 1)),
            'packaging_cost_cents' => max(0, Money::parseToCents($data['embalagem'] ?? '0')),
            'energy_cost_cents' => max(0, Money::parseToCents($data['energia'] ?? '0')),
            'yield_quantity' => max(1, (int) ($data['rendimento'] ?? 1)),
            'is_active' => true,
        ];

        $nameKey = $this->normalizeKey($name);
        $match = $existing->first(fn (Product $p): bool => $this->normalizeKey($p->name) === $nameKey);
        $summary = "{$name} · ".Money::format($priceCents)." / {$unit}";

        if ($match !== null) {
            return [
                'line' => $line,
                'status' => 'duplicate',
                'summary' => $summary,
                'message' => "Produto \"{$match->name}\" já cadastrado.",
                'existing_id' => $match->id,
                'in_file_duplicate' => false,
                'dedupe_keys' => ['name:'.$nameKey],
                'payload' => $payload,
            ];
        }

        return [
            'line' => $line,
            'status' => 'ok',
            'summary' => $summary,
            'message' => 'Pronto para cadastrar.',
            'existing_id' => null,
            'in_file_duplicate' => false,
            'dedupe_keys' => ['name:'.$nameKey],
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, Ingredient>  $ingredients
     * @return array{line: int, status: string, summary: string, message: string, existing_id: ?int, payload: array<string, mixed>}
     */
    private function previewRecipeRow(int $line, array $data, $products, $ingredients): array
    {
        $productName = trim($data['produto'] ?? '');
        $ingName = trim($data['insumo'] ?? $data['ingrediente'] ?? '');
        $qtyRaw = trim($data['quantidade_usada'] ?? '');
        $customCostCents = Money::parseToCents($data['custo_avulso'] ?? '0');

        if ($productName === '' || $ingName === '') {
            return ['line' => $line, 'status' => 'error', 'summary' => "{$productName} / {$ingName}", 'message' => 'Informe "produto" e "insumo".', 'existing_id' => null, 'payload' => []];
        }

        $productKey = $this->normalizeKey($productName);
        /** @var Product|null $product */
        $product = $products->first(fn (Product $p): bool => $this->normalizeKey($p->name) === $productKey);
        if ($product === null) {
            return ['line' => $line, 'status' => 'error', 'summary' => "{$productName} · {$ingName}", 'message' => "Produto \"{$productName}\" não encontrado. Importe os produtos primeiro.", 'existing_id' => null, 'in_file_duplicate' => false, 'dedupe_keys' => [], 'payload' => []];
        }

        $ingKey = $this->normalizeKey($ingName);
        /** @var Ingredient|null $catalog */
        $catalog = $ingredients->first(fn (Ingredient $i): bool => $this->normalizeKey($i->name) === $ingKey);

        if ($catalog !== null) {
            $qty = (float) str_replace(',', '.', $qtyRaw);
            if ($qty <= 0) {
                return ['line' => $line, 'status' => 'error', 'summary' => "{$product->name} · {$catalog->name}", 'message' => "Informe a quantidade numérica em {$catalog->unit}.", 'existing_id' => null, 'in_file_duplicate' => false, 'dedupe_keys' => [], 'payload' => []];
            }

            $payload = [
                'product_id' => $product->id,
                'ingredient_id' => $catalog->id,
                'name' => $catalog->name,
                'quantity_label' => Ingredient::formatQuantityWithUnit($qty, $catalog->unit),
                'used_quantity' => $qty,
                'used_unit' => $catalog->unit,
                'cost_cents' => $catalog->costForQuantity($qty),
            ];
        } else {
            $payload = [
                'product_id' => $product->id,
                'ingredient_id' => null,
                'name' => $ingName,
                'quantity_label' => $qtyRaw !== '' ? $qtyRaw : '1 un',
                'used_quantity' => null,
                'used_unit' => null,
                'cost_cents' => max(0, $customCostCents),
            ];
        }

        $existingLine = $product->ingredients->first(function (RecipeIngredient $ri) use ($catalog, $ingKey): bool {
            if ($catalog !== null && $ri->ingredient_id === $catalog->id) {
                return true;
            }

            return $this->normalizeKey($ri->name) === $ingKey;
        });

        $dedupeKey = 'recipe:'.$product->id.':'.($catalog !== null ? 'id-'.$catalog->id : 'name-'.$ingKey);
        $summary = "{$product->name} ← {$payload['name']} ({$payload['quantity_label']} · ".Money::format($payload['cost_cents']).')';

        if ($existingLine !== null) {
            return [
                'line' => $line,
                'status' => 'duplicate',
                'summary' => $summary,
                'message' => 'Este ingrediente já está na receita deste produto.',
                'existing_id' => $existingLine->id,
                'in_file_duplicate' => false,
                'dedupe_keys' => [$dedupeKey],
                'payload' => $payload,
            ];
        }

        return [
            'line' => $line,
            'status' => 'ok',
            'summary' => $summary,
            'message' => $catalog !== null ? 'Vinculado ao insumo cadastrado.' : 'Item avulso na receita.',
            'existing_id' => null,
            'in_file_duplicate' => false,
            'dedupe_keys' => [$dedupeKey],
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveCustomer(array $payload, ?int $existingId): void
    {
        if ($existingId !== null) {
            Customer::query()->whereKey($existingId)->update($payload);

            return;
        }

        Customer::query()->create($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveIngredient(array $payload, ?int $existingId): void
    {
        if ($existingId !== null) {
            $ingredient = Ingredient::query()->find($existingId);
            if ($ingredient !== null) {
                $ingredient->update($payload);
                $ingredient->syncRecipeCosts();
            }

            return;
        }

        Ingredient::query()->create($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveProduct(array $payload, ?int $existingId): void
    {
        if ($existingId !== null) {
            Product::query()->whereKey($existingId)->update($payload);

            return;
        }

        Product::query()->create($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveRecipe(array $payload, ?int $existingId): void
    {
        if ($existingId !== null) {
            RecipeIngredient::query()->whereKey($existingId)->update($payload);

            return;
        }

        RecipeIngredient::query()->create($payload);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    private function buildCsv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers, ';');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ';');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv !== false ? $csv : '';
    }

    /**
     * @return array<int, array{line: int, data: array<string, string>}>
     */
    private function parseCsv(string $content): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', trim($clean)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $headerLine = $lines[0];
        $delimiter = substr_count($headerLine, ';') >= substr_count($headerLine, ',') ? ';' : ',';
        $headers = array_map(
            fn (?string $h): string => mb_strtolower(trim((string) $h)),
            str_getcsv($headerLine, $delimiter),
        );

        $result = [];
        for ($i = 1; $i < count($lines); $i++) {
            $rawLine = trim($lines[$i]);
            if ($rawLine === '') {
                continue;
            }

            $values = str_getcsv($rawLine, $delimiter);
            $assoc = [];
            foreach ($headers as $colIdx => $colName) {
                if ($colName === '') {
                    continue;
                }
                $assoc[$colName] = trim((string) ($values[$colIdx] ?? ''));
            }

            $result[] = [
                'line' => $i + 1,
                'data' => $assoc,
            ];
        }

        return $result;
    }

    private function normalizeKey(string $value): string
    {
        $ascii = Str::ascii(trim($value));

        return mb_strtolower(preg_replace('/\s+/', ' ', $ascii) ?? '');
    }
}
