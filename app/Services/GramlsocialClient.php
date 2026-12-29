<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GramlsocialClient
{
    public function products(int $page = 1, int $limit = 1000): array
    {
        return $this->request('GET', 'products', ['limit' => min(1000, $limit), 'page' => $page]);
    }

    public function product(string $productId): array
    {
        return $this->request('GET', 'products/' . rawurlencode($productId));
    }

    public function purchase(string $productId, int $quantity, string $idempotencyKey): array
    {
        return $this->request('POST', 'purchase', [], [
            'product_id' => $productId,
            'quantity' => $quantity,
        ], $idempotencyKey);
    }

    public function order(string $orderId): array
    {
        return $this->request('GET', 'orders/' . rawurlencode($orderId));
    }

    public function requestStatus(string $requestId): array
    {
        return $this->request('GET', 'request/status', ['request_id' => $requestId]);
    }

    private function request(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        ?string $idempotencyKey = null
    ): array {
        $apiKey = (string) config('services.gramlsocial.api_key');
        $baseUrl = rtrim((string) config('services.gramlsocial.base_url'), '/') . '/';

        if ($apiKey === '' || !str_starts_with($baseUrl, 'https://')) {
            throw new GramlsocialApiException(null);
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->withHeaders(['X-API-Key' => $apiKey])
            ->timeout(20)
            ->withOptions(['allow_redirects' => false]);

        if ($idempotencyKey !== null) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        try {
            $response = $method === 'POST'
                ? $request->post($path, $body)
                : $request->get($path, $query);
        } catch (ConnectionException) {
            throw new GramlsocialApiException(null, $method === 'POST');
        }

        if (!$response->successful()) {
            $status = $response->status();
            $confirmedRejection = in_array($status, [400, 401, 403, 404, 429], true);
            $uncertain = $method === 'POST' && !$confirmedRejection;
            throw new GramlsocialApiException($status, $uncertain);
        }

        $data = $response->json();
        if (!is_array($data)) {
            throw new GramlsocialApiException($response->status(), $method === 'POST');
        }

        return $data;
    }
}
