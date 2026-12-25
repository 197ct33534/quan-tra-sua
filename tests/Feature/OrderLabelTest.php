<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_label_page_marks_every_part_of_each_cup(): void
    {
        $note = str_repeat('ít ngọt ', 25);
        $this->assertSame(200, mb_strlen($note));

        $response = $this->labelPage($note)->assertOk();
        $html = $response->getContent();

        $this->assertSame(3, preg_match_all('/<article\b[^>]*\bdata-cup\b/', $html));
        $response->assertSee('1/3')->assertSee('3/3')->assertSee(trim($note));
        $this->assertMatchesRegularExpression('/<[^>]*id="label-warning"[^>]*\shidden\b/', $html);
    }

    public function test_text_is_never_hidden_without_javascript(): void
    {
        preg_match('/<style>(.*?)<\/style>/s', $this->labelPage('Ít đá')->getContent(), $style);
        $css = preg_replace('#/\*.*?\*/#s', '', $style[1]);
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);

        $clipping = [];
        foreach ($rules as [, $selector, $body]) {
            foreach (explode(',', $selector) as $one) {
                $one = trim($one);
                if (preg_match('/\barticle\b/', $one) && preg_match('/overflow:\s*hidden|(?<![-\w])height:\s*30mm/', $body)) {
                    $clipping[] = $one;
                }
            }
        }

        $this->assertNotEmpty($clipping);
        foreach ($clipping as $selector) {
            $this->assertStringStartsWith('.ready article', $selector);
        }
        $this->assertStringNotContainsString('<body class="ready', $this->labelPage('Ít đá')->getContent());
    }

    private function labelPage(string $note)
    {
        $staff = User::create(['name' => 'Quầy', 'email' => fake()->unique()->safeEmail(), 'password' => 'password']);
        $staff->forceFill(['role' => 'staff'])->save();
        $order = Order::create(['order_code' => 'ORD-'.fake()->unique()->numerify('####'), 'customer_name' => 'An', 'phone' => '0900123456', 'status' => 'pending', 'payment_method' => 'cod', 'total' => 30000]);
        $order->items()->create(['product_name' => 'Trà sữa', 'options' => [['group_id' => 1, 'group' => 'Size', 'multiple' => false, 'id' => 1, 'name' => 'Vừa (M)', 'label' => 'Size M', 'price' => 5000]], 'quantity' => 2, 'unit_price' => 10000, 'line_total' => 20000]);
        $order->items()->create(['product_name' => 'Bánh flan', 'quantity' => 1, 'unit_price' => 10000, 'line_total' => 10000, 'note' => $note]);

        return $this->actingAs($staff)->get("/admin/orders/$order->id/labels");
    }
}
