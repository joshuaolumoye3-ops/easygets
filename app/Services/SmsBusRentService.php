<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SmsBusRentService
{
    private const BASE_URL = 'https://api.sms-bus.com';

    public function areas(): array
    {
        return $this->request('/v1/rent/list/area');
    }

    public function rent(string $areaCode, int $months): array
    {
        return $this->request('/v1/rent/get/number', [
            'area_code' => $areaCode,
            'time' => $months,
        ]);
    }

    public function renew(string $areaCode, string $mobileNumber, int $months): array
    {
        return $this->request('/v1/rent/renew/number', [
            'area_code' => $areaCode,
            'mobile_number' => $mobileNumber,
            'time' => $months,
        ]);
    }

    public function messages(string $areaCode, string $mobileNumber, int $page = 1, int $pageSize = 20): array
    {
        return $this->request('/v1/rent/list/sms', [
            'area_code' => $areaCode,
            'mobile_number' => $mobileNumber,
            'page_num' => $page,
            'page_size' => $pageSize,
        ]);
    }

    public function setRemark(string $areaCode, string $mobileNumber, string $remark): array
    {
        return $this->request('/v1/rent/change/remark', [
            'area_code' => $areaCode,
            'mobile_number' => $mobileNumber,
            'remark' => $remark,
        ]);
    }

    public function cancel(string $providerOrderId): bool
    {
        $this->request('/v1/rent/cancel/order', [
            'order_id' => $providerOrderId,
        ]);
        return true;
    }

    private function request(string $path, array $parameters = []): array
    {
        $token = config('services.smsbus.token');
        if (!$token) {
            throw new RuntimeException('SMS-Bus is not configured.');
        }

        $response = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->get(self::BASE_URL . $path, ['token' => $token] + $parameters);

        $payload = $response->json();
        if (!$response->successful() || !is_array($payload) || (int) ($payload['code'] ?? 0) !== 200) {
            if (($response->successful() || $response->clientError()) && is_array($payload) && isset($payload['code']) && (int) $payload['code'] !== 200) {
                throw new SmsBusRentRejectedException($payload['message'] ?? 'SMS-Bus rejected the request.');
            }

            throw new RuntimeException($payload['message'] ?? 'SMS-Bus request response was not conclusive.');
        }

        return is_array($payload['data'] ?? null) ? $payload['data'] : [];
    }
}