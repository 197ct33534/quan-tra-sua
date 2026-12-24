<form method="POST" action="{{ route('admin.settings.theme') }}">
    @csrf @method('PUT')
    <input type="hidden" name="theme" value="{{ $themeKey }}">
    <button class="btn btn-go">Áp dụng giao diện</button>
</form>
