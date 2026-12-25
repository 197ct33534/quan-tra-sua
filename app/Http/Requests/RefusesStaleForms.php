<?php

namespace App\Http\Requests;

use Illuminate\Http\Exceptions\HttpResponseException;

/** Chặn form bị cắt mất đuôi, và form mở từ trước khi người khác sửa. */
trait RefusesStaleForms
{
    /** Trang mở lại khi bị từ chối. */
    abstract private function formPage(): string;

    abstract public function refuseStale(): never;

    /**
     * PHP cắt phần đuôi của form vượt `max_input_vars` mà không báo. Ô `form_end` nằm cuối form nên thiếu nó là thiếu dữ liệu.
     * Phải chạy trước mọi kiểm tra khác: lỗi thường sẽ điền lại form bằng chính phần dữ liệu thiếu đó.
     */
    private function assertComplete(): void
    {
        if (! $this->has('form_end')) {
            $this->refuse('Form quá dài nên máy chủ chưa nhận đủ. Chưa có gì được lưu.');
        }
    }

    /** Gọi lúc nhận form để báo sớm, và gọi lại trong transaction sau khi đã khóa dòng. */
    public function assertFresh(string $current): void
    {
        if ($this->input('version') !== $current) {
            $this->refuseStale();
        }
    }

    /** Mở lại trang với dữ liệu mới nhất, cố ý không giữ dữ liệu đã nhập. */
    private function refuse(string $message): never
    {
        throw new HttpResponseException(redirect($this->formPage())->with('error', $message));
    }
}
