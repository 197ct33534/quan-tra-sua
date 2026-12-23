<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ReportRequest extends FormRequest
{
    public function dates(): array
    {
        $range = $this->input('range') ?? ($this->filled('from') ? 'custom' : 'today');
        if ($range === 'custom') {
            $start = Carbon::parse($this->from)->startOfDay();
            $end = Carbon::parse($this->to)->endOfDay();
            if ($end >= $start->copy()->addDays(366)) {
                throw ValidationException::withMessages(['to' => 'Chỉ chọn tối đa 366 ngày.']);
            }

            return [$start, $end];
        }

        return [today()->subDays($range === 'today' ? 0 : (int) $range - 1), today()->endOfDay()];
    }

    public function rules(): array
    {
        return [
            'range' => 'nullable|in:today,7,30,custom',
            'from' => 'required_if:range,custom|required_with:to|nullable|date_format:Y-m-d',
            'to' => ['required_if:range,custom', 'required_with:from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function attributes(): array
    {
        return [
            'range' => 'khoảng thời gian',
            'from' => 'từ ngày',
            'to' => 'đến ngày',
        ];
    }
}
