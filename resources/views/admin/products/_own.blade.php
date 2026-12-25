<section class="panel p-5" data-own-group @if($group->id) data-saved="{{ $group->name }}" @endif>
    @include('admin.option-groups._editor', ['prefix' => "own[$key]"])
    <button type="button" class="link mt-3 min-h-11 text-sate-ink" data-remove-group data-js>Bỏ cả nhóm này</button>
</section>
