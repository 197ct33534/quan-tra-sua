<?php

namespace Tests\Concerns;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Lấy đúng dữ liệu trình duyệt sẽ gửi khi mở trang rồi bấm Lưu ngay, để test không tự bịa ra form khác với form thật. */
trait ReadsForms
{
    /** Các trường của form có `form_end`, theo thứ tự trên trang. */
    protected function formFields(string $html): array
    {
        return $this->parseFields($this->formPairs($html));
    }

    /** @return list<array{string, string}> Từng cặp tên và giá trị như trình duyệt gửi. */
    protected function formPairs(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new DOMXPath($dom);
        // Bỏ dòng mẫu trong <template>, trình duyệt không gửi phần đó.
        $fields = $xpath->query('//form[.//input[@name="form_end"]]//*[self::input or self::select or self::textarea][@name][not(@disabled)][not(ancestor::template)]');
        $pairs = [];
        foreach ($fields as $field) {
            /** @var DOMElement $field */
            $type = $field->getAttribute('type');
            if ($type === 'file' || (in_array($type, ['checkbox', 'radio'], true) && ! $field->hasAttribute('checked'))) {
                continue;
            }
            $value = match ($field->nodeName) {
                'textarea' => $field->textContent,
                'select' => ($xpath->query('.//option[@selected]', $field)->item(0) ?? $xpath->query('.//option', $field)->item(0))?->getAttribute('value') ?? '',
                default => $field->getAttribute('value'),
            };
            $pairs[] = [$field->getAttribute('name'), $value];
        }
        $this->assertNotEmpty($pairs, 'Trang không có form nào mang form_end.');

        return $pairs;
    }

    /** @param  list<array{string, string}>  $pairs */
    protected function parseFields(array $pairs): array
    {
        parse_str(implode('&', array_map(fn ($pair) => urlencode($pair[0]).'='.urlencode($pair[1]), $pairs)), $fields);

        return $fields;
    }
}
