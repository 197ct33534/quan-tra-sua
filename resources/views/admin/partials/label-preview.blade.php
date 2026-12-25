{{-- Script trong admin.js điền tem mẫu vào đây. Không có script hay mất mạng thì mục này ẩn, form vẫn lưu được. --}}
<section class="panel p-5" data-label-preview="{{ route('admin.label-preview') }}" hidden>
    <h2 class="text-lg">Tem mẫu</h2>
    <p class="hint">Tem 50 × 30 mm khi khách chọn những lựa chọn có chữ in dài nhất.</p>
    <div class="relative my-3 overflow-hidden" data-label-frame></div>
    <p class="font-semibold" role="status" data-label-result></p>
    <p class="hint" data-label-note></p>
</section>
