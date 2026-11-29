@extends('layouts.admin')

@section('title', 'SMS-Bus Rentals')

@section('content')
<style>
    .rent-admin { --ra-bg:#0d1418; --ra-panel:#141f23; --ra-line:#26363a; --ra-text:#edf5f2; --ra-muted:#91a5a0; --ra-green:#39c89a; --ra-amber:#f2bb59; padding:28px; color:var(--ra-text); background:var(--ra-bg); min-height:calc(100vh - 70px); font-family:'Plus Jakarta Sans',system-ui,sans-serif; }
    .rent-admin * { box-sizing:border-box; }
    .ra-wrap { max-width:1420px; margin:0 auto; }
    .ra-head { display:flex; align-items:flex-end; justify-content:space-between; gap:20px; margin-bottom:22px; }
    .ra-kicker { color:var(--ra-green); text-transform:uppercase; font-size:11px; font-weight:800; letter-spacing:1px; }
    .ra-head h1 { margin:6px 0 0; font-size:28px; line-height:1.2; }
    .ra-head p { color:var(--ra-muted); margin:7px 0 0; font-size:13px; }
    .ra-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin-bottom:18px; }
    .ra-stat,.ra-panel { background:var(--ra-panel); border:1px solid var(--ra-line); }
    .ra-stat { padding:17px 18px; }
    .ra-stat span { display:block; color:var(--ra-muted); font-size:12px; }
    .ra-stat strong { display:block; margin-top:7px; font-size:23px; }
    .ra-panel { margin-bottom:18px; }
    .ra-panel-head { padding:18px 20px; border-bottom:1px solid var(--ra-line); }
    .ra-panel-head h2 { margin:0; font-size:15px; }
    .ra-panel-head p { margin:6px 0 0; color:var(--ra-muted); font-size:12px; }
    .ra-settings { display:grid; grid-template-columns:1fr 1fr minmax(210px,1.3fr) auto; gap:14px; align-items:end; padding:20px; }
    .ra-field label { display:block; margin-bottom:7px; color:#c8d7d2; font-size:12px; font-weight:700; }
    .ra-field input,.ra-filter input,.ra-filter select { width:100%; min-height:42px; border:1px solid #34494a; background:#0d171a; color:var(--ra-text); padding:0 12px; outline:none; }
    .ra-field input:focus,.ra-filter input:focus,.ra-filter select:focus { border-color:var(--ra-green); box-shadow:0 0 0 3px rgba(57,200,154,.12); }
    .ra-preview { padding:10px 12px; border-left:2px solid var(--ra-green); background:#10231f; min-height:42px; }
    .ra-preview small { display:block; color:#91b4a9; font-size:10px; text-transform:uppercase; font-weight:800; }
    .ra-preview strong { display:block; margin-top:3px; color:#9af0cf; font-size:15px; }
    .ra-btn { display:inline-flex; justify-content:center; align-items:center; min-height:42px; border:0; padding:0 16px; background:#13805f; color:white; font-size:12px; font-weight:800; cursor:pointer; text-decoration:none; }
    .ra-btn:hover { background:#15926c; }
    .ra-filter { display:flex; gap:9px; padding:14px 18px; border-bottom:1px solid var(--ra-line); }
    .ra-filter input { flex:1; }
    .ra-filter select { width:190px; }
    .ra-table-wrap { overflow:auto; }
    .ra-table { width:100%; min-width:940px; border-collapse:collapse; text-align:left; font-size:12px; }
    .ra-table th { padding:12px 15px; color:#91a5a0; text-transform:uppercase; letter-spacing:.6px; font-size:10px; border-bottom:1px solid var(--ra-line); }
    .ra-table td { padding:14px 15px; border-bottom:1px solid rgba(38,54,58,.75); vertical-align:middle; }
    .ra-table tbody tr:hover { background:#18272a; }
    .ra-main { color:#edf5f2; font-weight:700; }
    .ra-sub { display:block; color:var(--ra-muted); margin-top:4px; font-size:11px; }
    .ra-status { display:inline-flex; padding:5px 8px; text-transform:capitalize; border:1px solid #39494a; color:#c6d6d1; font-weight:800; font-size:10px; white-space:nowrap; }
    .ra-status.active { color:#7de0ba; border-color:#28664f; background:#11251f; }
    .ra-status.needs_attention,.ra-status.cancelling,.ra-status.renewing { color:#f3c878; border-color:#765b2c; background:#2b2314; }
    .ra-status.failed,.ra-status.cancelled,.ra-status.active_received { color:#f29898; border-color:#723c3c; background:#2b1919; }
    .ra-detail { color:#81dfbf; font-weight:800; text-decoration:none; white-space:nowrap; }
    .ra-empty { padding:44px 20px; color:var(--ra-muted); text-align:center; }
    .ra-pagination { padding:14px 18px; }
    .ra-pagination nav { display:flex; justify-content:space-between; align-items:center; }
    .ra-alert { margin-bottom:15px; border:1px solid #37544b; padding:12px 15px; color:#a5edd0; background:#10231f; font-size:13px; }
    .ra-help { grid-column:1/-1; margin:-5px 0 0; color:#819994; font-size:11px; }
    @media(max-width:900px) { .ra-settings { grid-template-columns:1fr 1fr; } .ra-preview { grid-column:1/-1; } .ra-btn { grid-column:1/-1; } }
    @media(max-width:640px) { .rent-admin { padding:20px 14px; } .ra-head { align-items:flex-start; } .ra-head h1 { font-size:23px; } .ra-stats { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; } .ra-stat { padding:14px; } .ra-stat strong { font-size:20px; } .ra-settings { grid-template-columns:1fr; } .ra-preview,.ra-btn { grid-column:auto; } .ra-filter { flex-direction:column; } .ra-filter select { width:100%; } }
</style>
<main class="rent-admin">
    <div class="ra-wrap">
        <header class="ra-head">
            <div><span class="ra-kicker">Provider operations</span><h1>SMS-Bus rentals</h1><p>Rental activity, linked wallet transactions, and live pricing controls.</p></div>
        </header>

        @if(session('success'))<div class="ra-alert" role="status">{{ session('success') }}</div>@endif

        <section class="ra-stats" aria-label="Rental summary">
            <div class="ra-stat"><span>All rentals</span><strong>{{ number_format($stats['total']) }}</strong></div>
            <div class="ra-stat"><span>Active numbers</span><strong>{{ number_format($stats['active']) }}</strong></div>
            <div class="ra-stat"><span>Needs review</span><strong>{{ number_format($stats['attention']) }}</strong></div>
            <div class="ra-stat"><span>Cancelled</span><strong>{{ number_format($stats['cancelled']) }}</strong></div>
        </section>

        @if(Auth::guard('admins')->user()?->role === 'super_admin')
            <section class="ra-panel">
                <div class="ra-panel-head"><h2>Rental pricing</h2><p>Applies to new rentals and renewals. Historical purchase totals are not changed.</p></div>
                <form class="ra-settings" method="POST" action="{{ route('admin.smsbus-rentals.pricing') }}">
                    @csrf
                    <div class="ra-field"><label for="exchangeRate">USD to NGN rate</label><input id="exchangeRate" type="number" name="exchange_rate" min="0.01" max="100000" step="0.01" required value="{{ old('exchange_rate', $pricingSettings['exchange_rate']) }}"></div>
                    <div class="ra-field"><label for="markupPercent">Markup percentage</label><input id="markupPercent" type="number" name="markup_percent" min="0" max="500" step="0.01" required value="{{ old('markup_percent', $pricingSettings['markup_percent']) }}"></div>
                    <div class="ra-field"><label for="previewCost">Provider base price (USD)</label><input id="previewCost" type="number" min="0" step="0.0001" value="10" aria-describedby="pricePreviewHelp"><span id="pricePreviewHelp" class="ra-sub">Preview only; provider prices are supplied by SMS-Bus.</span></div>
                    <div class="ra-preview"><small>Estimated user price / month</small><strong id="pricePreview">₦{{ number_format(10 * $pricingSettings['exchange_rate'] * (1 + $pricingSettings['markup_percent'] / 100), 2) }}</strong></div>
                    <p class="ra-help">Formula: (provider USD price × exchange rate) + markup. Example: a converted cost of ₦10,000 with 10% markup is charged as ₦11,000.</p>
                    <button class="ra-btn" type="submit">Save pricing</button>
                </form>
            </section>
        @else
            <section class="ra-panel"><div class="ra-panel-head"><h2>Current rental pricing</h2><p>USD to NGN: <strong>₦{{ number_format($pricingSettings['exchange_rate'], 2) }}</strong> · Markup: <strong>{{ number_format($pricingSettings['markup_percent'], 2) }}%</strong>. Only super admins can change pricing.</p></div></section>
        @endif

        <section class="ra-panel">
            <div class="ra-panel-head"><h2>Rental ledger</h2><p>Every rental purchase, renewal state, provider reference, and linked user transaction.</p></div>
            <form class="ra-filter" method="GET" action="{{ route('admin.smsbus-rentals.index') }}">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Search number, user, provider order, or transaction reference" aria-label="Search rentals">
                <select name="status" aria-label="Filter by rental status">
                    <option value="">All statuses</option>
                    @foreach(['processing','active','active_received','renewing','cancelling','cancelled','failed','needs_attention'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
                <button class="ra-btn" type="submit">Filter</button>
            </form>
            <div class="ra-table-wrap">
                <table class="ra-table">
                    <thead><tr><th>Rental / number</th><th>User</th><th>Term</th><th>Charged</th><th>Status</th><th>Linked transaction</th><th>Created</th><th></th></tr></thead>
                    <tbody>
                    @forelse($rentals as $rental)
                        <tr>
                            <td><span class="ra-main">{{ $rental->area_name }} · {{ strtoupper($rental->area_code) }}</span><span class="ra-sub">{{ $rental->dialing_code ? '+' . $rental->dialing_code . ' ' : '' }}{{ $rental->mobile_number ?? 'Awaiting provider' }}</span><span class="ra-sub">Order {{ $rental->provider_order_id ?? 'not assigned' }}</span></td>
                            <td><span class="ra-main">{{ $rental->user?->username ?? 'Deleted user' }}</span><span class="ra-sub">{{ $rental->user?->email ?? '—' }}</span></td>
                            <td>{{ $rental->months }} month{{ $rental->months === 1 ? '' : 's' }}</td>
                            <td class="ra-main">₦{{ number_format((float) $rental->amount, 2) }}</td>
                            <td><span class="ra-status {{ $rental->status }}">{{ str_replace('_', ' ', $rental->status) }}</span></td>
                            <td><span class="ra-main">{{ $rental->transaction?->reference ?? '—' }}</span><span class="ra-sub">{{ $rental->transaction?->status ?? 'Transaction unavailable' }}</span></td>
                            <td>{{ $rental->created_at?->format('M d, Y H:i') ?? '—' }}</td>
                            <td><a class="ra-detail" href="{{ route('admin.smsbus-rentals.show', $rental) }}">Details</a></td>
                        </tr>
                    @empty
                        <tr><td class="ra-empty" colspan="8">No rental records match these filters.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($rentals->hasPages())<div class="ra-pagination">{{ $rentals->links() }}</div>@endif
        </section>

        <section class="ra-panel">
            <div class="ra-panel-head"><h2>Rental financial transactions</h2><p>Purchase debits, renewal debits, and SMS-Bus rental refunds. Use transaction details to inspect the wallet ledger entry.</p></div>
            <div class="ra-table-wrap">
                <table class="ra-table">
                    <thead><tr><th>Reference</th><th>User</th><th>Transaction</th><th>Amount</th><th>Status</th><th>Balance after</th><th>Created</th><th></th></tr></thead>
                    <tbody>
                    @forelse($transactions as $transaction)
                        <tr>
                            <td><span class="ra-main">{{ $transaction->reference }}</span><span class="ra-sub">{{ $transaction->channel }}</span></td>
                            <td><span class="ra-main">{{ $transaction->user?->username ?? 'Deleted user' }}</span><span class="ra-sub">{{ $transaction->user?->email ?? '—' }}</span></td>
                            <td><span class="ra-main">{{ ucfirst($transaction->type) }}</span><span class="ra-sub">{{ $transaction->description }}</span></td>
                            <td class="ra-main">₦{{ number_format((float) $transaction->amount, 2) }}</td>
                            <td><span class="ra-status {{ strtolower($transaction->status) }}">{{ str_replace('_', ' ', $transaction->status) }}</span></td>
                            <td>{{ $transaction->balance_after !== null ? '₦' . number_format((float) $transaction->balance_after, 2) : '—' }}</td>
                            <td>{{ $transaction->created_at?->format('M d, Y H:i') ?? '—' }}</td>
                            <td><a class="ra-detail" href="{{ route('admin.smsbus-rentals.transactions.show', $transaction) }}">Details</a></td>
                        </tr>
                    @empty
                        <tr><td class="ra-empty" colspan="8">No rental financial transactions found.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($transactions->hasPages())<div class="ra-pagination">{{ $transactions->links() }}</div>@endif
        </section>
    </div>
</main>
<script>
(() => {
    const rate = document.getElementById('exchangeRate');
    const markup = document.getElementById('markupPercent');
    const cost = document.getElementById('previewCost');
    const output = document.getElementById('pricePreview');
    if (!rate || !markup || !cost || !output) return;
    const update = () => {
        const total = Number(cost.value || 0) * Number(rate.value || 0) * (1 + Number(markup.value || 0) / 100);
        output.textContent = '₦' + total.toLocaleString('en-NG', {minimumFractionDigits:2, maximumFractionDigits:2});
    };
    [rate, markup, cost].forEach(input => input.addEventListener('input', update));
})();
</script>
@endsection
