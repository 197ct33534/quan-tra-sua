@if($script)
Form quá dài nên máy chủ chưa nhận đủ.
@else
@include('errors.minimal', [
    'title' => 'Form quá dài nên máy chủ chưa nhận đủ',
    'message' => 'Chưa có gì được lưu hay thay đổi. Bạn bấm nút quay lại của trình duyệt, những giá đã nhập vẫn còn. Sau đó nhờ người cài đặt tăng max_input_vars của PHP.',
    'href' => route('admin.menu-templates.show', $key), 'link' => 'Mở lại mẫu từ đầu',
])
@endif
