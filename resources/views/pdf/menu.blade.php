@php
    $displayBakeryName = $setting->displayBakeryName();
    $formattedPhone = \App\Support\Phone::format($setting->whatsapp);
    $updatedLabel = $generatedAt ?? now('America/Sao_Paulo')->format('d/m/Y \à\s H:i');
    $groups = $groupedProducts ?? collect($products)->groupBy(fn ($item) => $item['category'] ?? 'Cardápio');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cardápio - {{ $displayBakeryName }}</title>
    <style>
        @page {
            margin: 0;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            background: #FAF7F8;
            color: #22161B;
            margin: 0;
            padding: 16px 16px 24px 16px;
            font-size: 13.5px;
            line-height: 1.45;
        }
        .header {
            background: #9F2D45;
            color: #FFFFFF;
            padding: 20px 18px;
            border-radius: 14px;
            margin-bottom: 18px;
            text-align: center;
        }
        .brand-mark-table {
            margin: 0 auto 10px auto;
            border-collapse: collapse;
        }
        .brand-mark-cell {
            width: 40px;
            height: 40px;
            background: #B54B61;
            border-radius: 10px;
            text-align: center;
            vertical-align: middle;
            font-size: 20px;
            font-weight: bold;
            color: #FFFFFF;
            padding: 0;
        }
        .header h1 {
            margin: 0;
            font-size: 23px;
            font-weight: bold;
            line-height: 1.15;
            letter-spacing: -0.3px;
        }
        .header-sub {
            margin: 6px 0 0 0;
            font-size: 12.5px;
            color: #FAEBF0;
            letter-spacing: 0.4px;
        }
        .category-title {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #9F2D45;
            margin: 16px 0 10px 0;
            border-bottom: 1.5px solid #E5D9DF;
            padding-bottom: 5px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #E5D9DF;
            border-radius: 14px;
            overflow: hidden;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .photo-full {
            width: 100%;
            height: 170px;
            object-fit: cover;
            display: block;
            border-bottom: 1px solid #E5D9DF;
        }
        .card-body {
            padding: 13px 14px;
        }
        .card-row {
            width: 100%;
            border-collapse: collapse;
        }
        .card-row td {
            vertical-align: top;
        }
        .product-name {
            font-size: 17px;
            font-weight: bold;
            color: #22161B;
            margin: 0;
            line-height: 1.2;
        }
        .product-desc {
            font-size: 12.5px;
            color: #5C4952;
            margin: 5px 0 0 0;
            line-height: 1.4;
        }
        .product-lead {
            font-size: 11.5px;
            color: #8F4E00;
            font-weight: bold;
            margin: 7px 0 0 0;
        }
        .price-cell {
            width: 118px;
            text-align: right;
            white-space: nowrap;
            padding-left: 10px;
        }
        .price-box {
            display: inline-block;
            background: #FAEBF0;
            border-radius: 10px;
            padding: 6px 10px;
            text-align: right;
        }
        .price {
            font-size: 18px;
            font-weight: bold;
            color: #9F2D45;
            margin: 0;
        }
        .unit {
            font-size: 11px;
            color: #5C4952;
            margin: 2px 0 0 0;
        }
        .footer {
            margin-top: 20px;
            padding: 14px 12px;
            border-radius: 12px;
            background: #FFFFFF;
            border: 1px solid #E5D9DF;
            font-size: 12px;
            color: #5C4952;
            text-align: center;
        }
        .footer-name {
            font-size: 14px;
            font-weight: bold;
            color: #22161B;
            margin: 0 0 4px 0;
        }
        .footer-phone {
            font-size: 13.5px;
            font-weight: bold;
            color: #9F2D45;
            margin: 4px 0;
        }
        .footer-date {
            font-size: 11px;
            color: #6B5761;
            margin: 6px 0 0 0;
        }
        .empty {
            background: #FFFFFF;
            border: 1px solid #E5D9DF;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            color: #5C4952;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="brand-mark-table">
            <tr>
                <td class="brand-mark-cell">{{ mb_strtoupper(mb_substr($displayBakeryName, 0, 1)) }}</td>
            </tr>
        </table>
        <h1>{{ $displayBakeryName }}</h1>
        <p class="header-sub">CARDÁPIO PARA ENCOMENDAS</p>
    </div>

    @if ($products->isEmpty())
        <div class="empty">Nenhum produto marcado como disponível no momento.</div>
    @else
        @foreach ($groups as $categoryName => $groupItems)
            <p class="category-title">{{ $categoryName }}</p>
            @foreach ($groupItems as $item)
                <div class="card">
                    @if ($item['photo_uri'])
                        <img src="{{ $item['photo_uri'] }}" alt="{{ $item['product']->name }}" class="photo-full">
                    @endif
                    <div class="card-body">
                        <table class="card-row">
                            <tr>
                                <td>
                                    <p class="product-name">{{ $item['product']->name }}</p>
                                    @if (filled($item['product']->description))
                                        <p class="product-desc">{{ $item['product']->description }}</p>
                                    @endif
                                    @if ($item['product']->min_lead_days > 0)
                                        <p class="product-lead">
                                            Pedir com {{ $item['product']->min_lead_days }} {{ $item['product']->min_lead_days === 1 ? 'dia' : 'dias' }} de antecedência
                                        </p>
                                    @endif
                                </td>
                                <td class="price-cell">
                                    <div class="price-box">
                                        <p class="price">{{ $item['price'] }}</p>
                                        <p class="unit">por {{ $item['product']->unit->label() }}</p>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            @endforeach
        @endforeach
    @endif

    <div class="footer">
        <p class="footer-name">{{ $displayBakeryName }}</p>
        @if ($formattedPhone !== '')
            <p class="footer-phone">WhatsApp: {{ $formattedPhone }}</p>
        @endif
        <p class="footer-date">Atualizado em {{ $updatedLabel }} (horário de Brasília)</p>
    </div>
</body>
</html>
