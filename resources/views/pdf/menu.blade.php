@php
    $formattedPhone = \App\Support\Phone::format($setting->whatsapp);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cardápio — {{ $setting->bakery_name }}</title>
    <style>
        @page {
            margin: 0;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            background: #FAF7F8;
            color: #22161B;
            margin: 0;
            padding: 28px 32px;
            font-size: 13px;
            line-height: 1.45;
        }
        .header {
            background: #9F2D45;
            color: #FFFFFF;
            padding: 22px 24px;
            border-radius: 14px;
            margin-bottom: 20px;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: bold;
        }
        .header p {
            margin: 6px 0 0 0;
            font-size: 12px;
            color: #FAEBF0;
        }
        .section-title {
            font-size: 15px;
            font-weight: bold;
            color: #9F2D45;
            margin: 14px 0 12px 0;
            border-bottom: 1px solid #E5D9DF;
            padding-bottom: 5px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #E5D9DF;
            border-radius: 12px;
            padding: 13px 16px;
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
            border: 1px solid #E5D9DF;
        }
        .product-name {
            font-size: 15px;
            font-weight: bold;
            color: #22161B;
            margin: 0;
        }
        .product-desc {
            font-size: 11.5px;
            color: #5C4952;
            margin: 3px 0 0 0;
        }
        .product-lead {
            font-size: 10.5px;
            color: #8F4E00;
            margin: 4px 0 0 0;
        }
        .price-cell {
            width: 120px;
            text-align: right;
            white-space: nowrap;
        }
        .price {
            font-size: 16px;
            font-weight: bold;
            color: #9F2D45;
            margin: 0;
        }
        .unit {
            font-size: 10.5px;
            color: #5C4952;
            margin: 2px 0 0 0;
        }
        .footer {
            margin-top: 20px;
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
                &nbsp;&middot;&nbsp; WhatsApp: {{ $formattedPhone }}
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
                            @if ($item['product']->min_lead_days > 0)
                                <p class="product-lead">
                                    Encomendar com {{ $item['product']->min_lead_days }} {{ $item['product']->min_lead_days === 1 ? 'dia' : 'dias' }} de antecedência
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
            Contato: {{ $formattedPhone }}.
        @endif
        Atualizado em {{ now()->format('d/m/Y') }}.
    </div>
</body>
</html>
