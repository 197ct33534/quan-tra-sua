@extends('layouts.admin')

@section('title', "Mẫu {$template['name']}")
@section('heading', "Mẫu {$template['name']}")

@section('actions')
    <a href="{{ route('admin.menu-templates.index') }}" class="btn btn-line"><x-icon name="back" />Chọn mẫu khác</a>
@endsection

@section('content')
<noscript><style>[data-js] { display: none !important }</style></noscript>
{{--
    `form_end` phải là ô cuối cùng của form: thiếu nó nghĩa là máy chủ chưa nhận đủ.
    `novalidate`: ô giá của món không chọn hay nhóm không tạo mà để trống thì trình duyệt chặn gửi, dù không cần tới.
    Không tắt `autocomplete` của cả form như các form khác, để bấm lùi thì trình duyệt trả lại những giá đã gõ.
--}}
<form action="{{ route('admin.menu-templates.store', $key) }}" method="POST" class="max-w-4xl" novalidate data-lock data-menu-template="{{ route('admin.menu-templates.preview', $key) }}">
    @csrf
    <input type="hidden" name="template" value="{{ $key }}">
    <input type="hidden" name="version" value="{{ $draft->version() }}">
    <div class="space-y-5">
        <p>Giá trong mẫu là ví dụ, bạn sửa theo giá của quán. Chưa có gì được tạo cho tới khi bạn bấm nút Tạo ở cuối trang.</p>
        <section class="panel p-5">
            <h2 class="text-lg">Nhóm lựa chọn</h2>
            <p class="hint">Khách đọc tên nhóm và các lựa chọn bên dưới khi đặt món. Muốn đổi tên hay thêm bớt lựa chọn thì sửa sau khi tạo.</p>
            @foreach($draft->groups() as $g => $row)
                @include('admin.menu-templates._group')
            @endforeach
        </section>
        <div id="cac-mon" class="space-y-5">
            @error('products')<p class="field-error">{{ $message }}</p>@enderror
            @include('admin.menu-templates._products')
        </div>
        <section class="panel p-5">
            <label class="switch"><input type="hidden" name="open" value="0"><input type="checkbox" name="open" value="1" aria-describedby="open-help" @checked($open)><i aria-hidden="true"></i><span class="font-medium">Bán ngay sau khi tạo</span></label>
            <p class="hint" id="open-help">Không bật thì món mới đang tắt bán, khách chưa thấy. Bật thì những món ghi "Chưa bán được" vẫn tắt.</p>
        </section>
    </div>
    {{-- Nút xem lại đứng trước để bấm Enter trong ô giá không tạo thực đơn. --}}
    @php($review = route('admin.menu-templates.preview', $key).'#cac-mon')
    <div class="save-actions mt-5 flex flex-wrap gap-2">
        <div class="basis-full" role="alert">
            <p class="notice notice-bad items-center py-1" data-stale hidden><x-icon name="alert" /><span>Danh sách vừa thay đổi. Bấm <button class="link min-h-11" formaction="{{ $review }}">Xem lại</button>, giá bạn đã nhập vẫn còn.</span></p>
            <p class="notice notice-bad items-center" data-failed hidden><x-icon name="alert" />Chưa tính lại được giá. Bạn bấm Xem lại giá và tình trạng nhé.</p>
            <p class="notice notice-bad items-center" data-truncated hidden><x-icon name="alert" />Form quá dài nên máy chủ chưa nhận đủ, chưa tạo được. Những gì đã nhập vẫn còn trên trang. Bạn nhờ người cài đặt tăng max_input_vars của PHP nhé.</p>
        </div>
        <button class="btn btn-line max-lg:flex-1" formaction="{{ $review }}">Xem lại giá và tình trạng</button>
        <button class="btn btn-go" data-create>Tạo các món đã chọn</button>
    </div>
    <input type="hidden" name="form_end" value="1">
</form>
@endsection
