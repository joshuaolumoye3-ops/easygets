<?php

namespace App\Http\Controllers;

use App\Support\PublicText;
use App\Support\LogAccountVault;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Helpers\MoreThanPanelHelper;
use App\Helpers\SmsBowerHelper;
use Illuminate\Support\Facades\Auth;
use App\Models\SmsBusRental;
use App\Services\ActivationRefundService;
use App\Services\ActivationReleaseService;
use App\Services\SmsBusRentPricing;

class HistoryController extends Controller
{
    protected $mtpHelper;

    public function __construct()
    {
        $this->mtpHelper = new MoreThanPanelHelper();
    }

    public function index(SmsBusRentPricing $rentalPricing)
    {
        $userId           = Auth::check() ? Auth::id() : null;
        $newActivationId  = session()->pull('new_activation');
        $newSocialBoostId = session()->pull('new_social_boost');

        $activations = \App\Models\Transaction::where('user_id', $userId)
            ->whereIn('type', ['activation', 'otp'])
            ->whereNotNull('request_id')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($activation) {
                $amount      = is_numeric($activation->amount) ? $activation->amount : 0;
                $createdAt   = $activation->created_at ? Carbon::parse($activation->created_at) : now();
                $countryCode = $activation->country_code ?? 'xx';
                return [
                    'id'            => $activation->id,
                    'request_id'    => $activation->request_id ?? '',
                    'number'        => $activation->phone ?? '',
                    'service_name'  => PublicText::clean($activation->service_name ?? $activation->provider ?? ''),
                    'service_logo'  => $activation->service_logo ?? '',
                    'country_name'  => $activation->country_name ?? 'Unknown',
                    'country_code'  => $countryCode,
                    'flag'          => strtolower($countryCode),
                    'amount'        => '₦' . number_format($amount, 2),
                    'status'        => $this->getStatusLabel($activation->status ?? ''),
                    'raw_status'    => $activation->status ?? '',
                    'sms_code'      => $activation->sms_code ?? '',
                    'date'          => $createdAt->format('M d, Y h:i A'),
                    'provider'      => $this->normalizeProvider(strtolower($activation->channel ?? 'provider3')),
                    'expires_at'    => $activation->expires_at ?? null,
                    'operator_name' => $activation->operator_name ?? '',
                ];
            });

        $socialBoosts = DB::table('transactions')
            ->where('user_id', $userId)
            ->whereIn('type', ['social_boost', 'smm'])
            ->whereNotNull('request_id')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($boost) {
                $responseData = json_decode($boost->response, true) ?? [];
                return [
                    'id'               => $boost->id,
                    'reference'        => $boost->reference,
                    'request_id'       => $boost->request_id,
                    'service_name'     => PublicText::clean($boost->service_name ?? $boost->provider) ?: 'Social Boost',
                    'service_logo'     => $boost->service_logo ?? '🚀',
                    'category'         => $responseData['category'] ?? 'Social Media',
                        'provider_label'   => PublicText::clean($responseData['provider_label'] ?? 'Server 1'),
                    'link'             => $responseData['link'] ?? $boost->account ?? null,
                    'quantity'         => $responseData['quantity'] ?? 0,
                    'start_count'      => $responseData['start_count'] ?? null,
                    'remains'          => $responseData['remains'] ?? null,
                    'amount'           => '₦' . number_format($boost->amount, 2),
                    'status'           => $this->getSocialStatusLabel($boost->status),
                    'raw_status'       => $boost->status,
                    'date'             => Carbon::parse($boost->created_at)->format('M d, Y h:i A'),
                    'service_type'     => $responseData['service_type'] ?? 'Default',
                    'mtp_status'       => $responseData['mtp_status'] ?? null,
                    'refill_available' => $responseData['refill'] ?? false,
                    'can_cancel'       => $responseData['cancel'] ?? false,
                ];
            });

        $rentalPricingSettings = $rentalPricing->settings();
        $rentals = SmsBusRental::where('user_id', $userId)
            ->latest()
            ->get()
            ->map(fn (SmsBusRental $rental) => [
                'id' => $rental->id,
                'area_code' => $rental->area_code,
                'area_name' => $rental->area_name,
                'dialing_code' => $rental->dialing_code,
                'mobile_number' => $rental->mobile_number,
                'purpose' => $rental->purpose,
                'months' => $rental->months,
                'monthly_price' => $rentalPricing->monthlyPrice((float) $rental->unit_price, $rentalPricingSettings),
                'amount' => number_format((float) $rental->amount, 2),
                'status' => $rental->status,
                'remark' => $rental->remark,
                'expires_at' => $rental->expires_at?->toIso8601String(),
                'keep_at' => $rental->keep_at?->toIso8601String(),
                'created_at' => $rental->created_at?->format('M d, Y h:i A'),
                'cancel_deadline' => $rental->created_at?->copy()->addMinutes(15)->toIso8601String(),
                'can_cancel' => $rental->status === 'active'
                    && $rental->provider_order_id
                    && $rental->created_at
                    && now()->lessThanOrEqualTo($rental->created_at->copy()->addMinutes(15)),
                'renew_url' => route('smsbus-rent.renew', $rental),
                'messages_url' => route('smsbus-rent.messages', $rental),
                'remark_url' => route('smsbus-rent.remark', $rental),
                'cancel_url' => route('smsbus-rent.cancel', $rental),
            ]);

        return view('users.history', [
            'activations'       => $activations,
            'socialBoosts'      => $socialBoosts,
            'rentals'           => $rentals,
            'newActivationId'   => $newActivationId,
            'newSocialBoostId'  => $newSocialBoostId,
            'logs'              => $this->fetchLogsForUser($userId),
            'esims'             => $this->fetchEsimsForUser($userId),
            'giftcards'         => $this->fetchGiftcardsForUser($userId),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // GET SMS CODE
    // ═══════════════════════════════════════════════════════════

    public function getSmsCode(Request $request)
    {
        return $this->getSms($request);
    }

    public function getSms(Request $request)
    {
        $request->validate(['activation_id' => 'required|integer']);

        try {
            $userId     = Auth::check() ? Auth::id() : null;
            $activation = DB::table('transactions')
                ->where('id', $request->activation_id)
                ->where('user_id', $userId)
                ->where('type', 'activation')
                ->first();

            if (!$activation) {
                return response()->json(['success' => false, 'message' => 'Activation not found'], 404);
            }

            if ($activation->sms_code) {
                return response()->json(['success' => true, 'sms_code' => $activation->sms_code, 'status' => 'completed']);
            }

            $status = strtolower((string) $activation->status);

            // Closed (expired, cancelled, refunded, failed): nothing to fetch and nothing to pay.
            if (!in_array($status, [...ActivationRefundService::OPEN_STATUSES, ...ActivationRefundService::DELIVERED_STATUSES], true)) {
                return $this->closedActivationResponse();
            }

            if ($activation->expires_at && Carbon::parse($activation->expires_at)->isPast()) {
                if ($this->refunds()->expireAndRefund($activation->id)) {
                    return response()->json(['success' => false, 'status' => 'expired', 'message' => 'Activation expired and refunded']);
                }

                return $this->closedActivationResponse();
            }

            $provider = $this->normalizeProvider(strtolower($activation->channel ?? 'provider3'));

            if ($provider === 'provider2') {
                return $this->fetchSmsSmsBower($activation);
            } elseif ($provider === 'provider3') {
                return $this->fetchSmsBus($activation);
            } elseif ($provider === 'provider1') {
                return $this->fetchSms5sim($activation);
            }

            return response()->json(['success' => false, 'message' => 'Unknown provider'], 400);
        } catch (\Exception $e) {
            Log::error('Error fetching SMS', ['error' => $e->getMessage(), 'activation_id' => $request->activation_id]);
            return response()->json(['success' => false, 'message' => 'Error checking SMS'], 500);
        }
    }

    private function refunds(): ActivationRefundService
    {
        return app(ActivationRefundService::class);
    }

    /** The screen stops polling on status "expired". */
    private function closedActivationResponse()
    {
        return response()->json(['success' => false, 'status' => 'expired', 'message' => 'This activation is closed']);
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER 2 — SMSBower SMS fetching
    // ═══════════════════════════════════════════════════════════

    private function fetchSmsSmsBower($activation)
    {
        try {
            $statusResponse = SmsBowerHelper::getStatus((string) $activation->request_id);

            Log::info('SMSBower getStatus response', [
                'activation_id' => $activation->id,
                'request_id'    => $activation->request_id,
                'response'      => $statusResponse,
            ]);

            // SMS received
            $code = SmsBowerHelper::parseSmsCode($statusResponse);
            if ($code !== null) {
                if (!$this->refunds()->complete($activation->id, (string) $code)) {
                    return $this->closedActivationResponse();
                }

                // Finish the activation on SMSBower
                try {
                    SmsBowerHelper::finishActivation((string) $activation->request_id);
                } catch (\Exception $e) {
                    Log::warning('SMSBower finish activation failed', ['error' => $e->getMessage()]);
                }

                return response()->json(['success' => true, 'sms_code' => $code, 'status' => 'completed']);
            }

            // Cancelled on provider side
            if ($statusResponse === 'STATUS_CANCEL') {
                $this->refunds()->expireAndRefund($activation->id);
                return response()->json(['success' => false, 'status' => 'expired', 'message' => 'This activation was cancelled']);
            }

            // Still waiting
            return response()->json(['success' => false, 'status' => 'pending', 'message' => 'Waiting for SMS']);
        } catch (\Exception $e) {
            Log::error('SMSBower SMS fetch error', ['error' => $e->getMessage(), 'request_id' => $activation->request_id]);
            return response()->json(['success' => false, 'message' => 'Error fetching SMS', 'status' => 'pending'], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER 3 — SMS-Bus SMS fetching (was provider2)
    // ═══════════════════════════════════════════════════════════

    private function fetchSmsBus($activation)
    {
        $token = env('SMSBUS_TOKEN');
        if (!$token) {
            return response()->json(['success' => false, 'message' => 'Service token not configured'], 500);
        }

        try {
            $response = Http::timeout(15)->withOptions(['verify' => false])
                ->get('https://sms-bus.com/api/control/get/sms', [
                    'token'      => $token,
                    'request_id' => $activation->request_id,
                ]);

            if ($response->failed()) {
                return response()->json(['success' => false, 'status' => 'pending', 'message' => 'Service temporarily unavailable'], 500);
            }

            $data = $response->json();

            if (isset($data['code']) && $data['code'] === 200 && isset($data['data']) && !empty($data['data'])) {
                $smsCode = $data['data'];
                if (!$this->refunds()->complete($activation->id, (string) $smsCode)) {
                    return $this->closedActivationResponse();
                }
                return response()->json(['success' => true, 'sms_code' => $smsCode, 'status' => 'completed']);
            }

            if (isset($data['code']) && $data['code'] === 50101) {
                return response()->json(['success' => false, 'status' => 'pending', 'message' => 'Waiting for SMS']);
            }

            if (isset($data['code']) && $data['code'] === 50102) {
                $this->refunds()->expireAndRefund($activation->id);
                return response()->json(['success' => false, 'status' => 'expired', 'message' => 'Number expired or released']);
            }

            return response()->json(['success' => false, 'status' => 'pending', 'message' => 'SMS not received yet']);
        } catch (\Exception $e) {
            Log::error('SMS-Bus SMS fetch error', ['error' => $e->getMessage(), 'request_id' => $activation->request_id]);
            return response()->json(['success' => false, 'message' => 'Error fetching SMS', 'status' => 'pending'], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER 1 — 5sim SMS fetching
    // ═══════════════════════════════════════════════════════════

    private function fetchSms5sim($activation)
    {
        $token = env('FIVESIM_TOKEN');
        try {
            $response = Http::timeout(15)
                ->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])
                ->withOptions(['verify' => false])
                ->get("https://5sim.net/v1/user/check/{$activation->request_id}");

            $data = $response->json();

            if (isset($data['sms']) && !empty($data['sms']) && is_array($data['sms'])) {
                $smsData = $data['sms'][0] ?? null;
                if ($smsData && isset($smsData['code'])) {
                    $code = $smsData['code'];
                    if (!$this->refunds()->complete($activation->id, (string) $code)) {
                        return $this->closedActivationResponse();
                    }
                    try {
                        Http::timeout(10)->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])
                            ->withOptions(['verify' => false])
                            ->get("https://5sim.net/v1/user/finish/{$activation->request_id}");
                    } catch (\Exception $e) {
                        Log::warning('Failed to finish 5sim activation', ['error' => $e->getMessage()]);
                    }
                    return response()->json(['success' => true, 'sms_code' => $code, 'status' => 'completed']);
                }
            }

            $status = $data['status'] ?? 'PENDING';
            if ($status === 'CANCELED' || $status === 'TIMEOUT') {
                $this->refunds()->expireAndRefund($activation->id);
                return response()->json(['success' => false, 'status' => 'expired', 'message' => 'Activation expired']);
            }

            return response()->json(['success' => false, 'status' => 'pending', 'message' => 'Waiting for SMS']);
        } catch (\Exception $e) {
            Log::error('5sim SMS fetch error', ['error' => $e->getMessage(), 'request_id' => $activation->request_id]);
            return response()->json(['success' => false, 'message' => 'Error fetching SMS', 'status' => 'pending'], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // SOCIAL BOOST STATUS
    // ═══════════════════════════════════════════════════════════

    public function getSocialStatus(Request $request)
    {
        $request->validate(['transaction_id' => 'required|integer']);

        try {
            $transaction = DB::table('transactions')
                ->where('id', $request->transaction_id)
                ->where('user_id', auth()->id())
                ->where('type', 'social_boost')
                ->first();

            if (!$transaction) {
                return response()->json(['success' => false, 'message' => 'Transaction not found'], 404);
            }

            if (empty($transaction->request_id)) {
                return response()->json(['success' => false, 'message' => 'Order ID not found', 'status' => $transaction->status]);
            }

            $responseData = json_decode($transaction->response, true) ?? [];
            $providerSlug = $responseData['smm_provider'] ?? 'morethanpanel';
            $helper       = $providerSlug === 'fivesmm' ? new \App\Helpers\FiveSmmHelper() : $this->mtpHelper;

            $statusResponse = $helper->getOrderStatus($transaction->request_id);

            if (!$statusResponse || isset($statusResponse['error'])) {
                return response()->json(['success' => false, 'message' => 'Unable to fetch status', 'status' => $transaction->status]);
            }

            $mtpStatus   = $statusResponse['status'] ?? 'Pending';
            $localStatus = $helper->mapStatus($mtpStatus);
            if ($localStatus === 'completed') $localStatus = 'success';

            DB::table('transactions')->where('id', $transaction->id)->update([
                'status'     => $localStatus,
                'response'   => json_encode(array_merge(
                    json_decode($transaction->response, true) ?? [],
                    [
                        'mtp_status'   => $mtpStatus,
                        'start_count'  => $statusResponse['start_count'] ?? null,
                        'remains'      => $statusResponse['remains'] ?? null,
                        'charge'       => $statusResponse['charge'] ?? null,
                        'last_checked' => now()->toIso8601String(),
                    ]
                )),
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully',
                'data'    => [
                    'mtp_status'   => $mtpStatus,
                    'local_status' => $localStatus,
                    'start_count'  => $statusResponse['start_count'] ?? null,
                    'remains'      => $statusResponse['remains'] ?? null,
                    'charge'       => $statusResponse['charge'] ?? null,
                    'status_label' => $this->getSocialStatusLabel($localStatus),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching social boost status', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Error checking status', 'status' => 'pending'], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // CANCEL ACTIVATION
    // ═══════════════════════════════════════════════════════════

    public function cancelActivation(Request $request)
    {
        $request->validate(['activation_id' => 'required|integer']);

        try {
            $activation = $this->ownActivation((int) $request->activation_id);

            if (!$activation) {
                return response()->json(['success' => false, 'message' => 'Activation not found'], 404);
            }

            $outcome = app(ActivationReleaseService::class)->release($activation, 'cancelled');

            if ($outcome['result'] === ActivationReleaseService::REFUNDED) {
                return response()->json([
                    'success' => true,
                    'message' => 'Activation cancelled successfully. ₦' . number_format($activation->amount, 2) . ' has been refunded to your wallet.',
                ]);
            }

            return $this->releaseRefused($outcome);
        } catch (\Exception $e) {
            Log::error('Error in cancelActivation', ['error' => $e->getMessage(), 'activation_id' => $request->activation_id]);

            return response()->json(['success' => false, 'message' => 'An error occurred while cancelling', 'status' => 'pending'], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // EXPIRE ACTIVATION
    // ═══════════════════════════════════════════════════════════

    public function expireActivation(Request $request)
    {
        $request->validate(['activation_id' => 'required|integer']);

        try {
            $activation = $this->ownActivation((int) $request->activation_id);

            if (!$activation) {
                return response()->json(['success' => false, 'message' => 'Activation not found'], 404);
            }

            $outcome = app(ActivationReleaseService::class)->release($activation, 'expired');

            if ($outcome['result'] === ActivationReleaseService::REFUNDED) {
                return response()->json(['success' => true, 'status' => 'expired', 'message' => 'Activation expired and refunded']);
            }

            return $this->releaseRefused($outcome);
        } catch (\Exception $e) {
            Log::error('Error expiring activation', ['error' => $e->getMessage(), 'activation_id' => $request->activation_id]);

            return response()->json(['success' => false, 'message' => 'Error expiring activation'], 500);
        }
    }

    private function ownActivation(int $id): ?object
    {
        return DB::table('transactions')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->where('type', 'activation')
            ->first();
    }

    private function releaseRefused(array $outcome)
    {
        $message = match ($outcome['result']) {
            ActivationReleaseService::HAS_CODE => "Your SMS has already arrived (code: {$outcome['code']}), so this number cannot be cancelled.",
            ActivationReleaseService::REFUSED => 'The provider has not released this number yet, so nothing was refunded. Please try again in a minute or two. If no SMS arrives, you will be refunded automatically.',
            default => 'This activation is already closed.',
        };

        return response()->json(['success' => false, 'message' => $message], 400);
    }

    // ═══════════════════════════════════════════════════════════
    // PRIVATE — logs & eSIMs
    // ═══════════════════════════════════════════════════════════

    private function fetchLogsForUser($userId)
    {
        return \App\Models\Transaction::where('user_id', $userId)
            ->where('type', 'logs')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($t) {
                $response = is_array($t->response) ? $t->response : (json_decode($t->response, true) ?? []);

                $country     = null;
                $countryCode = null;
                $productId   = $response['product']['id'] ?? null;
                if ($productId) {
                    try {
                        $p = \App\Models\Product::find($productId);
                        if ($p) { $country = $p->country ?? null; $countryCode = $p->country_code ?? null; }
                    } catch (\Throwable $e) {}
                }

                $credentials = [];
                if (!empty($response['encrypted_accounts']) && is_array($response['encrypted_accounts'])) {
                    $credentials = LogAccountVault::open($response['encrypted_accounts']);
                } elseif (!empty($response['credentials']) && is_array($response['credentials'])) {
                    $credentials = array_values($response['credentials']);
                } elseif (!empty($response['login_details'])) {
                    $credentials = [trim($response['login_details'])];
                }

                $fulfilledCount = count(array_filter($credentials, fn ($v) => trim((string) $v) !== ''));
                $quantity       = max(1, intval($response['quantity'] ?? ($fulfilledCount ?: 1)));
                $serviceName = trim((string) ($t->service_name ?? $t->recipient ?? ''));
                if ($serviceName === '' || in_array(strtolower($serviceName), ['logs', 'logs service', 'logs purchase'], true)) {
                    $serviceName = 'Marketplace';
                }

                return [
                    'id'             => $t->id,
                    'reference'      => $t->reference,
                    'service_name'   => $serviceName,
                    'product_name'   => $response['product']['name'] ?? $response['product_name'] ?? null,
                    'amount'         => '₦' . number_format($t->amount ?? 0, 2),
                    'status'         => ucfirst($t->status ?? 'pending'),
                    'date'           => \Carbon\Carbon::parse($t->created_at)->format('M d, Y h:i A'),
                    'login_details'  => $response['login_details'] ?? null,
                    'credentials'    => $credentials,
                    'quantity'       => $quantity,
                    'fulfilled_count'=> $fulfilledCount,
                    'notes'          => $response['notes'] ?? null,
                    'country'        => $country,
                    'country_code'   => $countryCode,
                    'provider_label' => 'EasyGets',
                    'provider_status'=> $response['provider_status'] ?? null,
                    'provider_order_id' => $response['provider_order_id'] ?? null,
                    'can_check_status' => strtolower((string) $t->status) === 'pending'
                        && !empty($t->idempotency_key),
                    'check_status_url' => !empty($t->idempotency_key)
                        ? route('logs.check-status', $t->id)
                        : null,
                ];
            });
    }

    private function fetchEsimsForUser($userId)
    {
        $transactions = \App\Models\Transaction::where('user_id', $userId)
            ->where('type', 'esim')
            ->with('esimUpload')
            ->orderBy('created_at', 'desc')
            ->get();

        if ($transactions->isEmpty()) return collect([]);

        $decoded = $transactions->map(function ($t) {
            $response = is_array($t->response) ? $t->response : (json_decode($t->response, true) ?? []);
            return ['txn' => $t, 'response' => $response];
        });

        $namesNeedingCode = $decoded
            ->filter(fn ($pair) => empty($pair['response']['country_code'] ?? null))
            ->map(fn ($pair) => $pair['response']['country'] ?? $pair['txn']->provider ?? null)
            ->filter()->unique()->values();

        $codeMap = [];
        if ($namesNeedingCode->isNotEmpty()) {
            $codeMap = \App\Models\EsimCountry::whereIn('country_name', $namesNeedingCode)
                ->pluck('country_code', 'country_name')->toArray();
        }

        return $decoded->map(function ($pair) use ($codeMap) {
            $t        = $pair['txn'];
            $response = $pair['response'];

            $countryName = $response['country'] ?? $t->provider ?? 'Unknown';
            $countryCode = $response['country_code'] ?? ($codeMap[$countryName] ?? null);
            $packageName = $response['package'] ?? null;
            $validity    = $response['validity'] ?? null;

            $imageUrls = [];
            if ($t->esimUpload) {
                $rawImages = $t->esimUpload->images;
                if (is_string($rawImages)) $rawImages = json_decode($rawImages, true) ?? [];
                $rawImages = is_array($rawImages) ? $rawImages : [];
                foreach ($rawImages as $img) {
                    if (empty($img)) continue;
                    $img = str_replace(['\\/', '\\'], '/', $img);
                    $img = ltrim($img, '/');
                    if (str_starts_with($img, 'storage/')) {
                        $imageUrls[] = \Illuminate\Support\Facades\Storage::disk('public')->url(substr($img, strlen('storage/')));
                    } elseif (str_starts_with($img, 'uploads/')) {
                        $imageUrls[] = asset($img);
                    } else {
                        $imageUrls[] = \Illuminate\Support\Facades\Storage::disk('public')->url($img);
                    }
                }
            }

            $isFulfilled = (bool) $t->esimUpload;
            $rawStatus   = $isFulfilled ? 'success' : strtolower($t->status ?? 'pending');

            return [
                'id'           => $t->id,
                'reference'    => $t->reference,
                'country_name' => $countryName,
                'country_code' => $countryCode ? strtolower($countryCode) : null,
                'package'      => $packageName,
                'validity'     => $validity,
                'amount'       => '₦' . number_format($t->amount ?? 0, 2),
                'status'       => $this->getEsimStatusLabel($rawStatus),
                'raw_status'   => $rawStatus,
                'date'         => Carbon::parse($t->created_at)->format('M d, Y h:i A'),
                'esim_upload'  => $t->esimUpload ? [
                    'number'  => $t->esimUpload->number,
                    'details' => $t->esimUpload->details,
                    'images'  => $imageUrls,
                    'link'    => $t->esimUpload->link,
                ] : null,
            ];
        })->values();
    }

    private function fetchGiftcardsForUser($userId)
    {
        try {
            return \App\Models\GiftcardOrder::where('user_id', $userId)
                ->orderBy('created_at', 'desc')
                ->limit(100)
                ->get()
                ->map(fn ($o) => [
                    'id'         => $o->id,
                    'reference'  => $o->reference,
                    'type'       => $o->type,
                    'title'      => $o->title,
                    'image'      => $o->image_url,
                    'amount'     => '₦' . number_format((float) ($o->type === 'sell' ? ($o->payout_ngn ?? $o->total_ngn) : $o->total_ngn), 2),
                    'status'     => $o->statusLabel(),
                    'raw_status' => $o->status,
                    'failure_reason' => $this->giftcardFailureReason($o->reject_reason, $o->type, $o->status),
                    'date'       => $o->created_at->format('M d, Y h:i A'),
                ])->values();
        } catch (\Throwable $e) {
            return collect([]);
        }
    }

    private function giftcardFailureReason(?string $reason, string $type, string $status): ?string
    {
        if (!in_array($status, ['failed', 'rejected', 'refunded'], true)) {
            return null;
        }

        $reason = trim(strip_tags((string) $reason));
        $reason = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reason) ?? '';
        $reason = preg_replace('/https?:\/\/\S+/i', '', $reason) ?? '';
        $reason = preg_replace('/\b(?:token|secret|api[_ -]?key|authorization)\s*[:=]\s*\S+/i', '[redacted]', $reason) ?? '';
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');

        if ($reason === '') {
            if ($type === 'buy') {
                return $status === 'refunded'
                    ? 'The purchase could not be completed. The amount has been returned to your wallet.'
                    : 'The purchase could not be completed. No gift card was delivered.';
            }

            return $status === 'rejected'
                ? 'Your card could not be accepted. Please review the card details and images before submitting again.'
                : 'Your card sale could not be completed. Please contact support if you need help.';
        }

        return \Illuminate\Support\Str::limit($reason, 240, '');
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    /**
     * Normalize channel field → internal provider slug
     * Old data (channel='provider2') now maps to 'provider3' (SMS-Bus)
     * New data (channel='provider2') stores SMSBower
     * We distinguish by looking at the provider column too if needed.
     *
     * Strategy:
     * - 'provider1' | '5sim'       → provider1
     * - 'provider2'                → provider2  (SMSBower — new)
     * - 'provider3' | 'sms-bus' | 'smsbus' → provider3 (SMS-Bus — old)
     *
     * NOTE: Old rows that had channel='provider2' for SMS-Bus will now be
     * treated as provider3 — but since we changed the channel value when
     * saving SMS-Bus orders to 'provider3', existing old rows need a one-time
     * migration (see migration file). For now we use the 'provider' column
     * value as a fallback differentiator.
     */
    public function normalizeProvider(?string $channel): string
    {
        $channel = strtolower($channel ?? 'provider3');

        if ($channel === 'provider1' || $channel === '5sim') return 'provider1';
        if ($channel === 'provider2') return 'provider2';   // SMSBower
        if ($channel === 'provider3' || $channel === 'sms-bus' || $channel === 'smsbus') return 'provider3';

        return 'provider3'; // safe default for legacy rows
    }

    private function getStatusLabel(string $status): string
    {
        $labels = [
            'pending'   => 'Waiting for SMS',
            'completed' => 'Completed',
            'success'   => 'Completed',
            'expired'   => 'Expired',
            'cancelled' => 'Cancelled',
            'failed'    => 'Failed',
        ];
        return $labels[$status] ?? ucfirst($status);
    }

    private function getSocialStatusLabel(string $status): string
    {
        $labels = [
            'pending'    => 'Processing',
            'processing' => 'In Progress',
            'success'    => 'Completed',
            'completed'  => 'Completed',
            'partial'    => 'Partial',
            'failed'     => 'Failed',
            'cancelled'  => 'Cancelled',
            'refunded'   => 'Refunded',
        ];
        return $labels[$status] ?? ucfirst($status);
    }

    private function getEsimStatusLabel(string $status): string
    {
        $labels = [
            'pending'   => 'Preparing',
            'success'   => 'Ready',
            'completed' => 'Ready',
            'failed'    => 'Failed',
            'cancelled' => 'Cancelled',
            'refunded'  => 'Refunded',
        ];
        return $labels[$status] ?? ucfirst($status);
    }
}
