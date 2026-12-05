<?php

namespace Modules\Social\Tests\Unit;

use Modules\Social\Services\InstallmentPost;
use Tests\TestCase;

class InstallmentPostCalculatorTest extends TestCase
{
    public function test_calculates_deposit_and_terms_and_formats_khmer_caption(): void
    {
        $calc = InstallmentPost::calculate(2700, 50, 1.5);

        $this->assertSame(1350.0, $calc['down_payment']);
        // Remaining 1350 * 1.5% = 20.25 interest/mo; 1350/12 + 20.25 = 132.75 -> ceil 133
        $this->assertSame(133.0, $calc['monthly_12']);
        // 1350/6 + 20.25 = 245.25 -> ceil 246
        $this->assertSame(246.0, $calc['monthly_6']);
        // 1350/3 + 20.25 = 470.25 -> ceil 471
        $this->assertSame(471.0, $calc['monthly_3']);

        $caption = InstallmentPost::content([
            'price' => 2700,
            'down_payment' => 1350,
            'monthly_12' => 162,
            'monthly_6' => 271,
            'monthly_3' => 489,
        ]);

        $expected = implode("\n", [
            'តម្លៃ 2700$',
            '',
            'កក់មុន 1350 $',
            '12ខែ បង់ ១ខែ/ 162$',
            '6ខែ បង់ ១ខែ / 271$',
            '3ខែ បង់ 1ខែ / 489$',
        ]);

        $this->assertSame($expected, $caption);
    }
}
