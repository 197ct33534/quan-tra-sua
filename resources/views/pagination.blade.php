@if($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3" aria-label="Phân trang">
        @if($paginator->onFirstPage())<span></span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-line">Trang trước</a>@endif
        <p class="font-medium">Trang {{ $paginator->currentPage() }}/{{ $paginator->lastPage() }}</p>
        @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-line">Trang sau</a>@else<span></span>@endif
    </nav>
@endif
