<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class UniqueSlug
{
    /**
     * Slug chưa ai dùng, thêm số khi trùng. Người khác vẫn có thể lấy mất trước lúc ghi: cột `slug` là duy nhất nên lúc đó sẽ báo lỗi.
     *
     * @param  class-string<Model>  $model
     */
    public static function for(string $model, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while ($model::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
