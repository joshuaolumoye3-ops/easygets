<?php

namespace App\Http\Controllers;

use App\Helpers\PinHelper;
use App\Models\SmsBusRental;
use App\Services\SmsBusRentPricing;
use App\Services\SmsBusRentService;
use App\Services\SmsBusRentRejectedException;
use App\Support\PublicText;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SmsBusRentController extends Controller
{
    private const CANCELLATION_WINDOW_MINUTES = 15;

    public function index(Request $request, SmsBusRentService $smsBus, SmsBusRentPricing $pricing)
    {
        try {
            $areas = collect($smsBus->areas())->filter(fn ($area) => is_array($area)
                && !empty($area['area_code'])
                && (int) ($area['total'] ?? 0) > 0
                && (float) ($area['unit_price'] ?? 0) > 0)
                ->values();
        } catch (Throwable $e) {
            Log::warning('SMS-Bus rental area lookup failed', ['type' => class_basename($e)]);
            $areas = collect();
        }

        $pricingSettings = $pricing->settings();
        $areas = $areas->map(function (array $area) use ($pricing, $pricingSettings) {
            $unitPrice = (float) ($area['unit_price'] ?? 0);
            $area['monthly_price'] = $pricing->monthlyPrice($unitPrice / 100, $pricingSettings);
            return $area;
        })->filter(fn (array $area) => (float) ($area['monthly_price'] ?? 0) > 0)->values();

        $walletBalance = (float) ($request->user()->wallet?->balance ?? 0);
        return view('users.smsbus-rent-v2', compact('areas', 'walletBalance'));
    }

    public function store(Request $request, SmsBusRentService $smsBus, SmsBusRentPricing $pricing)
    {
        $data = $request->validate([
            'area_code' => ['required', 'string', 'max:8', 'regex:/^[A-Z0-9_-]+$/i'],
            'months' => ['required', 'integer', 'between:1,120'],
            'quoted_monthly_price' => ['required', 'numeric', 'gt:0'],
            'client_request_id' => ['required', 'uuid'],
            'pin' => ['required', 'digits:4'],
        ]);

        $user = $request->user();
        PinHelper::verifyPin($data['pin'], $user);

        $area = collect($smsBus->areas())->first(fn ($item) =>
            strtoupper((string) ($item['area_code'] ?? '')) === strtoupper($data['area_code'])
            && (int) ($item['total'] ?? 0) > 0
        );
        if (!$area) {
            return response()->json(['success' => false, 'message' => 'This area is no longer available. Refresh and choose another.'], 422);
        }

        $minimumMonths = max(1, (int) ($area['min_month'] ?? 1));
        if ($data['months'] < $minimumMonths) {
            return response()->json(['success' => false, 'message' => "This area requires at least {$minimumMonths} month(s)."], 422);
        }

        $providerUnitPrice = (float) $area['unit_price'] / 100;
        $monthlyPrice = $pricing->monthlyPrice($providerUnitPrice);
        if (abs((float) $data['quoted_monthly_price'] - $monthlyPrice) >= 0.01) {
            return response()->json([
                'success' => false,
                'code' => 'PRICE_CHANGED',
                'message' => 'Rental pricing changed while this page was open. Refresh the page to review the current price.',
            ], 409);
        }
        $amount = round($monthlyPrice * $data['months'], 2);
        if ($amount <= 0) {
            return response()->json(['success' => false, 'message' => 'Could not calculate the rental price.'], 422);
        }

        try {
            $rental = DB::transaction(function () use ($user, $data, $area, $providerUnitPrice, $amount) {
                $existing = SmsBusRental::where('user_id', $user->id)
                    ->where('client_request_id', $data['client_request_id'])->first();
                if ($existing) return $existing;

                $wallet = DB::table('wallets')->where('user_id', $user->id)->lockForUpdate()->first();
                if (!$wallet || (float) $wallet->balance < $amount) {
                    throw new RuntimeException('Insufficient wallet balance.');
                }

                DB::table('wallets')->where('id', $wallet->id)->decrement('balance', $amount);
                $balanceAfter = round((float) $wallet->balance - $amount, 2);
                $transactionId = DB::table('transactions')->insertGetId([
                    'reference' => 'RNT_' . strtoupper(Str::random(12)),
                    'user_id' => $user->id,
                    'type' => 'debit',
                    'channel' => 'SMS-Bus Rent',
                    'provider' => 'SMS-Bus',
                    'amount' => $amount,
                    'status' => 'processing',
                    'balance_after' => $balanceAfter,
                    'description' => 'SMS-Bus number rental (' . $data['months'] . ' month(s))',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $rental = SmsBusRental::create([
                    'user_id' => $user->id,
                    'transaction_id' => $transactionId,
                    'client_request_id' => $data['client_request_id'],
                    'area_code' => strtoupper($area['area_code']),
                    'area_name' => (string) ($area['area_title'] ?? $area['area_code']),
                    'purpose' => 'General use',
                    'months' => $data['months'],
                    'unit_price' => $providerUnitPrice,
                    'amount' => $amount,
                    'status' => 'processing',
                ]);

                DB::table('transactions')->where('id', $transactionId)->update([
                    'response' => json_encode(['sms_bus_rental_id' => $rental->id]),
                ]);

                return $rental;
            });
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => PublicText::clean($e->getMessage())], 422);
        } catch (QueryException $e) {
            $existing = SmsBusRental::where('user_id', $user->id)
                ->where('client_request_id', $data['client_request_id'])->first();
            if ($existing) return $this->rentalResponse($existing);
            throw $e;
        }

        if ($rental->status !== 'processing' || $rental->provider_order_id) {
            return $this->rentalResponse($rental);
        }

        try {
            $provider = $smsBus->rent($rental->area_code, $rental->months);
            if (empty($provider['order_id']) || empty($provider['mobile_number']) || empty($provider['expire_at'])) {
                throw new RuntimeException('SMS-Bus returned incomplete rental details.');
            }

            DB::transaction(function () use ($rental, $provider) {
                $rental->update([
                    'provider_order_id' => (string) $provider['order_id'],
                    'mobile_number' => (string) $provider['mobile_number'],
                    'dialing_code' => isset($provider['dialing_code']) ? (string) $provider['dialing_code'] : null,
                    'expires_at' => Carbon::parse($provider['expire_at'])->utc()->toDateTimeString(),
                    'keep_at' => !empty($provider['keep_at']) ? Carbon::parse($provider['keep_at'])->utc()->toDateTimeString() : null,
                    'status' => 'active',
                ]);
                DB::table('transactions')->where('id', $rental->transaction_id)->update([
                    'request_id' => (string) $provider['order_id'],
                    'phone' => (string) $provider['mobile_number'],
                    'status' => 'success',
                    'updated_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            Log::error('SMS-Bus rental purchase failed', [
                'rental_id' => $rental->id,
                'user_id' => $user->id,
                'type' => class_basename($e),
            ]);
            if ($e instanceof SmsBusRentRejectedException) {
                $this->refundFailedPurchase($rental);
                return response()->json(['success' => false, 'message' => 'This number could not be issued. Your wallet has been refunded.'], 502);
            }

            $rental->update(['status' => 'needs_attention']);
            return response()->json([
                'success' => false,
                'status' => 'needs_attention',
                'message' => 'We could not confirm this order. Your payment is being held safely; please contact support before retrying.',
                'redirect' => route('history', ['tab' => 'rentals']),
            ], 202);
        }

        return $this->rentalResponse($rental->fresh());
    }

    public function messages(Request $request, SmsBusRental $rental, SmsBusRentService $smsBus)
    {
        abort_unless($rental->user_id === $request->user()->id, 404);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        if (!$rental->mobile_number) return response()->json(['success' => false, 'message' => 'Rental is still processing.'], 409);

        try {
            $messages = $smsBus->messages($rental->area_code, $rental->mobile_number, $data['page'] ?? 1, 20);
            return response()->json(['success' => true, 'data' => $messages]);
        } catch (Throwable $e) {
            Log::warning('SMS-Bus rental inbox lookup failed', ['rental_id' => $rental->id, 'type' => class_basename($e)]);
            return response()->json(['success' => false, 'message' => 'Unable to load messages right now.'], 502);
        }
    }

    public function remark(Request $request, SmsBusRental $rental, SmsBusRentService $smsBus)
    {
        abort_unless($rental->user_id === $request->user()->id, 404);
        $data = $request->validate(['remark' => ['nullable', 'string', 'max:200']]);

        try {
            $smsBus->setRemark($rental->area_code, $rental->mobile_number, $data['remark'] ?? '');
            $rental->update(['remark' => $data['remark'] ?? null]);
            return response()->json(['success' => true]);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Unable to update the number note.'], 502);
        }
    }

    public function renew(Request $request, SmsBusRental $rental, SmsBusRentService $smsBus, SmsBusRentPricing $pricing)
    {
        abort_unless($rental->user_id === $request->user()->id, 404);
        $data = $request->validate(['months' => ['required', 'integer', 'between:1,120'], 'pin' => ['required', 'digits:4']]);
        PinHelper::verifyPin($data['pin'], $request->user());

        if (!$rental->mobile_number || !$rental->keep_at || now()->greaterThan($rental->keep_at) || $rental->status !== 'active') {
            return response()->json(['success' => false, 'message' => 'This number can no longer be renewed.'], 422);
        }

        $monthlyPrice = $pricing->monthlyPrice((float) $rental->unit_price);
        $amount = round($monthlyPrice * $data['months'], 2);
        $transactionId = null;
        try {
            DB::transaction(function () use ($request, $rental, $amount, $data, &$transactionId) {
                $lockedRental = SmsBusRental::where('id', $rental->id)->lockForUpdate()->firstOrFail();
                if ($lockedRental->status !== 'active' || !$lockedRental->keep_at || now()->greaterThan($lockedRental->keep_at)) {
                    throw new RuntimeException('This rental is already being renewed or can no longer be renewed.');
                }

                $wallet = DB::table('wallets')->where('user_id', $request->user()->id)->lockForUpdate()->first();
                if (!$wallet || (float) $wallet->balance < $amount) throw new RuntimeException('Insufficient wallet balance.');
                DB::table('wallets')->where('id', $wallet->id)->decrement('balance', $amount);
                $lockedRental->update(['status' => 'renewing']);
                $transactionId = DB::table('transactions')->insertGetId([
                    'reference' => 'REN_' . strtoupper(Str::random(12)),
                    'user_id' => $request->user()->id,
                    'type' => 'debit',
                    'channel' => 'SMS-Bus Rent Renewal',
                    'provider' => 'SMS-Bus',
                    'amount' => $amount,
                    'status' => 'processing',
                    'balance_after' => round((float) $wallet->balance - $amount, 2),
                    'description' => 'SMS-Bus rental renewal (' . $data['months'] . ' month(s))',
                    'response' => json_encode(['sms_bus_rental_id' => $lockedRental->id]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            $provider = $smsBus->renew($rental->area_code, $rental->mobile_number, $data['months']);
            if (empty($provider['expire_at'])) throw new RuntimeException('SMS-Bus returned incomplete renewal details.');
            DB::transaction(function () use ($rental, $provider, $transactionId, $amount, $data) {
                $rental->update([
                    'provider_order_id' => (string) ($provider['order_id'] ?? $rental->provider_order_id),
                    'expires_at' => Carbon::parse($provider['expire_at'])->utc()->toDateTimeString(),
                    'keep_at' => !empty($provider['keep_at']) ? Carbon::parse($provider['keep_at'])->utc()->toDateTimeString() : null,
                    'months' => $rental->months + $data['months'],
                    'amount' => (float) $rental->amount + $amount,
                    'status' => 'active',
                ]);
                DB::table('transactions')->where('id', $transactionId)->update(['status' => 'success', 'updated_at' => now()]);
            });
            return response()->json(['success' => true, 'expires_at' => $rental->fresh()->expires_at?->toIso8601String()]);
        } catch (Throwable $e) {
            if ($transactionId && $e instanceof SmsBusRentRejectedException) {
                $this->refundTransaction($transactionId, $request->user()->id, $amount, 'Rejected SMS-Bus rental renewal', $rental->id);
                $rental->update(['status' => 'active']);
            } elseif ($transactionId) {
                $rental->update(['status' => 'needs_attention']);
                Log::warning('SMS-Bus renewal response requires reconciliation', ['rental_id' => $rental->id, 'transaction_id' => $transactionId]);
                return response()->json(['success' => false, 'message' => 'We could not confirm the request. Your payment is held safely; contact support before retrying.'], 202);
            }
            Log::warning('SMS-Bus rental renewal failed', ['rental_id' => $rental->id, 'type' => class_basename($e)]);
            return response()->json(['success' => false, 'message' => $transactionId ? 'The renewal was not accepted and your wallet has been refunded.' : ($e instanceof RuntimeException ? $e->getMessage() : 'Renewal failed.')], $transactionId ? 502 : 422);
        }
    }

    public function cancel(Request $request, SmsBusRental $rental, SmsBusRentService $smsBus)
    {
        abort_unless($rental->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'pin' => ['required', 'digits:4'],
        ]);
        PinHelper::verifyPin($data['pin'], $request->user());

        $claim = DB::transaction(function () use ($rental) {
            $locked = SmsBusRental::where('id', $rental->id)->lockForUpdate()->firstOrFail();

            if (!$locked->provider_order_id || !$locked->created_at
                || now()->greaterThan($locked->created_at->copy()->addMinutes(self::CANCELLATION_WINDOW_MINUTES))) {
                return ['error' => 'CANCEL_WINDOW_CLOSED', 'message' => 'The 15-minute cancellation window has ended.'];
            }

            if ($locked->status !== 'active') {
                $message = $locked->status === 'active_received'
                    ? 'This number has received SMS and can no longer be cancelled.'
                    : 'This rental can no longer be cancelled.';
                return ['error' => $locked->status === 'active_received' ? 'SMS_RECEIVED' : 'RENTAL_NOT_CANCELLABLE', 'message' => $message];
            }

            $locked->update(['status' => 'cancelling']);
            return ['rental' => $locked];
        });

        if (isset($claim['error'])) {
            return response()->json(['success' => false, 'code' => $claim['error'], 'message' => $claim['message']], 422);
        }

        $rental = $claim['rental'];

        try {
            $smsHistory = $smsBus->messages($rental->area_code, (string) $rental->mobile_number, 1, 20);
            $receivedMessages = $smsHistory['list'] ?? [];
            if (!empty($receivedMessages)) {
                SmsBusRental::whereKey($rental->id)->where('status', 'cancelling')->update(['status' => 'active_received']);
                return response()->json([
                    'success' => false,
                    'code' => 'SMS_RECEIVED',
                    'message' => 'This number has received SMS and can no longer be cancelled.',
                ], 422);
            }

            $smsBus->cancel((string) $rental->provider_order_id);
        } catch (SmsBusRentRejectedException $e) {
            $message = strtolower((string) $e->getMessage());
            $receivedSms = str_contains($message, 'sms has been received')
                || str_contains($message, '50403')
                || str_contains($message, 'cannot cancel');

            SmsBusRental::whereKey($rental->id)->where('status', 'cancelling')
                ->update(['status' => $receivedSms ? 'active_received' : 'active']);

            return response()->json([
                'success' => false,
                'code' => $receivedSms ? 'SMS_RECEIVED' : 'CANCEL_REJECTED',
                'message' => $receivedSms
                    ? 'This number has received SMS and can no longer be cancelled.'
                    : 'This number cannot be cancelled right now. Please try again shortly.',
            ], 422);
        } catch (Throwable $e) {
            SmsBusRental::whereKey($rental->id)->where('status', 'cancelling')->update(['status' => 'needs_attention']);
            Log::warning('SMS-Bus cancellation response inconclusive', [
                'rental_id' => $rental->id,
                'user_id' => $rental->user_id,
                'type' => class_basename($e),
            ]);
            return response()->json([
                'success' => false,
                'code' => 'CANCEL_NEEDS_REVIEW',
                'message' => 'The cancellation response was inconclusive. No refund was made. Please try again shortly or contact support.',
            ], 202);
        }

        try {
            $refund = DB::transaction(function () use ($rental) {
                $lockedRental = SmsBusRental::where('id', $rental->id)->lockForUpdate()->firstOrFail();
                if ($lockedRental->status === 'cancelled') {
                    return ['success' => true, 'refunded' => false];
                }
                if ($lockedRental->status !== 'cancelling') {
                    throw new RuntimeException('Rental cancellation state changed before refund.');
                }

                $refundDescription = 'SMS-Bus rental cancellation refund [rental #' . $lockedRental->id . ']';
                $refundExists = DB::table('transactions')
                    ->where('user_id', $lockedRental->user_id)
                    ->where('type', 'credit')
                    ->where('channel', 'Refund')
                    ->where('description', $refundDescription)
                    ->exists();

                if (!$refundExists) {
                    $wallet = DB::table('wallets')->where('user_id', $lockedRental->user_id)->lockForUpdate()->first();
                    if (!$wallet) {
                        throw new RuntimeException('Wallet not found for cancellation refund.');
                    }

                    DB::table('wallets')->where('id', $wallet->id)->increment('balance', (float) $lockedRental->amount);

                    DB::table('transactions')->insert([
                        'reference' => 'REF_' . strtoupper(Str::random(12)),
                        'user_id' => $lockedRental->user_id,
                        'type' => 'credit',
                        'channel' => 'Refund',
                        'provider' => 'SMS-Bus',
                        'amount' => $lockedRental->amount,
                        'status' => 'success',
                        'balance_after' => round((float) $wallet->balance + (float) $lockedRental->amount, 2),
                        'description' => $refundDescription,
                        'response' => json_encode(['sms_bus_rental_id' => $lockedRental->id, 'refund_for' => 'cancellation']),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $lockedRental->update(['status' => 'cancelled']);
                if ($lockedRental->transaction_id) {
                    DB::table('transactions')->where('id', $lockedRental->transaction_id)->update([
                        'status' => 'cancelled',
                        'updated_at' => now(),
                    ]);
                }

                return ['success' => true, 'refunded' => !$refundExists];
            });
        } catch (Throwable $e) {
            Log::error('SMS-Bus cancellation refund failed after provider cancellation', [
                'rental_id' => $rental->id,
                'user_id' => $rental->user_id,
                'type' => class_basename($e),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'REFUND_NEEDS_REVIEW',
                'message' => 'The number was cancelled, but the refund could not be completed automatically. Please contact support.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'status' => 'cancelled',
            'refunded' => $refund['refunded'],
            'message' => $refund['refunded']
                ? 'Rental cancelled successfully. The full rental amount has been refunded.'
                : 'Rental cancelled. No additional refund was made.',
        ]);
    }

    private function refundFailedPurchase(SmsBusRental $rental): void
    {
        $this->refundTransaction($rental->transaction_id, $rental->user_id, (float) $rental->amount, 'Failed SMS-Bus number rental', $rental->id);
        $rental->update(['status' => 'failed']);
    }

    private function refundTransaction(int $transactionId, int $userId, float $amount, string $description, ?int $rentalId = null): void
    {
        DB::transaction(function () use ($transactionId, $userId, $amount, $description, $rentalId) {
            $transaction = DB::table('transactions')->where('id', $transactionId)->lockForUpdate()->first();
            if (!$transaction || $transaction->status !== 'processing') return;
            $wallet = DB::table('wallets')->where('user_id', $userId)->lockForUpdate()->first();
            if (!$wallet) throw new RuntimeException('Wallet not found for refund.');
            DB::table('wallets')->where('id', $wallet->id)->increment('balance', $amount);
            DB::table('transactions')->where('id', $transactionId)->update(['status' => 'failed', 'updated_at' => now()]);
            DB::table('transactions')->insert([
                'reference' => 'REF_' . strtoupper(Str::random(12)),
                'user_id' => $userId,
                'type' => 'credit',
                'channel' => 'Refund',
                'provider' => 'SMS-Bus',
                'amount' => $amount,
                'status' => 'success',
                'balance_after' => round((float) $wallet->balance + $amount, 2),
                'description' => $description . ' [transaction #' . $transactionId . ']',
                'response' => json_encode($rentalId ? ['sms_bus_rental_id' => $rentalId, 'refund_for' => $transactionId] : []),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function rentalResponse(SmsBusRental $rental)
    {
        return response()->json([
            'success' => $rental->status === 'active',
            'status' => $rental->status,
            'message' => match ($rental->status) {
                'active' => 'Number rented successfully.',
                'failed' => 'SMS-Bus rejected the rental and the wallet was refunded. You can try again.',
                'needs_attention' => 'This rental needs support review. Do not retry yet.',
                default => 'This request is already being processed.',
            },
            'redirect' => route('history', ['tab' => 'rentals']),
        ], $rental->status === 'active' ? 200 : 202);
    }

}