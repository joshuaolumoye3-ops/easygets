<?php

namespace App\Services\Electricity;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ClubKonnect electricity API.
 *
 * Request errors are logged by type only: the full message contains the URL,
 * and the URL carries the API key.
 */
class ClubKonnectElectricity
{
    private const CATALOG_KEY = 'electricity:catalog';
    private const STALE_KEY = 'electricity:catalog:last-good';
    private const RETRY_KEY = 'electricity:catalog:failed';

    /** Used only if ClubKonnect has never answered, so the screen is not left empty. */
    private const FALLBACK_COMPANIES = [
        '01' => 'Eko Electric - EKEDC',
        '02' => 'Ikeja Electric - IKEDC',
        '03' => 'Abuja Electric - AEDC',
        '04' => 'Kano Electric - KEDC',
        '05' => 'Port Harcourt Electric - PHEDC',
        '06' => 'Jos Electric - JEDC',
        '07' => 'Ibadan Electric - IBEDC',
        '08' => 'Kaduna Electric - KAEDC',
        '09' => 'Enugu Electric - EEDC',
        '10' => 'Benin Electric - BEDC',
        '11' => 'Yola Electric - YEDC',
        '12' => 'Aba Electric - APLE',
    ];

    public function configured(): bool
    {
        return config('services.clubkonnect.user_id') && config('services.clubkonnect.api_key');
    }

    /** @return array<int, array{code:string,name:string,products:array}> */
    public function catalog(): array
    {
        if ($cached = Cache::get(self::CATALOG_KEY)) {
            return $cached;
        }

        if (!Cache::has(self::RETRY_KEY)) {
            $live = $this->fetchCatalog();

            if ($live !== []) {
                Cache::put(self::CATALOG_KEY, $live, now()->addHour());
                Cache::forever(self::STALE_KEY, $live);

                return $live;
            }

            // Do not make every page load wait on a provider that is down.
            Cache::put(self::RETRY_KEY, true, now()->addMinute());
        }

        return Cache::get(self::STALE_KEY) ?: $this->fallbackCatalog();
    }

    public function fetchCatalog(): array
    {
        $data = $this->get('APIElectricityDiscosV1.asp', array_filter([
            'UserID' => config('services.clubkonnect.user_id'),
        ]), 15);

        $companies = [];

        foreach ((array) ($data['ELECTRIC_COMPANY'] ?? []) as $key => $entry) {
            $entry = $entry[0] ?? $entry;
            if (!is_array($entry) || empty($entry['ID'])) {
                continue;
            }

            $products = [];
            foreach ((array) ($entry['PRODUCT'] ?? []) as $product) {
                if (empty($product['PRODUCT_ID'])) {
                    continue;
                }
                $min = (float) ($product['MINAMOUNT'] ?? $product['MINIMUM_AMOUNT'] ?? 0);
                $max = (float) ($product['MAXAMOUNT'] ?? $product['MAXIMUM_AMOUNT'] ?? 0);
                $products[] = [
                    'id'   => (string) $product['PRODUCT_ID'],
                    'type' => ucfirst(strtolower((string) ($product['PRODUCT_TYPE'] ?? 'Meter'))),
                    'min'  => $min > 0 ? $min : 1000,
                    'max'  => $max > 0 ? $max : 500000,
                ];
            }

            if ($products !== []) {
                $companies[] = [
                    'code'     => (string) $entry['ID'],
                    'name'     => (string) ($entry['NAME'] ?? str_replace('_', ' ', $key)),
                    'products' => $products,
                ];
            }
        }

        return $companies;
    }

    public function verifyMeter(string $company, string $meterNo, string $meterType): array
    {
        return $this->get('APIVerifyElectricityV1.asp', $this->credentials() + [
            'ElectricCompany' => $company,
            'MeterNo'         => $meterNo,
            'MeterType'       => $meterType,
        ], 20);
    }

    public function buy(string $company, string $meterType, string $meterNo, float $amount, string $phone, string $requestId): array
    {
        return $this->get('APIElectricityV1.asp', $this->credentials() + [
            'ElectricCompany' => $company,
            'MeterType'       => $meterType,
            'MeterNo'         => $meterNo,
            'Amount'          => $amount,
            'PhoneNo'         => $phone,
            'RequestID'       => $requestId,
            'CallBackURL'     => route('electricity.callback'),
        ], 45);
    }

    public function query(?string $orderId, string $requestId): array
    {
        return $this->get('APIQueryV1.asp', $this->credentials()
            + ($orderId ? ['OrderID' => $orderId] : ['RequestID' => $requestId]), 20);
    }

    private function credentials(): array
    {
        return [
            'UserID' => (string) config('services.clubkonnect.user_id'),
            'APIKey' => (string) config('services.clubkonnect.api_key'),
        ];
    }

    /** @return array the decoded reply, or [] when there is no usable reply */
    private function get(string $endpoint, array $query, int $timeout): array
    {
        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(10)
                ->withUserAgent('Mozilla/5.0 (compatible; Easygets/1.0)')
                ->withOptions(['verify' => (bool) config('services.clubkonnect.verify_ssl', true)])
                ->acceptJson()
                ->get(rtrim((string) config('services.clubkonnect.base_url'), '/') . '/' . $endpoint, $query);

            $data = json_decode(trim($response->body(), "\xEF\xBB\xBF \t\n\r"), true);

            if (!$response->successful() || !is_array($data)) {
                Log::warning('ClubKonnect electricity: unusable reply', [
                    'endpoint'    => $endpoint,
                    'http_status' => $response->status(),
                ]);

                return [];
            }

            return $data;
        } catch (\Throwable $e) {
            Log::warning('ClubKonnect electricity: request failed', [
                'endpoint' => $endpoint,
                'error'    => class_basename($e),
            ]);

            return [];
        }
    }

    private function fallbackCatalog(): array
    {
        $products = [
            ['id' => '01', 'type' => 'Prepaid', 'min' => 1000.0, 'max' => 500000.0],
            ['id' => '02', 'type' => 'Postpaid', 'min' => 1000.0, 'max' => 500000.0],
        ];

        $companies = [];
        foreach (self::FALLBACK_COMPANIES as $code => $name) {
            $companies[] = ['code' => sprintf('%02d', $code), 'name' => $name, 'products' => $products];
        }

        return $companies;
    }
}
