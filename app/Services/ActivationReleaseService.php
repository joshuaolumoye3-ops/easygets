<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A user asking to give a number back (cancel or expire).
 *
 * Order matters: deliver a code if one has arrived; otherwise the provider must
 * confirm it has released the number before any money is returned.
 */
class ActivationReleaseService
{
    public const REFUNDED = 'refunded';
    public const HAS_CODE = 'has_code';
    public const REFUSED = 'refused';
    public const CLOSED = 'closed';

    public function __construct(private ActivationProvider $provider, private ActivationRefundService $refunds)
    {
    }

    /**
     * @param string $as final status for the number: "cancelled" or "expired"
     * @return array{result:string,code:?string}
     */
    public function release(object $activation, string $as): array
    {
        if (!empty($activation->sms_code)) {
            return $this->result(self::HAS_CODE, $activation->sms_code);
        }

        if (!in_array(strtolower((string) $activation->status), ActivationRefundService::OPEN_STATUSES, true)) {
            return $this->result(self::CLOSED);
        }

        $state = $this->provider->state($activation);

        if ($state['code'] !== null) {
            if (!$this->refunds->complete($activation->id, $state['code'])) {
                return $this->result(self::CLOSED);
            }

            $this->provider->finish($activation);

            return $this->result(self::HAS_CODE, $state['code']);
        }

        // Past its lifetime, the number can no longer receive anything.
        $lapsed = $activation->expires_at && Carbon::parse($activation->expires_at)->isPast();

        if (!$state['dead'] && !$lapsed && !$this->provider->cancel($activation)) {
            return $this->result(self::REFUSED);
        }

        if ($this->refunds->close($activation->id, $as)) {
            return $this->result(self::REFUNDED);
        }

        // Someone else closed it first, or the wallet is missing.
        $current = DB::table('transactions')->where('id', $activation->id)->value('status');

        return $this->result(
            in_array($current, ActivationRefundService::OPEN_STATUSES, true) ? self::REFUSED : self::CLOSED
        );
    }

    private function result(string $result, ?string $code = null): array
    {
        return ['result' => $result, 'code' => $code];
    }
}
