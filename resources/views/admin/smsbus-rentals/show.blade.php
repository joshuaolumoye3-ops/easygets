@extends('layouts.admin')

@section('title', 'Rental Detail')

@section('content')
<style>
    .rental-detail { --rd-bg:#0d1418; --rd-panel:#141f23; --rd-line:#26363a; --rd-text:#edf5f2; --rd-muted:#91a5a0; padding:28px; min-height:calc(100vh - 70px); background:var(--rd-bg); color:var(--rd-text); font-family:'Plus Jakarta Sans',system-ui,sans-serif; }
    .rd-wrap { max-width:1100px; margin:0 auto; }
    .rd-back { display:inline-flex; margin-bottom:18px; color:#7de0ba; text-decoration:none; font-size:12px; font-weight:800; }
    .rd-head { display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:15px; padding:22px; background:var(--rd-panel); border:1px solid var(--rd-line); }
    .rd-kicker { color:#39c89a; font-size:10px; text-transform:uppercase; font-weight:800; letter-spacing:1px; }
    .rd-head h1 { margin:7px 0; font-size:25px; overflow-wrap:anywhere; }
    .rd-head p { margin:0; color:var(--rd-muted); font-size:13px; }
    .rd-status { padding:7px 10px; border:1px solid #3b5550; color:#9fe7cd; text-transform:capitalize; font-size:11px; font-weight:800; }
    .rd-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; margin-top:14px; }
    .rd-panel { background:var(--rd-panel); border:1px solid var(--rd-line); }
    .rd-panel h2 { margin:0; padding:15px 18px; border-bottom:1px solid var(--rd-line); font-size:14px; }
    .rd-list { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0; }
    .rd-item { min-width:0; padding:14px 18px; border-bottom:1px solid rgba(38,54,58,.65); }
    .rd-item span { display:block; color:var(--rd-muted); font-size:10px; text-transform:uppercase; letter-spacing:.5px; }
    .rd-item strong { display:block; margin-top:5px; overflow-wrap:anywhere; color:#edf5f2; font-size:13px; }
    .rd-full { grid-column:1/-1; }
    .rd-link { color:#8ce4c2; }
    @media(max-width:640px) { .rental-detail { padding:18px 12px; } .rd-grid { grid-template-columns:1fr; } .rd-list { grid-template-columns:1fr; } .rd-full { grid-column:auto; } .rd-head h1 { font-size:20px; } }
</style>
<main class="rental-detail">
    <div class="rd-wrap">
        <a class="rd-back" href="{{ route('admin.smsbus-rentals.index') }}">← Back to rental ledger</a>
        <header class="rd-head">
            <div><span class="rd-kicker">SMS-Bus rental · #{{ $rental->id }}</span><h1>{{ $rental->dialing_code ? '+' . $rental->dialing_code . ' ' : '' }}{{ $rental->mobile_number ?? 'Number pending' }}</h1><p>{{ $rental->area_name }} ({{ strtoupper($rental->area_code) }}) · {{ $rental->months }} month{{ $rental->months === 1 ? '' : 's' }}</p></div>
            <span class="rd-status">{{ str_replace('_', ' ', $rental->status) }}</span>
        </header>

        <div class="rd-grid">
            <section class="rd-panel">
                <h2>Rental and provider</h2>
                <div class="rd-list">
                    <div class="rd-item"><span>Amount charged</span><strong>₦{{ number_format((float) $rental->amount, 2) }}</strong></div>
                    <div class="rd-item"><span>Provider unit price</span><strong>${{ number_format((float) $rental->unit_price, 4) }}</strong></div>
                    <div class="rd-item"><span>Provider order ID</span><strong>{{ $rental->provider_order_id ?? 'Not assigned' }}</strong></div>
                    <div class="rd-item"><span>Client request ID</span><strong>{{ $rental->client_request_id }}</strong></div>
                    <div class="rd-item"><span>Created</span><strong>{{ $rental->created_at?->format('M d, Y H:i:s') ?? '—' }}</strong></div>
                    <div class="rd-item"><span>Updated</span><strong>{{ $rental->updated_at?->format('M d, Y H:i:s') ?? '—' }}</strong></div>
                    <div class="rd-item"><span>Expires</span><strong>{{ $rental->expires_at?->format('M d, Y H:i:s') ?? '—' }}</strong></div>
                    <div class="rd-item"><span>Renew by</span><strong>{{ $rental->keep_at?->format('M d, Y H:i:s') ?? '—' }}</strong></div>
                    <div class="rd-item rd-full"><span>Private note</span><strong>{{ $rental->remark ?: 'No note saved' }}</strong></div>
                </div>
            </section>

            <section class="rd-panel">
                <h2>Customer</h2>
                <div class="rd-list">
                    <div class="rd-item"><span>Username</span><strong>{{ $rental->user?->username ?? 'Deleted user' }}</strong></div>
                    <div class="rd-item"><span>User ID</span><strong>{{ $rental->user_id }}</strong></div>
                    <div class="rd-item"><span>Email</span><strong>{{ $rental->user?->email ?? '—' }}</strong></div>
                    <div class="rd-item"><span>Phone</span><strong>{{ $rental->user?->phone_number ?? '—' }}</strong></div>
                    <div class="rd-item rd-full"><span>Purpose</span><strong>{{ $rental->purpose ?: 'General use' }}</strong></div>
                </div>
            </section>

            <section class="rd-panel rd-full">
                <h2>Wallet transaction</h2>
                @if($rental->transaction)
                    <div class="rd-list">
                        <div class="rd-item"><span>Reference</span><strong>{{ $rental->transaction->reference }}</strong></div>
                        <div class="rd-item"><span>Status</span><strong>{{ ucfirst($rental->transaction->status) }}</strong></div>
                        <div class="rd-item"><span>Type and channel</span><strong>{{ ucfirst($rental->transaction->type) }} · {{ $rental->transaction->channel }}</strong></div>
                        <div class="rd-item"><span>Amount</span><strong>₦{{ number_format((float) $rental->transaction->amount, 2) }}</strong></div>
                        <div class="rd-item"><span>Balance after debit</span><strong>{{ $rental->transaction->balance_after !== null ? '₦' . number_format((float) $rental->transaction->balance_after, 2) : 'Not recorded' }}</strong></div>
                        <div class="rd-item"><span>Description</span><strong>{{ $rental->transaction->description ?: '—' }}</strong></div>
                    </div>
                @else
                    <div class="rd-item"><span>Linked transaction</span><strong>Unavailable. The transaction may have been removed.</strong></div>
                @endif
            </section>
        </div>
    </div>
</main>
@endsection
