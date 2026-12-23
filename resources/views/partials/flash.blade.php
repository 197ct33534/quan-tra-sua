@if(session('success') || session('error') || $errors->any())
    <div class="mx-auto max-w-7xl space-y-2 px-4 py-4 lg:px-8" role="status">
        @if(session('success'))
            <p class="notice notice-ok"><x-icon name="check" class="mt-0.5 size-5 shrink-0" />{{ session('success') }}</p>
        @endif
        @if(session('error'))
            <p class="notice notice-bad"><x-icon name="alert" class="mt-0.5 size-5 shrink-0" />{{ session('error') }}</p>
        @endif
        @if($errors->any())
            <div class="notice notice-bad"><x-icon name="alert" class="mt-0.5 size-5 shrink-0" />
                <ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
    </div>
@endif
