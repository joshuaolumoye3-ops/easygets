<?php

namespace App\Services\Electricity;

use App\Services\Flutterwave\FlutterwaveClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Electricity through Flutterwave Bills: company list, meter check, payment and status. */
class FlutterwaveElectricity
{
    private const CATALOG_KEY = 'electricity:flw:catalog';
    private const STALE_KEY = 'electricity:flw:catalog:last-good';
    private const RETRY_KEY = 'electricity:flw:catalog:failed';

    /** Order matters: the more specific names come first. */
    private const COMPANIES = [
        'eko'    => ['/\b(eko|ekedc|ekedp)\b/i', 'Eko Electric - EKEDC'],
        'ikeja'  => ['/\b(ikeja|ikedc|ie)\b/i', 'Ikeja Electric - IKEDC'],
        'abuja'  => ['/\b(abuja|aedc)\b/i', 'Abuja Electric - AEDC'],
        'kano'   => ['/\b(kano|kedco)\b/i', 'Kano Electric - KEDCO'],
        'kaduna' => ['/\b(kaduna|kaedc|kaedco)\b/i', 'Kaduna Electric - KAEDCO'],
        'kedc'   => ['/\bkedc\b/i', 'KEDC Electric'],
        'ph'     => ['/\b(port[\s-]?harcourt|phed|phedc)\b/i', 'Port Harcourt Electric - PHED'],
        'jos'    => ['/\b(jos|jed|jedc|jedplc)\b/i', 'Jos Electric - JED'],
        'ibadan' => ['/\b(ibadan|ibedc)\b/i', 'Ibadan Electric - IBEDC'],
        'enugu'  => ['/\b(enugu|eedc)\b/i', 'Enugu Electric - EEDC'],
        'benin'  => ['/\b(benin|bedc)\b/i', 'Benin Electric - BEDC'],
        'yola'   => ['/\b(yola|yedc)\b/i', 'Yola Electric - YEDC'],
        'aba'    => ['/\b(aba|aple)\b/i', 'Aba Power - APLE'],
    ];

    public function __construct(private FlutterwaveClient $client)
    {
    }

    public function configured(): bool
    {
        return trim((string) config('services.flutterwave.secret_key')) !== '';
    }

    /** @return array<int, array{code:string,name:string,products:array}> */
    public function catalog(): array
    {
        if ($cached = Cache::get(self::CATALOG_KEY)) {
            return $cached;
        }

        if (!Cache::has(self::RETRY_KEY)) {
            $live = $this->fetchCatalog();

            if ($live['companies'] !== []) {
                return $live['companies'];
            }

            // Do not make every page load wait on a provider that is down.
            Cache::put(self::RETRY_KEY, true, now()->addMinute());
            Log::warning('Electricity companies did not load', ['message' => $live['message']]);
        }

        return Cache::get(self::STALE_KEY) ?: [];
    }

    /**
     * Ask Flutterwave now, and remember a good answer.
     *
     * @return array{companies:array, billers:array, message:string}
     */
    public function fetchCatalog(): array
    {
        $billers = $this->client->billers('UTILITYBILLS', 'NG');

        if (!$billers['ok'] || !is_array($billers['data'])) {
            return ['companies' => [], 'billers' => [], 'message' => $billers['message']];
        }

        $companies = [];
        $seen = [];

        foreach ($billers['data'] as $biller) {
            $billerCode = (string) ($biller['biller_code'] ?? '');
            $billerName = trim(($biller['name'] ?? '') . ' ' . ($biller['short_name'] ?? ''));
            $key = $this->companyKey($billerName);
            $seen[] = ['code' => $billerCode, 'name' => $billerName, 'company' => $key];

            if ($key === null || $billerCode === '') {
                continue;
            }

            $items = $this->client->billItems($billerCode);

            if (!$items['ok'] || !is_array($items['data'])) {
                Log::warning('Electricity meter types did not load', ['biller_code' => $billerCode, 'message' => $items['message']]);

                continue;
            }

            foreach ($items['data'] as $item) {
                if (empty($item['item_code'])) {
                    continue;
                }

                $type = $this->meterType(implode(' ', [
                    $item['name'] ?? '', $item['short_name'] ?? '', $item['biller_name'] ?? '', $billerName,
                ]));
                $min = (float) ($item['minimum'] ?? 0);
                $max = (float) ($item['maximum'] ?? 0);

                // First item of each meter type wins.
                $companies[$key][$type] ??= [
                    'id'           => $billerCode . '_' . $item['item_code'],
                    'type'         => $type,
                    'min'          => $min > 0 ? $min : 1000.0,
                    'max'          => $max > 0 ? $max : 500000.0,
                    'biller_code'  => $billerCode,
                    'item_code'    => (string) $item['item_code'],
                    'provider_fee' => (float) ($item['fee'] ?? 0),
                ];
            }
        }

        $list = [];

        foreach (self::COMPANIES as $key => [, $name]) {
            if (isset($companies[$key])) {
                ksort($companies[$key]);
                $list[] = ['code' => $key, 'name' => $name, 'products' => array_values($companies[$key])];
            }
        }

        if ($list !== []) {
            Cache::put(self::CATALOG_KEY, $list, now()->addHour());
            Cache::forever(self::STALE_KEY, $list);
            Cache::forget(self::RETRY_KEY);
        }

        return ['companies' => $list, 'billers' => $seen, 'message' => $list ? 'OK' : 'No electricity companies in the list.'];
    }

    /** @return array{company:array, product:array}|null */
    public function find(string $company, string $productId): ?array
    {
        $row = collect($this->catalog())->firstWhere('code', $company);
        $product = collect($row['products'] ?? [])->firstWhere('id', $productId);

        return $product ? ['company' => $row, 'product' => $product] : null;
    }

    /**
     * @return array{ok:bool, invalid:bool, name:string, min:float, max:float}
     *         "invalid" means the meter was refused; otherwise a failure is on the supplier side.
     */
    public function verifyMeter(array $product, string $meter): array
    {
        $reply = $this->client->validateBillCustomer($product['item_code'], $meter, $product['biller_code']);
        $data = is_array($reply['data']) ? $reply['data'] : [];
        $name = trim((string) ($data['name'] ?? $data['customer_name'] ?? ''));
        $code = (string) ($data['response_code'] ?? '');

        $ok = $reply['ok'] && $name !== '' && !str_contains(strtoupper($name), 'INVALID') && ($code === '' || $code === '00');

        if (!$ok) {
            Log::warning('Electricity meter check refused', [
                'item_code' => $product['item_code'], 'http' => $reply['http'], 'message' => $reply['message'],
            ]);
        }

        return [
            'ok'      => $ok,
            'invalid' => !$ok && ($reply['ok'] || in_array($reply['http'], [400, 404, 422], true)),
            'name'    => $ok ? $name : '',
            'min'     => (float) ($data['minimum'] ?? 0),
            'max'     => (float) ($data['maximum'] ?? 0),
        ];
    }

    public function pay(array $product, string $meter, float $amount, string $reference): array
    {
        return $this->client->createBillPayment($product['biller_code'], $product['item_code'], $meter, $amount, $reference);
    }

    /**
     * What Flutterwave says about an order. Only an explicit status or an issued token counts.
     *
     * @return array{state:string, token:string} state is successful, failed or pending
     */
    public function status(string $reference, string $txRef = ''): array
    {
        foreach (array_filter([$reference, $txRef]) as $lookup) {
            $reply = $this->client->billPaymentStatus($lookup);
            $data = $reply['data'] ?? null;

            // Pending and failed orders come back without status "success", so judge the data itself.
            if (!is_array($data) || !$this->belongsTo($data, $reference, $txRef)) {
                continue;
            }

            return $this->read($data);
        }

        // Fallback: look for the order in the bill history.
        $history = $this->client->findBillPaymentsByReference($reference);
        $rows = $history['ok'] && is_array($history['data']) ? $history['data'] : [];
        $rows = is_array($rows['transactions'] ?? null) ? $rows['transactions'] : $rows;

        foreach (array_is_list($rows) ? $rows : [$rows] as $row) {
            if (is_array($row) && $this->belongsTo($row, $reference, $txRef)) {
                return $this->read($row);
            }
        }

        return ['state' => 'pending', 'token' => ''];
    }

    /** @return array{state:string, token:string} */
    private function read(array $data): array
    {
        $state = self::state((string) ($data['status'] ?? ''));
        $token = self::token($data);

        if ($state === 'pending' && $token !== '') {
            $state = 'successful';
        }

        return ['state' => $state, 'token' => $state === 'successful' ? $token : ''];
    }

    public static function state(string $status): string
    {
        return match (strtolower(trim($status))) {
            'success', 'successful', 'completed' => 'successful',
            'failed', 'failure', 'reversed'      => 'failed',
            default                              => 'pending',
        };
    }

    /** The meter token, wherever Flutterwave put it. Anything without 10 digits is not one. */
    public static function token(array $data): string
    {
        foreach (['recharge_token', 'token', 'extra'] as $field) {
            $value = $data[$field] ?? null;

            if (is_array($value)) {
                $value = $value['token'] ?? $value['recharge_token'] ?? null;
            }

            if (!is_string($value)) {
                continue;
            }

            $value = trim(preg_replace('/^\s*token\s*[:=]\s*/i', '', $value));

            if (strlen($value) <= 200 && preg_match_all('/\d/', $value) >= 10) {
                return $value;
            }
        }

        return '';
    }

    private function belongsTo(array $data, string $reference, string $txRef): bool
    {
        $customerReference = (string) ($data['customer_reference'] ?? '');

        if ($customerReference !== '') {
            return $customerReference === $reference;
        }

        $theirs = (string) ($data['tx_ref'] ?? '');

        return $theirs !== '' && ($theirs === $txRef || $theirs === $reference);
    }

    private function companyKey(string $name): ?string
    {
        foreach (self::COMPANIES as $key => [$pattern]) {
            if (preg_match($pattern, $name)) {
                return $key;
            }
        }

        return null;
    }

    private function meterType(string $name): string
    {
        return match (true) {
            (bool) preg_match('/post[\s-]?paid/i', $name) => 'Postpaid',
            (bool) preg_match('/pre[\s-]?paid/i', $name)  => 'Prepaid',
            default                                       => 'Meter',
        };
    }
}
