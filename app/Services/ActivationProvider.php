<?php

namespace App\Services;

use App\Helpers\SmsBowerHelper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to whichever provider issued a number.
 *
 * Errors are logged by type only, because SMS-Bus puts its token in the URL.
 */
class ActivationProvider
{
    /**
     * What the provider says about the number right now.
     * "dead" means the provider has already released it without a code.
     *
     * @return array{code:?string,dead:bool}
     */
    public function state(object $activation): array
    {
        $unknown = ['code' => null, 'dead' => false];
        $id = (string) $activation->request_id;

        try {
            switch ($this->name($activation)) {
                case 'smsbower':
                    $reply = SmsBowerHelper::getStatus($id);

                    return ['code' => SmsBowerHelper::parseSmsCode($reply), 'dead' => $reply === 'STATUS_CANCEL'];

                case '5sim':
                    $data = (array) $this->fiveSim("check/{$id}")->json();
                    $code = (string) ($data['sms'][0]['code'] ?? '');

                    return [
                        'code' => $code !== '' ? $code : null,
                        'dead' => in_array($data['status'] ?? '', ['CANCELED', 'TIMEOUT', 'BANNED'], true),
                    ];

                default:
                    $data = (array) $this->smsBus('get/sms', $id)->json();
                    $status = (int) ($data['code'] ?? 0);

                    return [
                        'code' => $status === 200 && !empty($data['data']) ? (string) $data['data'] : null,
                        'dead' => $status === 50102,
                    ];
            }
        } catch (\Throwable $e) {
            $this->log('status check', $activation, $e);

            return $unknown;
        }
    }

    /** True only when the provider confirms the number is cancelled. */
    public function cancel(object $activation): bool
    {
        $id = (string) $activation->request_id;

        try {
            switch ($this->name($activation)) {
                case 'smsbower':
                    return SmsBowerHelper::cancelActivation($id);

                case '5sim':
                    $response = $this->fiveSim("cancel/{$id}");

                    return $response->successful()
                        && in_array($response->json('status'), ['CANCELED', 'TIMEOUT', 'BANNED'], true);

                default:
                    // 50103: already closed. The caller has checked for a code first.
                    return in_array((int) $this->smsBus('cancel', $id)->json('code'), [200, 50103], true);
            }
        } catch (\Throwable $e) {
            $this->log('cancel', $activation, $e);

            return false;
        }
    }

    /** Tell the provider the code was received. Failure here is harmless. */
    public function finish(object $activation): void
    {
        $id = (string) $activation->request_id;

        try {
            match ($this->name($activation)) {
                'smsbower' => SmsBowerHelper::finishActivation($id),
                '5sim' => $this->fiveSim("finish/{$id}"),
                default => null,
            };
        } catch (\Throwable $e) {
            $this->log('finish', $activation, $e);
        }
    }

    private function name(object $activation): string
    {
        return match (strtolower((string) ($activation->channel ?? ''))) {
            'provider1', '5sim' => '5sim',
            'provider2' => 'smsbower',
            default => 'smsbus',
        };
    }

    private function fiveSim(string $path)
    {
        $token = config('services.5sim.token') ?: env('FIVESIM_TOKEN');

        return Http::timeout(15)
            ->withToken((string) $token)
            ->acceptJson()
            ->get("https://5sim.net/v1/user/{$path}");
    }

    private function smsBus(string $path, string $requestId)
    {
        return Http::timeout(15)->get("https://sms-bus.com/api/control/{$path}", [
            'token'      => config('services.smsbus.token') ?: env('SMSBUS_TOKEN'),
            'request_id' => $requestId,
        ]);
    }

    private function log(string $action, object $activation, \Throwable $e): void
    {
        Log::warning("Activation provider {$action} failed", [
            'activation_id' => $activation->id,
            'error'         => class_basename($e),
        ]);
    }
}
