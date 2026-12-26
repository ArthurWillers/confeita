@php
    $formattedPhone = \App\Support\Phone::format($setting->whatsapp);
    $updatedLabel = $generatedAt ?? now('America/Sao_Paulo')->format('d/m/Y \à\s H:i');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cardápio - {{ $setting->bakery_name }}</title>
    <style>
        @page {
            margin: 0;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            background: #FAF7F8;
            color: #22161B;
            margin: 0;
            padding: 18px 18px 24px 18px;
            font-size: 13px;
            line-height: 1.45;
        }
        .header {
            background: #9F2D45;
            color: #FFFFFF;
            padding: 20px 18px;
            border-radius: 14px;
            margin-bottom: 16px;
        }
        .header h1 {
            margin: 0;
            font-size: 22px;
            font-weight: bold;
            line-height: 1.15;
        }
        .header p {
            margin: 6px 0 0 0;
            font-size: 12.5px;
            color: #FAEBF0;
        }
        .section-title {
            font-size: 14px;
            font-weight: bold;
            color: #9F2D45;
            margin: 10px 0 12px 0;
            border-bottom: 1px solid #E5D9DF;
            padding-bottom: 6px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #E5D9DF;
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .photo-full {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #E5D9DF;
            margin-bottom: 10px;
            display: block;
        }
        .card-row {
            width: 100%;
            border-collapse: collapse;
        }
        .card-row td {
            vertical-align: top;
        }
        .product-name {
            font-size: 16px;
            font-weight: bold;
            color: #22161B;
            margin: 0;
            line-height: 1.2;
        }
        .product-desc {
            font-size: 12.5px;
            color: #5C4952;
            margin: 4px 0 0 0;
        }
        .product-lead {
            font-size: 11.5px;
            color: #8F4E00;
            font-weight: bold;
            margin: 6px 0 0 0;
        }
        .price-cell {
            width: 112px;
            text-align: right;
            white-space: nowrap;
            padding-left: 8px;
        }
        .price {
            font-size: 17px;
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
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px solid #E5D9DF;
            font-size: 11.5px;
            color: #5C4952;
            text-align: center;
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
        <h1>{{ $setting->bakery_name }}</h1>
        <p>
            Cardápio
            @if ($formattedPhone !== '')
                <br>WhatsApp: {{ $formattedPhone }}
            @endif
            @if (filled($setting->pix_key))
                <br>Pix: {{ $setting->pix_key }}
            @endif
        </p>
    </div>

    <p class="section-title">Disponíveis para pedido</p>

    @if ($products->isEmpty())
        <div class="empty">Nenhum produto marcado como disponível no momento.</div>
    @else
        @foreach ($products as $item)
            <div class="card">
                @if ($item['photo_uri'])
                    <img src="{{ $item['photo_uri'] }}" alt="{{ $item['product']->name }}" class="photo-full">
                @endif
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
                            <p class="price">{{ $item['price'] }}</p>
                            <p class="unit">por {{ $item['product']->unit->label() }}</p>
                        </td>
                    </tr>
                </table>
            </div>
        @endforeach
    @endif

    <div class="footer">
        Peça pelo WhatsApp com antecedência.
        @if ($formattedPhone !== '')
            <br>Contato: {{ $formattedPhone }}
        @endif
        <br>Atualizado em {{ $updatedLabel }} (horário de Brasília)
    </div>
</body>
</html>
