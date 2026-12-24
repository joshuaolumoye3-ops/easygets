@extends('layouts.app')

@section('title', 'Rent a Number')

@section('content')
<main class="mx-auto min-h-screen max-w-5xl px-4 py-6 sm:px-6 sm:py-10">
    <header class="mb-7 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard') }}" class="flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-700 hover:bg-gray-50" aria-label="Back to dashboard">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="m15 18-6-6 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div>
                <p class="text-xs font-bold uppercase text-emerald-700">Long-term rental</p>
                <h1 class="text-2xl font-bold text-gray-950">Rent a number</h1>
            </div>
        </div>
        <a href="{{ route('history', ['tab' => 'rentals']) }}" class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M3 5h18M3 12h18M3 19h18" stroke-width="2" stroke-linecap="round"/></svg>
            My rentals
        </a>
    </header>

    <div class="mb-7 grid gap-4 border-y border-gray-200 py-5 sm:grid-cols-3">
        <div><p class="text-xs font-semibold uppercase text-gray-500">Wallet balance</p><p class="mt-1 text-lg font-bold text-gray-900">₦{{ number_format((float) ($walletBalance ?? 0), 2) }}</p></div>
        <div><p class="text-xs font-semibold uppercase text-gray-500">Billing</p><p class="mt-1 text-sm font-semibold text-gray-900">Monthly, paid upfront</p></div>
        <div><p class="text-xs font-semibold uppercase text-gray-500">Messages</p><p class="mt-1 text-sm font-semibold text-gray-900">Incoming SMS inbox included</p></div>
    </div>

    @if($areas->isEmpty())
        <section class="border-y border-amber-200 bg-amber-50 px-5 py-6" role="status">
            <h2 class="font-bold text-amber-950">Rental areas are temporarily unavailable</h2>
            <p class="mt-1 text-sm text-amber-900">We could not load current availability. Please try again shortly.</p>
            <button type="button" onclick="window.location.reload()" class="mt-4 rounded-lg bg-amber-900 px-4 py-2 text-sm font-semibold text-white">Try again</button>
        </section>
    @else
        <section class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div>
                <div class="mb-4 flex items-end justify-between gap-3">
                    <div><h2 class="text-lg font-bold text-gray-950">Available areas</h2><p class="mt-1 text-sm text-gray-500">Choose a country and see live number availability.</p></div>
                    <span class="text-xs font-medium text-gray-500">{{ $areas->count() }} areas</span>
                </div>
                <label class="mb-4 block">
                    <span class="sr-only">Search available areas</span>
                    <span class="flex items-center gap-2 border-b border-gray-300 py-2 focus-within:border-emerald-700">
                        <svg class="h-4 w-4 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m16 16 4 4" stroke-width="2" stroke-linecap="round"/></svg>
                        <input id="areaSearch" type="search" placeholder="Search country" class="w-full border-0 bg-transparent p-0 text-sm outline-none focus:ring-0">
                    </span>
                </label>
                <div id="areaList" class="divide-y divide-gray-200 border-y border-gray-200">
                    @foreach($areas as $area)
                        <button type="button" class="area-option flex w-full items-center justify-between gap-4 py-4 text-left hover:bg-emerald-50/60" data-code="{{ $area['area_code'] }}" data-name="{{ $area['area_title'] }}" data-price="{{ $area['monthly_price'] }}" data-unit="{{ $area['unit_price'] }}" data-min="{{ max(1, (int) ($area['min_month'] ?? 1)) }}" data-total="{{ (int) $area['total'] }}">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-emerald-50 text-xs font-bold text-emerald-800">{{ strtoupper($area['area_code']) }}</span>
                                <span class="min-w-0"><span class="block truncate font-semibold text-gray-900">{{ $area['area_title'] }}</span><span class="mt-0.5 block text-xs text-gray-500">{{ number_format((int) $area['total']) }} available · minimum {{ max(1, (int) ($area['min_month'] ?? 1)) }} month(s)</span></span>
                            </span>
                            <span class="flex-shrink-0 text-right"><span class="block font-bold text-gray-900">₦{{ number_format((float) $area['monthly_price'], 2) }}</span><span class="text-xs text-gray-500">per month</span></span>
                        </button>
                    @endforeach
                </div>
                <p id="noAreas" class="hidden py-8 text-center text-sm text-gray-500">No areas match your search.</p>
            </div>

            <aside class="h-fit border-t border-gray-200 pt-5 lg:sticky lg:top-6 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                <h2 class="text-lg font-bold text-gray-950">Rental details</h2>
                <p class="mt-1 text-sm text-gray-500">The number is rented for your account. The selected service is a personal label; We do not reserve a rental for one specific app.</p>

                <label class="mt-5 block text-sm font-semibold text-gray-700" for="purposeSelect">Intended service <span class="font-normal text-gray-400">(optional)</span></label>
                <select id="purposeSelect" class="mt-2 w-full border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700">
                    <option value="">General use</option>
                    @foreach($projects as $project)
                        <option value="{{ $project['name'] }}">{{ $project['name'] }}</option>
                    @endforeach
                </select>

                <label class="mt-5 block text-sm font-semibold text-gray-700" for="monthSelect">Rental period</label>
                <input id="monthSelect" type="number" inputmode="numeric" min="1" max="120" value="1" class="mt-2 w-full border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700" disabled>

                <div class="mt-5 border-y border-gray-200 py-4">
                    <div class="flex justify-between gap-3 text-sm text-gray-600"><span>Selected area</span><strong id="selectedArea" class="text-right text-gray-900">Choose an area</strong></div>
                    <div class="mt-2 flex justify-between gap-3 text-sm text-gray-600"><span>Monthly price</span><strong id="monthlyPrice" class="text-gray-900">₦0.00</strong></div>
                    <div class="mt-3 flex justify-between gap-3 text-base font-bold text-gray-950"><span>Total</span><span id="totalPrice">₦0.00</span></div>
                </div>
                <p class="mt-4 text-xs leading-5 text-gray-500">Renew before the reservation deadline shown in History. Messages are received only; outbound SMS is not available through this API.</p>

                <div id="purchaseError" class="mt-4 hidden border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-800" role="alert"></div>
                <label class="mt-5 block text-sm font-semibold text-gray-700" for="rentPin">Transaction PIN</label>
                <input id="rentPin" type="password" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="4-digit PIN" class="mt-2 w-full border border-gray-300 px-3 py-2.5 text-sm tracking-[0.3em] focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700">
                <button id="rentButton" type="button" disabled class="mt-3 w-full bg-emerald-800 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-40">Rent number</button>
                <p id="purchaseStatus" class="mt-3 hidden text-center text-sm text-gray-600" role="status"></p>
            </aside>
        </section>
    @endif
</main>

<script>
(() => {
    const areas = [...document.querySelectorAll('.area-option')];
    const search = document.getElementById('areaSearch');
    const months = document.getElementById('monthSelect');
    const button = document.getElementById('rentButton');
    const pin = document.getElementById('rentPin');
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    let selected = null;
    let submitting = false;
    let clientRequestId = crypto.randomUUID();
    const money = value => '₦' + Number(value || 0).toLocaleString('en-NG', {minimumFractionDigits:2, maximumFractionDigits:2});

    function renderQuote() {
        const period = Number(months.value || 1);
        const monthly = selected ? Number(selected.dataset.price) : 0;
        document.getElementById('selectedArea').textContent = selected ? selected.dataset.name : 'Choose an area';
        document.getElementById('monthlyPrice').textContent = money(monthly);
        document.getElementById('totalPrice').textContent = money(monthly * period);
        const periodValid = Number.isInteger(period) && period >= Number(months.min || 1) && period <= 120;
        button.disabled = !selected || !periodValid || pin.value.length !== 4 || submitting;
    }

    areas.forEach(area => area.addEventListener('click', () => {
        selected = area;
        areas.forEach(item => item.classList.toggle('bg-emerald-50', item === selected));
        const minimum = Math.max(1, Number(area.dataset.min || 1));
        months.min = String(minimum);
        if (Number(months.value) < minimum) months.value = String(minimum);
        months.disabled = false;
        renderQuote();
    }));

    search?.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        let visible = 0;
        areas.forEach(area => {
            const show = area.dataset.name.toLowerCase().includes(query) || area.dataset.code.toLowerCase().includes(query);
            area.classList.toggle('hidden', !show);
            if (show) visible++;
        });
        document.getElementById('noAreas').classList.toggle('hidden', visible !== 0);
    });
    months?.addEventListener('input', renderQuote);
    pin?.addEventListener('input', renderQuote);

    button?.addEventListener('click', async () => {
        if (!selected || submitting || pin.value.length !== 4) return;
        submitting = true;
        button.textContent = 'Processing rental…';
        document.getElementById('purchaseError').classList.add('hidden');
        document.getElementById('purchaseStatus').classList.remove('hidden');
        document.getElementById('purchaseStatus').textContent = 'Confirming availability and securely charging your wallet.';
        renderQuote();
        try {
            const response = await fetch(@json(route('smsbus-rent.store')), {
                method: 'POST',
                headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                body: JSON.stringify({
                    area_code: selected.dataset.code,
                    months: Number(months.value),
                    purpose: document.getElementById('purposeSelect').value,
                    pin: pin.value,
                    client_request_id: clientRequestId,
                }),
            });
            const data = await response.json();
            if (data.status === 'failed') clientRequestId = crypto.randomUUID();
            if (!response.ok || !data.success) throw new Error(data.message || 'The rental could not be completed.');
            window.location.href = data.redirect || @json(route('history', ['tab' => 'rentals']));
        } catch (error) {
            document.getElementById('purchaseError').textContent = esc(error.message || 'The rental could not be completed.');
            document.getElementById('purchaseError').classList.remove('hidden');
            document.getElementById('purchaseStatus').classList.add('hidden');
            submitting = false;
            button.textContent = 'Rent number';
            renderQuote();
        }
    });
})();
</script>
@endsection