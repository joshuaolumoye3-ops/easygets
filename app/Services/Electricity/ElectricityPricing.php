<?php

namespace App\Services\Electricity;

use App\Models\Product;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * The percentage service charge added on top of an electricity amount.
 *
 * Stored as settings rows in `products` under the electricity provider, with the
 * percentage in `client_price`. The "fee:" prefix keeps them apart from any
 * older rows. With nothing saved, the charge is 0%.
 */
class ElectricityPricing
{
    public const DEFAULT_CODE = 'fee:default';

    public function provider(): ?Provider
    {
        $service = Service::where('slug', 'electricity')->first();

        return $service
            ? Provider::firstOrCreate(
                ['api_identifier' => 'clubkonnect-electricity'],
                ['service_id' => $service->id, 'name' => 'ClubKonnect Electricity']
            )
            : null;
    }

    /** @return Collection<string, float> percentage keyed by product code */
    public function rates(): Collection
    {
        $provider = Provider::where('api_identifier', 'clubkonnect-electricity')->first();

        return $provider
            ? Product::where('provider_id', $provider->id)
                ->where('product_code', 'like', 'fee:%')
                ->pluck('client_price', 'product_code')
                ->map(fn ($value) => (float) $value)
            : collect();
    }

    public function percentFor(string $company, string $meterType, ?Collection $rates = null): float
    {
        $rates ??= $this->rates();

        return max(0.0, (float) ($rates[$this->code($company, $meterType)] ?? $rates[self::DEFAULT_CODE] ?? 0));
    }

    public function fee(float $amount, float $percent): float
    {
        return round($amount * $percent / 100, 2);
    }

    public function code(string $company, string $meterType): string
    {
        return "fee:{$company}-{$meterType}";
    }

    /** A null percentage removes the override. */
    public function save(Provider $provider, string $code, ?float $percent, string $label): void
    {
        $key = ['provider_id' => $provider->id, 'product_code' => $code];

        if ($percent === null) {
            Product::where($key)->delete();

            return;
        }

        Product::updateOrCreate($key, [
            'name'         => $label,
            'api_price'    => 0,
            'client_price' => round($percent, 2),
            'is_active'    => true,
        ]);
    }
}
