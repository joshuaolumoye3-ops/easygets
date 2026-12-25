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

    private const PROVIDER = 'flutterwave-electricity';
    private const OLD_PROVIDER = 'clubkonnect-electricity';

    /** Company and meter type numbers used before the move to Flutterwave. */
    private const OLD_COMPANIES = [
        '01' => 'eko', '02' => 'ikeja', '03' => 'abuja', '04' => 'kano', '05' => 'ph', '06' => 'jos',
        '07' => 'ibadan', '08' => 'kaduna', '09' => 'enugu', '10' => 'benin', '11' => 'yola', '12' => 'aba',
    ];
    private const OLD_TYPES = ['01' => 'prepaid', '02' => 'postpaid'];

    public function provider(): ?Provider
    {
        if ($provider = $this->existingProvider()) {
            return $provider;
        }

        $service = Service::where('slug', 'electricity')->first();

        return $service
            ? Provider::firstOrCreate(
                ['api_identifier' => self::PROVIDER],
                ['service_id' => $service->id, 'name' => 'Flutterwave Electricity']
            )
            : null;
    }

    /** The provider row, carrying over the charges saved before the switch. */
    public function existingProvider(): ?Provider
    {
        if ($provider = Provider::where('api_identifier', self::PROVIDER)->first()) {
            return $provider;
        }

        if (!$old = Provider::where('api_identifier', self::OLD_PROVIDER)->first()) {
            return null;
        }

        foreach (Product::where('provider_id', $old->id)->where('product_code', 'like', 'fee:%')->get() as $row) {
            if (preg_match('/^fee:(\d{2})-(\d{2})$/', $row->product_code, $m)
                && isset(self::OLD_COMPANIES[$m[1]], self::OLD_TYPES[$m[2]])) {
                $row->update(['product_code' => $this->code(self::OLD_COMPANIES[$m[1]], self::OLD_TYPES[$m[2]])]);
            }
        }

        $old->forceFill(['api_identifier' => self::PROVIDER, 'name' => 'Flutterwave Electricity'])->save();

        return $old;
    }

    /** @return Collection<string, float> percentage keyed by product code */
    public function rates(): Collection
    {
        $provider = $this->existingProvider();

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

    /** What the customer pays for a given value on the meter, in whole naira. */
    public function priceFor(float $meterAmount, float $percent): float
    {
        return $meterAmount + $this->fee($meterAmount, $percent);
    }

    /**
     * Split what the customer pays into the value sent to the meter and our charge.
     * The meter value is rounded down to whole naira, so the two always add up.
     *
     * @return array{meter: float, fee: float}
     */
    public function split(float $paid, float $percent): array
    {
        $meter = $percent > 0 ? floor(round($paid * 100 / (100 + $percent), 4)) : $paid;

        return ['meter' => $meter, 'fee' => round($paid - $meter, 2)];
    }

    /** @return array{min: float, max: float} the limits on what the customer pays */
    public function priceLimits(float $min, float $max, float $percent): array
    {
        return [
            'min' => ceil(round($this->priceFor($min, $percent), 4)),
            'max' => floor(round($this->priceFor($max, $percent), 4)),
        ];
    }

    public function code(string $company, string $meterType): string
    {
        return 'fee:' . strtolower("{$company}-{$meterType}");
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
