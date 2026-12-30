<?php

namespace App\Http\Controllers;

use App\Helpers\ReferralBalanceHelper;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\GramlsocialApiException;
use App\Services\GramlsocialClient;
use App\Support\LogAccountVault;
use App\Support\LogCatalogPresentation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GramlsocialLogController extends Controller
{
    public function index(Request $request)
    {
        $provider = $this->logsProvider();
        $query = Product::where('provider_id', $provider->id)
            ->where('is_active', true)
            ->where('product_code', 'like', 'gramlsocial-%');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhere('country', 'like', '%' . $search . '%');
            });
        }

        $query->orderByRaw(LogCatalogPresentation::popularOrderSql());
        match ($request->get('sort', 'default')) {
            'price_desc' => $query->orderByDesc('client_price'),
            'name_asc' => $query->orderBy('name'),
            'name_desc' => $query->orderByDesc('name'),
            default => $query->orderBy('client_price'),
        };

        $products = $query->paginate(20);
        $products->getCollection()->transform(function (Product $product) use ($provider) {
            $presentation = LogCatalogPresentation::presentation(
                $product->name,
                $product->description,
                $product->country,
                $product->country_code,
                $product->image_url,
                $product->category
            );

            return (object) [
                'id' => $product->id,
                'name' => $presentation['name'],
                'description' => $presentation['description'] ?: 'Premium marketplace product',
                'price' => $this->priceFor($product, $provider),
                'image_url' => $product->image_url,
                'service_name' => $presentation['service_name'],
                'service_logo_url' => $presentation['service_logo_url'],
                'service_initial' => $presentation['service_initial'],
                'country' => $presentation['country'],
                'country_code' => $presentation['country_code'],
            ];
        });

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => view('partials.logs-items', ['products' => $products])->render(),
                'has_more' => $products->hasMorePages(),
                'next_page' => $products->currentPage() + 1,
                'count' => $products->count(),
                'total' => $products->total(),
            ]);
        }

        return view('users.logs', compact('products'));
    }

    public function checkout(int $id, GramlsocialClient $client)
    {
        $provider = $this->logsProvider();
        $product = Product::where('provider_id', $provider->id)
            ->where('product_code', 'like', 'gramlsocial-%')
            ->where('is_active', true)
            ->findOrFail($id);

        try {
            $remoteResponse = $client->product((string) $product->product_id);
            $remoteProduct = $remoteResponse['data'] ?? $remoteResponse;
            if (isset($remoteProduct['product']) && is_array($remoteProduct['product'])) {
                $remoteProduct = $remoteProduct['product'];
            }
            if (!is_array($remoteProduct)) {
                throw new GramlsocialApiException(200);
            }

            $livePrice = $remoteProduct['price'] ?? $remoteProduct['rate'] ?? $remoteProduct['amount'] ?? null;
            if (is_numeric($livePrice) && (float) $livePrice > 0) {
                $product->api_price = round((float) $livePrice, 2);
            }

            $minimum = min(1000000, max(1, (int) ($remoteProduct['min_quantity'] ?? $remoteProduct['min'] ?? $product->min_quantity)));
            $maximum = min(1000000, max($minimum, (int) ($remoteProduct['max_quantity'] ?? $remoteProduct['max'] ?? $product->max_quantity)));
            $stock = $remoteProduct['stock'] ?? null;
            if (is_numeric($stock)) {
                if ((int) $stock < $minimum) {
                    $product->is_active = false;
                    $product->save();
                    return redirect()->route('logs')->withErrors('This product is temporarily out of stock.');
                }
                $maximum = min($maximum, (int) $stock);
            }

            $product->min_quantity = $minimum;
            $product->max_quantity = $maximum;
            $product->client_price = $this->priceFor($product, $provider);
            $product->save();
        } catch (GramlsocialApiException $exception) {
            Log::warning('Unable to load current logs product details.', [
                'product_id' => $product->id,
                'http_status' => $exception->httpStatus,
            ]);

            return redirect()->route('logs')->withErrors('This product is temporarily unavailable. Please try again shortly.');
        }

        $presentation = LogCatalogPresentation::presentation(
            $product->name,
            $product->description,
            $product->country,
            $product->country_code,
            $product->image_url,
            $product->category
        );
        $productData = (object) [
            'id' => $product->id,
            'name' => $presentation['name'],
            'description' => $presentation['description'] ?: 'Premium marketplace product',
            'price' => $this->priceFor($product, $provider),
            'image_url' => $product->image_url,
            'service_name' => $presentation['service_name'],
            'service_logo_url' => $presentation['service_logo_url'],
            'service_initial' => $presentation['service_initial'],
            'country' => $presentation['country'],
            'country_code' => $presentation['country_code'],
            'min_quantity' => max(1, (int) $product->min_quantity),
            'max_quantity' => min(1000000, max(1, (int) $product->max_quantity)),
            'purchase_token' => (string) Str::uuid(),
        ];

        return view('users.logs-checkout', ['product' => $productData]);
    }

    public function purchase(Request $request, int $id, GramlsocialClient $client)
    {
        $validated = $request->validate([
            'pin' => 'required|array|size:4',
            'pin.*' => 'required|string|size:1|regex:/^[0-9]$/',
            'quantity' => 'required|integer|min:1|max:1000000',
            'purchase_token' => 'required|uuid',
            'use_referral_balance' => 'sometimes|boolean',
        ]);

        /** @var User $user */
        $user = Auth::user();
        if (!Hash::check(implode('', $validated['pin']), $user->pin)) {
            return response()->json(['success' => false, 'message' => 'Incorrect PIN. Please try again.'], 422);
        }

        $provider = $this->logsProvider();
        $product = Product::where('provider_id', $provider->id)
            ->where('product_code', 'like', 'gramlsocial-%')
            ->where('is_active', true)
            ->findOrFail($id);
        $quantity = (int) $validated['quantity'];
        $minimum = min(1000000, max(1, (int) $product->min_quantity));
        $maximum = min(1000000, max($minimum, (int) $product->max_quantity));

        if ($quantity < $minimum || $quantity > $maximum) {
            return response()->json([
                'success' => false,
                'message' => "Quantity must be between {$minimum} and {$maximum}.",
            ], 422);
        }

        $price = $this->priceFor($product, $provider);
        $total = round($price * $quantity, 2);
        $idempotencyKey = 'easygets-' . str_replace('-', '', $validated['purchase_token']);
        $existing = Transaction::where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $this->purchaseResponse($existing, true);
        }

        try {
            $transaction = DB::transaction(function () use ($user, $product, $provider, $quantity, $price, $total, $idempotencyKey) {
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $pendingOrderExists = Transaction::where('user_id', $user->id)
                    ->where('type', 'logs')
                    ->where('status', 'pending')
                    ->where('service_id', $product->product_id)
                    ->whereNotNull('idempotency_key')
                    ->exists();
                if ($pendingOrderExists) {
                    throw new \DomainException('A previous order for this product is still awaiting confirmation. Check its status in History before buying again.');
                }

                $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
                if (!$wallet) {
                    throw new \RuntimeException('Wallet not found.');
                }

                $deducted = ReferralBalanceHelper::apply($lockedUser, $wallet, $total);
                $reference = 'LOG-' . strtoupper(Str::random(14));

                return Transaction::create([
                    'reference' => $reference,
                    'idempotency_key' => $idempotencyKey,
                    'user_id' => $user->id,
                    'type' => 'logs',
                    'channel' => 'Wallet',
                    'provider' => 'EasyGets',
                    'service_id' => $product->product_id,
                    'service_name' => $product->name,
                    'recipient' => $product->name,
                    'country_name' => $product->country,
                    'country_code' => $product->country_code,
                    'amount' => $total,
                    'status' => 'pending',
                    'description' => 'Your order is being confirmed.',
                    'response' => [
                        'product' => [
                            'id' => $product->id,
                            'name' => $product->name,
                            'country' => $product->country,
                        ],
                        'quantity' => $quantity,
                        'credentials' => [],
                        'fulfilled_count' => 0,
                        'provider_status' => 'pending',
                        'provider_order_id' => null,
                        'provider_transaction_id' => null,
                        'referral_deducted' => $deducted['referral_deduction'],
                        'wallet_deducted' => $deducted['wallet_deduction'],
                        'unit_price' => $price,
                    ],
                ]);
            });
        } catch (QueryException $exception) {
            $existing = Transaction::where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $this->purchaseResponse($existing, true);
            }
            throw $exception;
        } catch (\DomainException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 409);
        } catch (\Exception $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        try {
            $providerResponse = $client->purchase((string) $product->product_id, $quantity, $idempotencyKey);
            $transaction = $this->applyProviderResult($transaction, $providerResponse);
        } catch (GramlsocialApiException $exception) {
            if (!$exception->uncertain) {
                $this->refundPendingTransaction($transaction, 'The order was not accepted. Your payment has been returned.');
                return response()->json([
                    'success' => false,
                    'message' => 'The order could not be accepted. Any amount deducted has been returned.',
                ], 422);
            }

            Log::warning('Logs provider order result is uncertain.', [
                'transaction_id' => $transaction->id,
                'http_status' => $exception->httpStatus,
            ]);
        }

        return $this->purchaseResponse($transaction->fresh(), false);
    }

    public function checkStatus(Request $request, int $id, GramlsocialClient $client)
    {
        $transaction = Transaction::where('user_id', Auth::id())
            ->where('type', 'logs')
            ->whereKey($id)
            ->firstOrFail();
        $response = is_array($transaction->response) ? $transaction->response : [];

        if (strtolower((string) $transaction->status) !== 'pending' || empty($transaction->idempotency_key)) {
            return response()->json(['success' => true, 'message' => 'This order no longer needs a status check.']);
        }

        try {
            if (!empty($response['provider_order_id'])) {
                $providerResponse = $client->order((string) $response['provider_order_id']);
            } else {
                try {
                    $providerResponse = $client->requestStatus((string) $transaction->idempotency_key);
                } catch (GramlsocialApiException $exception) {
                    if ($exception->httpStatus !== 404) {
                        throw $exception;
                    }

                    $providerResponse = $client->purchase(
                        (string) $transaction->service_id,
                        max(1, (int) data_get($response, 'quantity', 1)),
                        (string) $transaction->idempotency_key
                    );
                }
            }

            $transaction = $this->applyProviderResult($transaction, $providerResponse);
        } catch (GramlsocialApiException $exception) {
            Log::warning('Unable to refresh logs provider order status.', [
                'transaction_id' => $transaction->id,
                'http_status' => $exception->httpStatus,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'The latest status is not available yet. Your order remains protected; please try again shortly.',
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order status updated.',
            'status' => $transaction->fresh()->status,
        ]);
    }

    private function applyProviderResult(Transaction $transaction, array $providerResponse): Transaction
    {
        $data = $providerResponse['data'] ?? $providerResponse;
        if (is_array($data) && isset($data['order']) && is_array($data['order'])) {
            $data = $data['order'];
        }
        if (!is_array($data)) {
            Log::warning('Logs provider returned an unexpected order payload.', [
                'transaction_id' => $transaction->id,
            ]);
            $data = [];
        }

        $providerStatus = strtolower((string) ($data['status'] ?? $providerResponse['status'] ?? 'pending'));
        $quantity = max(1, (int) data_get($transaction->response, 'quantity', 1));
        $accounts = $data['accounts'] ?? [];
        $accounts = is_array($accounts)
            ? array_values(array_filter($accounts, fn ($account) => is_string($account) && trim($account) !== ''))
            : [];
        $completed = $providerStatus === 'completed' && count($accounts) === $quantity;
        $declined = in_array($providerStatus, ['refunded', 'declined', 'failed', 'rejected'], true);

        return DB::transaction(function () use ($transaction, $data, $providerStatus, $accounts, $completed, $declined) {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if (strtolower((string) $locked->status) !== 'pending') {
                return $locked;
            }

            $payload = is_array($locked->response) ? $locked->response : [];
            $payload['provider_status'] = $providerStatus;
            $payload['provider_order_id'] = $data['order_id'] ?? $payload['provider_order_id'] ?? null;
            $payload['provider_transaction_id'] = $data['transaction_id'] ?? $payload['provider_transaction_id'] ?? null;
            if (isset($data['total']) && is_numeric($data['total'])) {
                $payload['provider_total'] = (float) $data['total'];
            }
            $locked->request_id = $payload['provider_order_id'] ?: $locked->idempotency_key;

            if ($completed) {
                $payload['credentials'] = [];
                $payload['encrypted_accounts'] = LogAccountVault::seal($accounts);
                $payload['fulfilled_count'] = count($accounts);
                $locked->status = 'success';
                $locked->description = 'Your order has been delivered.';
            } elseif ($declined) {
                $this->restoreBalances($locked, $payload);
                $payload['credentials'] = [];
                $payload['fulfilled_count'] = 0;
                $payload['refund_processed'] = true;
                $locked->status = 'refunded';
                $locked->description = 'The order was not completed. Your payment has been returned.';
            } else {
                $payload['credentials'] = [];
                $payload['encrypted_accounts'] = [];
                $payload['fulfilled_count'] = 0;
                $locked->status = 'pending';
                $locked->description = 'Your order is awaiting delivery confirmation.';
            }

            $locked->response = $payload;
            $locked->save();

            return $locked;
        });
    }

    private function refundPendingTransaction(Transaction $transaction, string $message): void
    {
        DB::transaction(function () use ($transaction, $message) {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if (strtolower((string) $locked->status) !== 'pending') {
                return;
            }

            $payload = is_array($locked->response) ? $locked->response : [];
            $this->restoreBalances($locked, $payload);
            $payload['refund_processed'] = true;
            $payload['credentials'] = [];
            $payload['encrypted_accounts'] = [];
            $payload['fulfilled_count'] = 0;
            $locked->response = $payload;
            $locked->status = 'refunded';
            $locked->description = $message;
            $locked->save();
        });
    }

    private function restoreBalances(Transaction $transaction, array $payload): void
    {
        if (!empty($payload['refund_processed'])) {
            return;
        }

        $user = User::whereKey($transaction->user_id)->lockForUpdate()->firstOrFail();
        $wallet = Wallet::where('user_id', $transaction->user_id)->lockForUpdate()->firstOrFail();
        $wallet->increment('balance', (float) ($payload['wallet_deducted'] ?? $transaction->amount));

        $referralRefund = (float) ($payload['referral_deducted'] ?? 0);
        if ($referralRefund > 0) {
            $user->increment('referral_balance', $referralRefund);
        }
    }

    private function purchaseResponse(Transaction $transaction, bool $alreadySubmitted)
    {
        $message = match (strtolower((string) $transaction->status)) {
            'success', 'completed' => 'Purchase complete. Your account details are available in History.',
            'refunded' => 'The order could not be completed and your payment has been returned.',
            default => $alreadySubmitted
                ? 'This purchase is already being processed. Check History for the latest status.'
                : 'Your order is being processed. Check History for delivery updates.',
        };

        return response()->json([
            'success' => true,
            'message' => $message,
            'status' => $transaction->status,
        ]);
    }

    private function priceFor(Product $product, Provider $provider): float
    {
        $percentage = $product->markup_percentage !== null
            ? (float) $product->markup_percentage
            : (float) $provider->markup_percentage;

        return round((float) $product->api_price * (1 + ($percentage / 100)), 2);
    }

    private function logsProvider(): Provider
    {
        $service = Service::firstOrCreate(
            ['slug' => 'logs'],
            ['name' => 'Marketplace', 'is_active' => true]
        );

        return Provider::firstOrCreate(
            ['code' => 'logs'],
            ['name' => 'Marketplace', 'service_id' => $service->id, 'api_identifier' => 'gramlsocial']
        );
    }
}
