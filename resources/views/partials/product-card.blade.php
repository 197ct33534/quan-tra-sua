@php($size = $product->has_options ? $product->sizes->first() : null)
@php($tone ??= $product->category->tone)
@php($price = $product->price + ($size?->price ?? 0))
@include('themes.'.$settings->theme().'.card')
