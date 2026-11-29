<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Provider;
use Illuminate\Support\Facades\DB;

class SmsBusRentPricing
{
    public const DEFAULT_EXCHANGE_RATE = 1500.0;
    public const RATE_PRODUCT_CODE = 'rent_conversion_rate';
    public const MARKUP_PRODUCT_CODE = 'rent_markup_percent';

    public function settings(): array
    {
        $providerId = Provider::where('api_identifier', 'smsbus')->value('id');
        if (!$providerId) {
            return ['exchange_rate' => self::DEFAULT_EXCHANGE_RATE, 'markup_percent' => 0.0];
        }

        $settings = Product::where('provider_id', $providerId)
            ->whereIn('product_code', [self::RATE_PRODUCT_CODE, self::MARKUP_PRODUCT_CODE, 'conversion_rate'])
            ->pluck('client_price', 'product_code');

        $rate = (float) ($settings[self::RATE_PRODUCT_CODE] ?? $settings['conversion_rate'] ?? 0);
        $markup = (float) ($settings[self::MARKUP_PRODUCT_CODE] ?? 0);

        return [
            'exchange_rate' => $rate > 0 ? $rate : self::DEFAULT_EXCHANGE_RATE,
            'markup_percent' => max(0, min(500, $markup)),
        ];
    }

    public function monthlyPrice(float $providerUnitPrice, ?array $settings = null): float
    {
        $settings ??= $this->settings();
        $costInNaira = $providerUnitPrice * $settings['exchange_rate'];
        return round($costInNaira * (1 + ($settings['markup_percent'] / 100)), 2);
    }

    public function saveSettings(float $exchangeRate, float $markupPercent): void
    {
        $provider = Provider::where('api_identifier', 'smsbus')->firstOrFail();

        DB::transaction(function () use ($provider, $exchangeRate, $markupPercent) {
            Product::updateOrCreate(
                ['provider_id' => $provider->id, 'product_code' => self::RATE_PRODUCT_CODE],
                [
                    'name' => 'SMS-Bus Rental USD to NGN Rate',
                    'category' => 'RENTAL_SETTING',
                    'api_price' => 1,
                    'client_price' => $exchangeRate,
                    'is_active' => true,
                ]
            );

            Product::updateOrCreate(
                ['provider_id' => $provider->id, 'product_code' => self::MARKUP_PRODUCT_CODE],
                [
                    'name' => 'SMS-Bus Rental Markup Percentage',
                    'category' => 'RENTAL_SETTING',
                    'api_price' => 0,
                    'client_price' => $markupPercent,
                    'is_active' => true,
                ]
            );
        });
    }
}
