@extends('layouts.admin')

@section('title', 'Rental Transaction Detail')

@section('content')
<style>
    .tx-detail { --tx-bg:#0d1418; --tx-panel:#141f23; --tx-line:#26363a; --tx-text:#edf5f2; --tx-muted:#91a5a0; padding:28px; min-height:calc(100vh - 70px); background:var(--tx-bg); color:var(--tx-text); font-family:'Plus Jakarta Sans',system-ui,sans-serif; }
    .tx-wrap { max-width:1000px; margin:0 auto; }
    .tx-back { display:inline-flex; margin-bottom:18px; color:#7de0ba; text-decoration:none; font-size:12px; font-weight:800; }
    .tx-panel { background:var(--tx-panel); border:1px solid var(--tx-line); margin-bottom:14px; }
    .tx-head { display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:15px; padding:22px; border-bottom:1px solid var(--tx-line); }
    .tx-head small { color:#39c89a; text-transform:uppercase; font-weight:800; letter-spacing:1px; }
    .tx-head h1 { margin:7px 0; font-size:23px; overflow-wrap:anywhere; }
    .tx-head p { margin:0; color:var(--tx-muted); font-size:13px; }
    .tx-amount { font-size:24px; font-weight:800; color:#a0e9ce; }
    .tx-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); }
    .tx-item { min-width:0; padding:15px 20px; border-bottom:1px solid rgba(38,54,58,.7); }
    .tx-item span { display:block; color:var(--tx-muted); font-size:10px; text-transform:uppercase; letter-spacing:.6px; }
    .tx-item strong { display:block; margin-top:5px; font-size:13px; overflow-wrap:anywhere; }
    .tx-rental { padding:18px 20px; }
    .tx-rental a { color:#8ce4c2; font-weight:800; }
    @media(max-width:600px) { .tx-detail { padding:18px 12px; } .tx-grid { grid-template-columns:1fr; } .tx-head h1 { font-size:19px; } }
</style>
<main class="tx-detail">
    <div class="tx-wrap">
        <a class="tx-back" href="{{ route('admin.smsbus-rentals.index') }}">← Back to SMS-Bus rentals</a>
        <section class="tx-panel">
            <header class="tx-head">
                <div><small>{{ $transaction->channel }}</small><h1>{{ $transaction->reference }}</h1><p>{{ $transaction->description ?: 'SMS-Bus rental ledger transaction' }}</p></div>
                <strong class="tx-amount">₦{{ number_format((float) $transaction->amount, 2) }}</strong>
            </header>
            <div class="tx-grid">
                <div class="tx-item"><span>Status</span><strong>{{ ucfirst($transaction->status) }}</strong></div>
                <div class="tx-item"><span>Type</span><strong>{{ ucfirst($transaction->type) }}</strong></div>
                <div class="tx-item"><span>Provider</span><strong>{{ $transaction->provider ?: 'SMS-Bus' }}</strong></div>
                <div class="tx-item"><span>Phone</span><strong>{{ $transaction->phone ?: '—' }}</strong></div>
                <div class="tx-item"><span>Balance after</span><strong>{{ $transaction->balance_after !== null ? '₦' . number_format((float) $transaction->balance_after, 2) : 'Not recorded' }}</strong></div>
                <div class="tx-item"><span>Created</span><strong>{{ $transaction->created_at?->format('M d, Y H:i:s') ?? '—' }}</strong></div>
                <div class="tx-item"><span>User</span><strong>{{ $transaction->user?->username ?? 'Deleted user' }} · ID {{ $transaction->user_id }}</strong></div>
                <div class="tx-item"><span>Email</span><strong>{{ $transaction->user?->email ?? '—' }}</strong></div>
            </div>
        </section>
        @if($rental)
            <section class="tx-panel tx-rental">
                <span style="display:block;color:#91a5a0;font-size:10px;text-transform:uppercase;letter-spacing:.6px;">Related rental</span>
                <p style="margin:7px 0;color:#edf5f2;font-weight:700;">{{ $rental->area_name }} · {{ $rental->dialing_code ? '+' . $rental->dialing_code . ' ' : '' }}{{ $rental->mobile_number ?? 'Number pending' }}</p>
                <a href="{{ route('admin.smsbus-rentals.show', $rental) }}">Open rental details</a>
            </section>
        @endif
    </div>
</main>
@endsection
