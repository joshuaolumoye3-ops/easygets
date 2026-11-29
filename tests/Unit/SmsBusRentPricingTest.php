<?php

namespace Tests\Unit;

use App\Services\SmsBusRentPricing;
use PHPUnit\Framework\TestCase;

class SmsBusRentPricingTest extends TestCase
{
    public function test_it_applies_percentage_markup_after_currency_conversion(): void
    {
        $pricing = new SmsBusRentPricing();
        $settings = ['exchange_rate' => 1000.0, 'markup_percent' => 10.0];

        $this->assertSame(11000.0, $pricing->monthlyPrice(10.0, $settings));
    }

    public function test_it_returns_converted_price_when_markup_is_zero(): void
    {
        $pricing = new SmsBusRentPricing();
        $settings = ['exchange_rate' => 1000.0, 'markup_percent' => 0.0];

        $this->assertSame(10000.0, $pricing->monthlyPrice(10.0, $settings));
    }
}
