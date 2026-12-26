<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cardápio — {{ $setting->bakery_name }}</title>
    <style>
        @page {
            margin: 24px 28px;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            background: #FBF8F4;
            color: #241A15;
            margin: 0;
            padding: 16px;
            font-size: 13px;
            line-height: 1.45;
        }
        .header {
            background: #A63A50;
            color: #FFFFFF;
            padding: 20px 22px;
            border-radius: 14px;
            margin-bottom: 18px;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: bold;
            letter-spacing: -0.5px;
        }
        .header p {
            margin: 6px 0 0 0;
            font-size: 12px;
            color: #F9EAEF;
        }
        .section-title {
            font-size: 15px;
            font-weight: bold;
            color: #A63A50;
            margin: 14px 0 10px 0;
            border-bottom: 1px solid #E5D9CC;
            padding-bottom: 4px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #E5D9CC;
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .card-table {
            width: 100%;
            border-collapse: collapse;
        }
        .card-table td {
            vertical-align: middle;
        }
        .photo-cell {
            width: 76px;
            padding-right: 12px;
        }
        .photo {
            width: 68px;
            height: 68px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #E5D9CC;
        }
        .product-name {
            font-size: 15px;
            font-weight: bold;
            color: #241A15;
            margin: 0;
        }
        .product-desc {
            font-size: 11.5px;
            color: #665247;
            margin: 3px 0 0 0;
        }
        .price-cell {
            width: 115px;
            text-align: right;
            white-space: nowrap;
        }
        .price {
            font-size: 15px;
            font-weight: bold;
            color: #A63A50;
            margin: 0;
        }
        .unit {
            font-size: 10.5px;
            color: #665247;
            margin: 2px 0 0 0;
        }
        .footer {
            margin-top: 18px;
            padding-top: 10px;
            border-top: 1px solid #E5D9CC;
            font-size: 11px;
            color: #665247;
            text-align: center;
        }
        .empty {
            background: #FFFFFF;
            border: 1px solid #E5D9CC;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            color: #665247;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $setting->bakery_name }}</h1>
        <p>
            Cardápio
            @if (filled($setting->whatsapp))
                &nbsp;&middot;&nbsp; WhatsApp: {{ $setting->whatsapp }}
            @endif
            @if (filled($setting->pix_key))
                &nbsp;&middot;&nbsp; Pix: {{ $setting->pix_key }}
            @endif
        </p>
    </div>

    <p class="section-title">Disponíveis para pedido</p>

    @if ($products->isEmpty())
        <div class="empty">Nenhum produto marcado como disponível no momento.</div>
    @else
        @foreach ($products as $item)
            <div class="card">
                <table class="card-table">
                    <tr>
                        @if ($item['photo_uri'])
                            <td class="photo-cell">
                                <img src="{{ $item['photo_uri'] }}" alt="{{ $item['product']->name }}" class="photo">
                            </td>
                        @endif
                        <td>
                            <p class="product-name">{{ $item['product']->name }}</p>
                            @if (filled($item['product']->description))
                                <p class="product-desc">{{ $item['product']->description }}</p>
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
        @if (filled($setting->whatsapp))
            Contato: {{ $setting->whatsapp }}.
        @endif
        Atualizado em {{ now()->format('d/m/Y') }}.
    </div>
</body>
</html>
