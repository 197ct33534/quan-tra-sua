{{--
    Danh mục và món. Script trong admin.js gửi form đang sửa rồi chỉ lấy từ đây các ô `data-result`, dòng `data-asks` và
    danh sách nhóm chưa quyết định; ô nhập trên trang giữ nguyên. `data-version` khác ô version của trang thì danh sách đã đổi.
--}}
@php
    $tone = ['ready' => 'bg-matcha', 'choose' => 'bg-yolk', 'blocked' => 'bg-[#ffe1d9]'];
    $undecided = array_filter($draft->groups(), fn ($row) => $row['needed'] && $row['use'] === null);
@endphp
<div class="space-y-5" data-version="{{ $draft->version() }}" data-undecided="{{ implode(' ', array_keys($undecided)) }}">
    <p class="notice items-center bg-yolk py-1" data-asks @if(! $undecided) hidden @endif><x-icon name="alert" /><span>Bạn cần chọn cách dùng nhóm: @foreach($undecided as $g => $row)<a href="#nhom-{{ $g }}" class="link inline-flex min-h-11 items-center">{{ $row['group']->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</span></p>
    @foreach($draft->categories() as $c => $category)
        @php($choosable = in_array(false, array_column($category['products'], 'exists'), true))
        <fieldset id="danh-muc-{{ $c }}" class="panel p-5" @if($choosable) data-category @endif>
            <legend class="sr-only">{{ $category['name'] }}</legend>
            <div class="flex flex-wrap items-center gap-x-4 pb-1">
                <div class="flex min-w-0 grow flex-wrap items-baseline gap-x-3">
                    <h2 class="text-lg">{{ $category['name'] }}</h2>
                    @if($category['existing'])<p class="text-sm text-ink-soft">Quán đã có danh mục này{{ $category['existing']->is_active ? '' : ', đang ẩn' }}</p>@endif
                </div>
                @if($choosable)<label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium" data-js><input type="checkbox" class="size-5 accent-ink" data-check-all aria-label="Chọn cả danh mục {{ $category['name'] }}">Chọn cả danh mục</label>@endif
            </div>
            <ul>
                @foreach($category['products'] as $p => $row)
                    @php($name = $row['product']->name)
                    @php($blocked = $row['product']->blockedGroup())
                    <li class="border-t border-line py-2">
                        @if($row['exists'])
                            <p class="pl-8 font-semibold text-ink-soft">{{ $name }}</p>
                        @else
                            <div class="flex items-center gap-2">
                                <input type="hidden" name="products[{{ $p }}][on]" value="0">
                                <label class="flex min-h-11 min-w-0 grow cursor-pointer items-center gap-3 font-semibold"><input type="checkbox" name="products[{{ $p }}][on]" value="1" class="size-5 shrink-0 accent-ink" @checked($row['on'])>{{ $name }}</label>
                                <label class="sr-only" for="mon-{{ $p }}-gia">Giá {{ $name }}</label>
                                <input type="number" min="0" step="1" inputmode="numeric" name="products[{{ $p }}][price]" id="mon-{{ $p }}-gia" value="{{ $row['price'] }}" class="field w-28 shrink-0 text-right" @error("products.$p.price") aria-invalid="true" @enderror aria-describedby="{{ $errors->has("products.$p.price") ? "mon-$p-loi " : '' }}mon-{{ $p }}">
                                <span aria-hidden="true">đ</span>
                            </div>
                            @error("products.$p.price")<p class="field-error mb-1 pl-8" id="mon-{{ $p }}-loi">{{ $message }}</p>@enderror
                        @endif
                        <div id="mon-{{ $p }}" class="pl-8 text-sm" data-result="{{ $p }}">
                            @if($row['exists'])
                                <p class="text-ink-soft">Quán đã có món này</p>
                            @else
                                @if($row['product']->description)<p>{{ $row['product']->description }}</p>@endif
                                @if($row['product']->optionGroups->isNotEmpty())<p class="text-ink-soft">{{ $row['product']->optionGroups->pluck('name')->join(', ') }}</p>@endif
                                @if(! $row['priced'])
                                    <p class="font-semibold text-sate-ink">Giá chưa đúng, bạn nhập chỉ chữ số, ví dụ 55000.</p>
                                @else
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                        <p>Khách trả: @foreach($row['prices'] as $price){{ $loop->first ? '' : ' · ' }}<span class="inline-block">{{ $price['name'] }} <b class="money font-semibold">{{ $price['from'] && ! $blocked ? 'từ ' : '' }}@vnd($price['total'])</b></span>@endforeach</p>
                                        <p class="rounded px-1.5 font-medium {{ $tone[$row['state']] }}" data-state="{{ $row['state'] }}">{{ $row['reason'] }}</p>
                                    </div>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </fieldset>
    @endforeach
</div>
