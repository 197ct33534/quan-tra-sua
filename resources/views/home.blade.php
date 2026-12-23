@extends('layouts.app')

@php
    $shop = $settings->all();
    $hero = $featured->first() ?? $byCategory->flatMap->availableProducts->first();
    $isBest = $hero && isset($hero->sold);
    $heroPrice = $hero ? $hero->price + ($hero->has_options ? ($hero->sizes->first()?->price ?? 0) : 0) : 0;
    $rest = $featured->skip(1)->take(4);
@endphp

@section('content')
    @include('themes.'.$settings->theme().'.home')
@endsection
