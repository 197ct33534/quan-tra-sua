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
    article { width: 50mm; height: 30mm; padding: 1.5mm 2mm; font-size: 9pt; line-height: 1.2; overflow: hidden; overflow-wrap: anywhere; break-after: page }
    article:last-of-type { break-after: auto }
    header, footer { display: flex; justify-content: space-between; gap: 2mm; font-size: .85em }
    header { border-bottom: .3mm dashed #000; padding-bottom: .6mm; margin-bottom: .8mm; font-weight: 700 }
    h1 { margin: 0; font-size: 1.3em; line-height: 1.15 }
    p { margin: .5mm 0 }
    button { margin: 12px; padding: 10px 16px; font: 600 16px sans-serif }
    @media screen { article { margin: 12px; outline: 1px solid #000; border-radius: 1mm } }
    @media print { button { display: none } }
</style>
</head>
<body>
<button onclick="window.print()">In tem</button>
@php($number = 0)
@php($total = $order->items->sum('quantity'))
@foreach($order->items as $item)
    @for($i = 0; $i < $item->quantity; $i++)
        <article>
            <header><span>{{ $order->order_code }}</span><span>{{ ++$number }}/{{ $total }}</span></header>
            <h1>{{ $item->product_name }}</h1>
            <p>{{ \App\Models\OrderItem::variantLine($item) }}</p>
            @if($item->note)<p><b>{{ $item->note }}</b></p>@endif
            <footer><span>{{ $order->customer_name }}</span><span>{{ $order->payment_label }}</span></footer>
        </article>
    @endfor
@endforeach
<script>
    for (const label of document.querySelectorAll('article')) {
        let size = 9;
        while (label.scrollHeight > label.clientHeight && size > 4) label.style.fontSize = (size -= .25) + 'pt';
    }
</script>
</body>
</html>
