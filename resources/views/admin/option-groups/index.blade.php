@extends('layouts.admin')

@section('title', 'Lựa chọn món')
@section('heading', 'Lựa chọn món')

@php($isOwner = auth()->user()->isAdmin())

@section('actions')
    @if($isOwner)<a href="{{ route('admin.option-groups.create') }}" class="btn btn-ink"><x-icon name="plus" />Thêm nhóm</a>@endif
@endsection

@section('content')
<div class="max-w-4xl space-y-4">
    @forelse($groups as $group)
        <section class="panel p-5" aria-labelledby="nhom-{{ $group->id }}">
            <h2 id="nhom-{{ $group->id }}" class="text-xl">{{ $group->name }}</h2>
            <p class="mt-1 text-ink-soft">{{ $group->is_multiple ? 'Chọn nhiều'.($group->max_select ? ', tối đa '.$group->max_select : '') : 'Chọn một' }} · {{ $group->is_required ? 'bắt buộc' : 'không bắt buộc' }} · {{ $group->products_count }} món</p>
            <ul class="mt-2 gap-x-10 sm:columns-2">
                @foreach($group->options as $option)
                    <li class="flex break-inside-avoid items-center gap-3 border-b border-line py-1">
                        <span class="min-w-0 grow">{{ $option->name }}@if($option->is_default) <span class="rounded bg-matcha px-1.5 text-sm font-medium whitespace-nowrap">Chọn sẵn</span>@endif</span>
                        @if($option->price)<span class="money text-sm">+@vnd($option->price)</span>@endif
                        @include('admin.partials.switch', ['name' => "Còn bán {$option->name}, nhóm {$group->name}", 'url' => route('admin.options.availability', $option), 'field' => 'available', 'on' => 'Còn', 'off' => 'Hết', 'checked' => $option->is_available])
                    </li>
                @endforeach
            </ul>
            @if($isOwner)
                <div class="entry-actions mt-2 flex flex-wrap gap-x-5">
                    <a href="{{ route('admin.option-groups.edit', ['option_group' => $group, 'them' => 1]) }}" class="link" aria-label="Thêm lựa chọn vào nhóm {{ $group->name }}">Thêm lựa chọn</a>
                    <a href="{{ route('admin.option-groups.edit', $group) }}" class="link" aria-label="Sửa nhóm {{ $group->name }}">Sửa</a>
                    <a href="{{ route('admin.option-groups.create', ['tu' => $group->id]) }}" class="link" aria-label="Nhân bản nhóm {{ $group->name }}">Nhân bản</a>
                    <form action="{{ route('admin.option-groups.destroy', $group) }}" method="POST" data-confirm="Xóa nhóm {{ $group->name }}?">@csrf @method('DELETE')<button class="link" aria-label="Xóa nhóm {{ $group->name }}">Xóa</button></form>
                </div>
            @endif
        </section>
    @empty
        <p class="panel p-8 text-center">Chưa có nhóm lựa chọn nào.@if($isOwner) Bạn bấm một mẫu bên dưới để bắt đầu.@endif</p>
    @endforelse

    @include('admin.own-options._summary')
    @if($isOwner)
        <section class="flex flex-wrap items-center gap-2">
            <h2 class="mr-1 font-sans text-base font-semibold tracking-normal">Dùng mẫu có sẵn:</h2>
            @foreach($presets as $key => $name)
                <a href="{{ route('admin.option-groups.create', ['mau' => $key]) }}" class="btn btn-line">{{ $name }}</a>
            @endforeach
        </section>
        <p class="hint">Lựa chọn chỉ một món có, như size của riêng món đó, thì sửa trong trang của món.</p>
    @endif
</div>
@endsection
