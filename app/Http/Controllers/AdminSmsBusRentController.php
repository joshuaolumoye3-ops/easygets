<?php

namespace App\Http\Controllers;

use App\Models\SmsBusRental;
use App\Models\AdminTransaction;
use App\Models\Transaction;
use App\Services\SmsBusRentPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminSmsBusRentController extends Controller
{
    public function index(Request $request, SmsBusRentPricing $pricing)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:processing,active,active_received,renewing,cancelling,cancelled,failed,needs_attention,success'],
        ]);

        $query = SmsBusRental::with(['user:id,username,email,phone_number', 'transaction:id,reference,status,balance_after'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $query->where(function ($builder) use ($term) {
                $builder->where('mobile_number', 'like', '%' . $term . '%')
                    ->orWhere('provider_order_id', 'like', '%' . $term . '%')
                    ->orWhere('area_name', 'like', '%' . $term . '%')
                    ->orWhereHas('user', function ($userQuery) use ($term) {
                        $userQuery->where('username', 'like', '%' . $term . '%')
                            ->orWhere('email', 'like', '%' . $term . '%');
                    })
                    ->orWhereHas('transaction', fn ($transactionQuery) => $transactionQuery->where('reference', 'like', '%' . $term . '%'));
            });
        }

        $rentals = $query->paginate(25)->withQueryString();

        $transactionQuery = Transaction::with('user:id,username,email')
            ->where(function ($builder) {
                $builder->whereIn('channel', ['SMS-Bus Rent', 'SMS-Bus Rent Renewal'])
                    ->orWhere(function ($refunds) {
                        $refunds->where('channel', 'Refund')->where('description', 'like', '%SMS-Bus rental%');
                    });
            })
            ->latest();

        if ($request->filled('status')) {
            $transactionQuery->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $transactionQuery->where(function ($builder) use ($term) {
                $builder->where('reference', 'like', '%' . $term . '%')
                    ->orWhere('phone', 'like', '%' . $term . '%')
                    ->orWhere('description', 'like', '%' . $term . '%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('username', 'like', '%' . $term . '%')->orWhere('email', 'like', '%' . $term . '%'));
            });
        }

        $transactions = $transactionQuery->paginate(25, ['*'], 'transaction_page')->withQueryString();
        $pricingSettings = $pricing->settings();
        $stats = [
            'total' => SmsBusRental::count(),
            'active' => SmsBusRental::where('status', 'active')->count(),
            'attention' => SmsBusRental::where('status', 'needs_attention')->count(),
            'cancelled' => SmsBusRental::where('status', 'cancelled')->count(),
        ];

        return view('admin.smsbus-rentals.index', compact('rentals', 'transactions', 'pricingSettings', 'stats'));
    }

    public function show(SmsBusRental $rental)
    {
        $rental->load(['user:id,username,email,phone_number', 'transaction']);
        return view('admin.smsbus-rentals.show', compact('rental'));
    }

    public function showTransaction(Transaction $transaction)
    {
        $isRentalTransaction = in_array($transaction->channel, ['SMS-Bus Rent', 'SMS-Bus Rent Renewal'], true)
            || ($transaction->channel === 'Refund' && str_contains((string) $transaction->description, 'SMS-Bus rental'));
        abort_unless($isRentalTransaction, 404);

        $transaction->load('user:id,username,email,phone_number');
        $response = is_array($transaction->response) ? $transaction->response : (json_decode((string) $transaction->response, true) ?? []);
        $rental = !empty($response['sms_bus_rental_id'])
            ? SmsBusRental::find($response['sms_bus_rental_id'])
            : SmsBusRental::where('transaction_id', $transaction->id)->first();

        return view('admin.smsbus-rentals.transaction', compact('transaction', 'rental'));
    }

    public function updatePricing(Request $request, SmsBusRentPricing $pricing)
    {
        $data = $request->validate([
            'exchange_rate' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'markup_percent' => ['required', 'numeric', 'min:0', 'max:500'],
        ]);

        $before = $pricing->settings();
        $pricing->saveSettings((float) $data['exchange_rate'], (float) $data['markup_percent']);

        AdminTransaction::create([
            'admin_id' => $request->user('admins')->id,
            'action' => 'UPDATE_SMSBUS_RENTAL_PRICING',
            'amount' => 0,
            'description' => json_encode([
                'before' => $before,
                'after' => [
                    'exchange_rate' => (float) $data['exchange_rate'],
                    'markup_percent' => (float) $data['markup_percent'],
                ],
            ], JSON_THROW_ON_ERROR),
            'reference' => 'SMSBUS_PRICE_' . Str::upper(Str::random(12)),
        ]);

        return redirect()->route('admin.smsbus-rentals.index')
            ->with('success', 'Rental exchange rate and markup saved. New purchases and renewals will use these prices.');
    }
}
