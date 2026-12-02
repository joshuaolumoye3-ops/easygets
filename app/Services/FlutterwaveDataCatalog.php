<?php

namespace App\Services;

use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FlutterwaveDataCatalog
{
    private const CACHE_KEY = 'flutterwave:data-catalog:v1';

    public function __construct(private FlutterwaveClient $client)
    {
    }

    /** @return array{ok:bool,message:string,plans:array<int,array<string,mixed>>} */
    public function plans(bool $refresh = false): array
    {
        if (!$refresh && Cache::has(self::CACHE_KEY)) {
            return ['ok' => true, 'message' => 'OK', 'plans' => Cache::get(self::CACHE_KEY, [])];
        }

        $categories = $this->client->billCategories('NG');
        if (!$categories['ok'] || !is_array($categories['data'])) {
            return $this->failure($categories['message']);
        }

        $category = collect($categories['data'])->first(
            fn ($row) => is_array($row) && strtoupper((string) ($row['code'] ?? '')) === 'MOBILEDATA'
        );
        if (!$category) {
            return $this->failure('Flutterwave did not return the Nigerian mobile data category.');
        }

        $billers = $this->client->billers('MOBILEDATA', 'NG');
        if (!$billers['ok'] || !is_array($billers['data'])) {
            return $this->failure($billers['message']);
        }

        $plans = [];
        foreach ($billers['data'] as $biller) {
            if (!is_array($biller) || empty($biller['biller_code'])) {
                continue;
            }

            $network = $this->network((string) ($biller['name'] ?? '') . ' ' . (string) ($biller['short_name'] ?? ''));
            if (!$network) {
                continue;
            }

            $items = $this->client->billItems((string) $biller['biller_code']);
            if (!$items['ok'] || !is_array($items['data'])) {
                Log::warning('Flutterwave data catalog biller items unavailable', [
                    'biller_code' => (string) $biller['biller_code'],
                    'http' => $items['http'] ?? 0,
                ]);
                continue;
            }

            foreach ($items['data'] as $item) {
                if (!is_array($item) || empty($item['item_code']) || empty($item['name'])) {
                    continue;
                }

                $amount = $item['amount'] ?? null;
                if (!is_numeric($amount) || (float) $amount <= 0) {
                    continue;
                }

                $billerCode = (string) $biller['biller_code'];
                $itemCode = (string) $item['item_code'];
                $name = trim((string) ($item['short_name'] ?? $item['name']));
                $validity = trim((string) ($item['validity_period'] ?? ''));
                $plans[] = [
                    'product_code' => $billerCode . '_' . $itemCode,
                    'biller_code' => $billerCode,
                    'item_code' => $itemCode,
                    'type' => (string) $item['name'],
                    'network' => $network,
                    'name' => $name,
                    'api_price' => round((float) $amount, 2),
                    'plan_type' => $this->planType($name, $validity),
                ];
            }
        }

        if ($plans === []) {
            return $this->failure('Flutterwave returned no usable Nigerian data plans.');
        }

        usort($plans, fn ($left, $right) => [$left['network'], $left['api_price'], $left['name']]
            <=> [$right['network'], $right['api_price'], $right['name']]);
        Cache::put(self::CACHE_KEY, $plans, now()->addMinutes(10));

        return ['ok' => true, 'message' => 'OK', 'plans' => $plans];
    }

    public function findPlan(string $productCode, bool $refresh = false): ?array
    {
        foreach ($this->plans($refresh)['plans'] as $plan) {
            if (hash_equals((string) $plan['product_code'], $productCode)) {
                return $plan;
            }
        }

        return null;
    }

    private function network(string $billerName): ?string
    {
        $name = strtolower($billerName);
        if (str_contains($name, '9mobile') || str_contains($name, 'etisalat')) {
            return '9mobile';
        }
        if (preg_match('/(^|[^a-z0-9])airtel([^a-z0-9]|$)/', $name)) {
            return 'airtel';
        }
        if (preg_match('/(^|[^a-z0-9])glo([^a-z0-9]|$)/', $name)) {
            return 'glo';
        }
        if (preg_match('/(^|[^a-z0-9])mtn([^a-z0-9]|$)/', $name)) {
            return 'mtn';
        }

        return null;
    }

    private function planType(string $name, string $validity = ''): string
    {
        $name = strtolower(trim($validity . ' ' . $name));
        foreach ([
            'Yearly' => ['365 day', '12 month', 'annual', 'yearly'],
            'Quarterly' => ['120 day', '90 day', '4 month', '3 month', 'quarterly'],
            'Bi-Monthly' => ['60 day', '2 month', 'bi-monthly'],
            'Monthly' => ['30 day', 'monthly'],
            'Weekly' => ['7 day', 'weekly'],
            '3-Day' => ['3 day'],
            '2-Day' => ['2 day'],
            'Daily' => ['1 day', 'daily'],
        ] as $type => $terms) {
            foreach ($terms as $term) {
                if (str_contains($name, $term)) {
                    return $type;
                }
            }
        }

        return 'Data bundles';
    }

    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'plans' => []];
    }
}
