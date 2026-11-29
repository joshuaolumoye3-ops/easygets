<?php

namespace App\Services;

use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FlutterwaveAirtimeCatalog
{
    private const CACHE_KEY = 'flutterwave:airtime-catalog:v1';

    public function __construct(private FlutterwaveClient $client) {}

    /** @return array{ok:bool,message:string,networks:array<string,array<string,mixed>>} */
    public function networks(bool $refresh = false): array
    {
        if (! $refresh && Cache::has(self::CACHE_KEY)) {
            return ['ok' => true, 'message' => 'OK', 'networks' => Cache::get(self::CACHE_KEY, [])];
        }

        $categories = $this->client->billCategories('NG');
        if (! $categories['ok'] || ! is_array($categories['data'])) {
            return $this->failure($categories['message']);
        }

        $category = collect($categories['data'])->first(
            fn ($row) => is_array($row) && strtoupper((string) ($row['code'] ?? '')) === 'AIRTIME'
        );
        if (! $category) {
            return $this->failure('Flutterwave did not return the Nigerian airtime category.');
        }

        $billers = $this->client->billers('AIRTIME', 'NG');
        if (! $billers['ok'] || ! is_array($billers['data'])) {
            return $this->failure($billers['message']);
        }

        $networks = [];
        foreach ($billers['data'] as $biller) {
            if (! is_array($biller) || empty($biller['biller_code'])) {
                continue;
            }

            $network = $this->network((string) ($biller['name'] ?? '').' '.(string) ($biller['short_name'] ?? ''));
            if (! $network) {
                continue;
            }

            $billerCode = (string) $biller['biller_code'];
            $items = $this->client->billItems($billerCode);
            if (! $items['ok'] || ! is_array($items['data'])) {
                Log::warning('Flutterwave airtime catalog items unavailable', [
                    'biller_code' => $billerCode,
                    'http' => $items['http'] ?? 0,
                ]);

                continue;
            }

            $item = collect($items['data'])->first(function ($candidate) use ($network) {
                if (! is_array($candidate) || empty($candidate['item_code'])) {
                    return false;
                }

                $name = strtolower((string) ($candidate['name'] ?? '').' '.(string) ($candidate['short_name'] ?? ''));
                if (($candidate['is_airtime'] ?? false) === true) {
                    return true;
                }

                return str_contains($name, 'airtime') && str_contains($name, $network);
            });

            if (! $item) {
                $item = collect($items['data'])->first(function ($candidate) use ($network) {
                    if (! is_array($candidate) || empty($candidate['item_code'])) {
                        return false;
                    }

                    $name = strtolower((string) ($candidate['name'] ?? '').' '.(string) ($candidate['short_name'] ?? ''));

                    return str_starts_with(strtoupper((string) $candidate['item_code']), 'AT')
                        || str_contains($name, $network)
                        || str_contains($name, 'top up');
                });
            }

            if (! $item) {
                continue;
            }

            $networks[$network] = [
                'network' => $network,
                'biller_code' => $billerCode,
                'item_code' => (string) $item['item_code'],
                'name' => trim((string) ($item['short_name'] ?? $item['name'] ?? ucfirst($network).' Airtime')),
                'type' => (string) ($item['name'] ?? ucfirst($network).' Airtime'),
            ];
        }

        if ($networks === []) {
            return $this->failure('Flutterwave returned no usable Nigerian airtime billers.');
        }

        ksort($networks);
        Cache::put(self::CACHE_KEY, $networks, now()->addMinutes(10));

        return ['ok' => true, 'message' => 'OK', 'networks' => $networks];
    }

    public function findNetwork(string $network, bool $refresh = false): ?array
    {
        $network = strtolower(trim($network));
        $result = $this->networks($refresh);

        return $result['ok'] ? ($result['networks'][$network] ?? null) : null;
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

    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'networks' => []];
    }
}
