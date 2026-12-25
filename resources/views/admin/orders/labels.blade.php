<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tem {{ $order->order_code }}</title>
<style>
    @page { size: 50mm 30mm; margin: 0 }
    * { box-sizing: border-box }
    body { margin: 0; color: #000; background: #fff; font-family: 'Be Vietnam Pro', Arial, sans-serif }
    article { width: 50mm; padding: 1.5mm 2mm; font-size: 9pt; line-height: 1.2; overflow-wrap: anywhere; break-after: page }
    article:last-of-type { break-after: auto }
    header, footer { display: flex; justify-content: space-between; gap: 2mm; font-size: max(.85em, 6pt) }
    header { border-bottom: .3mm dashed #000; padding-bottom: .6mm; margin-bottom: .8mm; font-weight: 700 }
    h1 { margin: 0; font-size: 1.3em; line-height: 1.15 }
    p { margin: .5mm 0 }
    button, #label-warning { margin: 12px; font: 600 16px sans-serif }
    button { padding: 10px 16px }
    /* Khung tem cố định chỉ bật khi script đã chia chữ, nếu không sẽ mất chữ. */
    .ready article { height: 30mm; overflow: hidden }
    .ready article header { flex-wrap: wrap; row-gap: 0 }
    .ready article header span { white-space: nowrap }
    .ready article .title { white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
    /* Tên khách tối đa hai dòng, dài hơn thì "…". Dãn dòng rộng để dấu của dòng thứ ba không lộ ra. */
    .ready article footer { line-height: 1.5 }
    .ready article footer span:first-child { min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden }
    .ready article footer span:last-child { white-space: nowrap }
    /* Chừa chỗ cho dấu chồng (Ổ, Ễ) và dấu nặng khỏi bị cắt, không đổi bố cục. Ô tên khách không
       đệm dưới, nếu không dòng thứ ba sẽ lộ ra. */
    .ready article .title { padding-block: .3em; margin-block: -.3em }
    .ready article footer span:first-child { padding-top: .3em; margin-top: -.3em }
    @media screen {
        article { margin: 12px; outline: 1px solid #000; border-radius: 1mm }
        article.multi { outline-width: 3px }
    }
    @media print { button, #label-warning { display: none } }
</style>
@vite('resources/js/labels.js')
</head>
<body>
<p id="label-warning" role="status" hidden></p>
<button type="button" id="print-labels" onclick="window.print()">In tem</button>
@php($number = 0)
@php($total = $order->items->sum('quantity'))
@foreach($order->items as $item)
    @for($i = 0; $i < $item->quantity; $i++)
        <article data-cup>
            <header><span>{{ $order->order_code }}</span><span data-position>{{ ++$number }}/{{ $total }}</span></header>
            <h1 data-part="name">{{ $item->product_name }}</h1>
            @if(filled($line = \App\Models\OrderItem::variantLine($item)))<p data-part="options">{{ $line }}</p>@endif
            @if($item->note)<p data-part="note"><b>{{ $item->note }}</b></p>@endif
            <footer><span>{{ $order->customer_name }}</span><span>{{ $order->payment_label }}</span></footer>
        </article>
    @endfor
@endforeach
</body>
</html>
