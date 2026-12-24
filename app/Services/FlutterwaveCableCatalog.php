<?php

namespace App\Services;

use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FlutterwaveCableCatalog
{
    private const CACHE_KEY = 'flutterwave:cable-catalog:v2';

    public function __construct(private FlutterwaveClient $client) {}

    /** @return array{ok:bool,message:string,plans:array<int,array<string,mixed>>} */
    public function plans(bool $refresh = false): array
    {
        if (! $refresh && Cache::has(self::CACHE_KEY)) {
            return ['ok' => true, 'message' => 'OK', 'plans' => Cache::get(self::CACHE_KEY, [])];
        }

        $categories = $this->client->billCategories('NG');
        if (! $categories['ok'] || ! is_array($categories['data'])) {
            return $this->failure($categories['message']);
        }

        $category = collect($categories['data'])->first(
            fn ($row) => is_array($row) && strtoupper((string) ($row['code'] ?? '')) === 'CABLEBILLS'
        );
        if (! $category) {
            return $this->failure('Flutterwave did not return the Nigerian cable category.');
        }

        $billers = $this->client->billers('CABLEBILLS', 'NG');
        if (! $billers['ok'] || ! is_array($billers['data'])) {
            return $this->failure($billers['message']);
        }

        $plans = [];
        foreach ($billers['data'] as $biller) {
            if (! is_array($biller) || empty($biller['biller_code'])) {
                continue;
            }

            $billerName = trim((string) ($biller['name'] ?? $biller['short_name'] ?? ''));
            $provider = $this->providerName($billerName);
            if (! $provider) {
                continue;
            }

            $billerCode = (string) $biller['biller_code'];
            $items = $this->client->billItems($billerCode);
            if (! $items['ok'] || ! is_array($items['data'])) {
                Log::warning('Flutterwave cable catalog biller items unavailable', [
                    'biller_code' => $billerCode,
                    'http' => $items['http'] ?? 0,
                ]);

                continue;
            }

            foreach ($items['data'] as $item) {
                if (! is_array($item) || empty($item['item_code']) || empty($item['name'])) {
                    continue;
                }

                $amount = $item['amount'] ?? null;
                if (! is_numeric($amount) || (float) $amount <= 0) {
                    continue;
                }

                $itemCode = (string) $item['item_code'];
                $name = $this->packageName($item, $provider);
                $plans[] = [
                    'product_code' => $billerCode.'_'.$itemCode,
                    'biller_code' => $billerCode,
                    'item_code' => $itemCode,
                    'provider' => $provider,
                    'name' => $name,
                    'type' => (string) $item['name'],
                    'api_price' => round((float) $amount, 2),
                    'label_name' => trim((string) ($item['label_name'] ?? 'SmartCard Number')),
                ];
            }
        }

        if ($plans === []) {
            return $this->failure('Flutterwave returned no usable Nigerian cable plans.');
        }

        usort($plans, fn ($left, $right) => [$left['provider'], $left['api_price'], $left['name']]
            <=> [$right['provider'], $right['api_price'], $right['name']]);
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

    /**
     * Flutterwave puts the package name in different fields for different billers,
     * and some of them only hold the company ("DSTV", "DSTV Payment").
     */
    private function packageName(array $item, string $provider): string
    {
        $generic = [$provider, $provider.' payment', $provider.' box office', $provider.' boxoffice'];

        foreach (['biller_name', 'short_name', 'name'] as $field) {
            $value = trim((string) ($item[$field] ?? ''));
            if ($value !== '' && ! in_array(strtolower($value), $generic, true)) {
                return $value;
            }
        }

        return trim((string) ($item['short_name'] ?? $item['name']));
    }

    private function providerName(string $name): ?string
    {
        $name = strtolower($name);
        if (str_contains($name, 'dstv')) {
            return 'dstv';
        }
        if (str_contains($name, 'gotv')) {
            return 'gotv';
        }
        if (str_contains($name, 'startime')) {
            return 'startimes';
        }
        if (str_contains($name, 'showmax') || str_contains($name, 'show max')) {
            return 'showmax';
        }

        return null;
    }

    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'plans' => []];
    }
}
