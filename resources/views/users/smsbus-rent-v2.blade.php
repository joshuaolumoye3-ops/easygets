@extends('layouts.app')

@section('title', 'Rent a Number')

@section('content')
<div class="min-h-screen bg-slate-50">
    <div class="mx-auto min-h-screen max-w-lg bg-white shadow-sm">
        <header class="sticky top-0 z-30 border-b border-slate-100 bg-white/95 px-4 py-3 backdrop-blur">
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('dashboard') }}" class="flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100" aria-label="Back to dashboard">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="m15 18-6-6 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
                <div class="flex-1 text-center">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-600">Rent number</p>
                    <h1 id="pageTitle" class="mt-0.5 text-base font-bold text-slate-900">Choose country</h1>
                </div>
                <a href="{{ route('history', ['tab' => 'rentals']) }}" class="flex h-10 w-10 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100" aria-label="My rentals">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18" stroke-width="2" stroke-linecap="round"/></svg>
                </a>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-2" aria-label="Rental progress">
                <span id="progress1" class="h-1 rounded-full bg-emerald-700"></span>
                <span id="progress2" class="h-1 rounded-full bg-slate-200"></span>
            </div>
        </header>

        @if($errors->any())
            <div class="mx-4 mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        @if($areas->isEmpty())
            <section class="px-4 py-16 text-center" role="status">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-50 text-3xl">🌍</div>
                <h2 class="mt-5 text-lg font-bold text-slate-900">No rental areas available</h2>
                <p class="mx-auto mt-2 max-w-xs text-sm leading-6 text-slate-500">SMS-Bus did not return any available countries. Please try again shortly.</p>
                <button type="button" onclick="window.location.reload()" class="mt-5 rounded-xl bg-emerald-800 px-5 py-3 text-sm font-bold text-white">Try again</button>
            </section>
        @else
            <section id="countryStep" class="px-4 pb-28 pt-5">
                <div class="rounded-2xl bg-gradient-to-br from-emerald-800 to-emerald-600 p-5 text-white shadow-lg shadow-emerald-900/10">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-100">Step 1 of 2</p>
                    <h2 class="mt-1 text-xl font-bold">Choose a country</h2>
                    <p class="mt-1.5 text-sm leading-6 text-emerald-50">Select the country for your long-term rental number.</p>
                </div>

                <label class="mt-5 block">
                    <span class="sr-only">Search countries</span>
                    <span class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 focus-within:border-emerald-500 focus-within:bg-white focus-within:ring-4 focus-within:ring-emerald-100">
                        <svg class="h-5 w-5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m16 16 4 4" stroke-width="2" stroke-linecap="round"/></svg>
                        <input id="countrySearch" type="search" autocomplete="off" placeholder="Search countries" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none focus:ring-0">
                    </span>
                </label>

                <div class="mt-4 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">Available countries</h3>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">{{ $areas->count() }} areas</span>
                </div>

                <div id="countryList" class="mt-3 divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white">
                    @foreach($areas as $area)
                        @php
                            $areaCode = strtoupper((string) ($area['area_code'] ?? ''));
                            $areaName = (string) ($area['area_title'] ?? $areaCode);
                            $monthlyPrice = (float) ($area['monthly_price'] ?? 0);
                            $minimumMonths = max(1, (int) ($area['min_month'] ?? 1));
                            $availableTotal = (int) ($area['total'] ?? 0);
                        @endphp
                        <button type="button" class="country-option flex w-full items-center gap-3 px-3 py-3.5 text-left transition hover:bg-emerald-50/70" data-code="{{ $areaCode }}" data-name="{{ e($areaName) }}" data-price="{{ $monthlyPrice }}" data-min="{{ $minimumMonths }}" data-total="{{ $availableTotal }}">
                            <img src="https://flagcdn.com/w80/{{ strtolower($areaCode) }}.png" alt="{{ e($areaName) }}" class="h-12 w-12 flex-none rounded-full border-2 border-white object-cover shadow-sm" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <span class="hidden h-12 w-12 flex-none items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">{{ substr($areaCode,0,2) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold text-slate-900">{{ $areaName }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ number_format($availableTotal) }} available · {{ $minimumMonths }} month minimum</span>
                            </span>
                            <span class="flex-none text-right">
                                <span class="block font-bold text-emerald-800">₦{{ number_format($monthlyPrice, 2) }}</span>
                                <span class="text-[11px] text-slate-400">/ month</span>
                            </span>
                            <svg class="h-5 w-5 flex-none text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="m9 18 6-6-6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    @endforeach
                </div>
                <p id="noCountries" class="hidden py-10 text-center text-sm text-slate-500">No countries match your search.</p>
            </section>

            <section id="reviewStep" class="hidden px-4 pb-36 pt-5">
                <button type="button" onclick="showStep(1)" class="mb-4 flex items-center gap-2 text-sm font-semibold text-emerald-700">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="m15 18-6-6 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg> Change country
                </button>

                <div class="rounded-2xl bg-gradient-to-br from-slate-900 to-slate-700 p-5 text-white shadow-lg">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-300">Step 2 of 2</p>
                    <h2 class="mt-1 text-xl font-bold">Review & confirm</h2>
                    <p class="mt-1.5 text-sm text-slate-300">Set the rental period and confirm with your transaction PIN.</p>
                </div>

                <div class="mt-5 rounded-2xl border border-slate-200 p-4">
                    <div class="flex items-center gap-3">
                        <img id="reviewFlag" src="" alt="" class="h-12 w-12 rounded-full border-2 border-white object-cover shadow-sm">
                        <div class="min-w-0 flex-1"><p class="text-xs text-slate-500">Country</p><p id="reviewCountry" class="truncate font-bold text-slate-900">—</p></div>
                    </div>
                    <div class="mt-4 flex items-center gap-3 border-t border-slate-100 pt-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-xl">🌐</div>
                        <div class="min-w-0 flex-1"><p class="text-xs text-slate-500">Intended use</p><p class="font-bold text-slate-900">General use</p></div>
                    </div>
                </div>

                <label for="monthSelect" class="mt-5 block text-sm font-bold text-slate-800">Rental period</label>
                <input id="monthSelect" type="number" inputmode="numeric" min="1" max="120" value="1" class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base font-bold text-slate-900 outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-100">

                <div class="mt-5 rounded-2xl bg-slate-50 p-4">
                    <div class="flex justify-between text-sm text-slate-600"><span>Monthly price</span><strong id="monthlyPrice" class="text-slate-900">₦0.00</strong></div>
                    <div class="mt-3 flex justify-between border-t border-slate-200 pt-3 text-base font-bold text-slate-950"><span>Total</span><span id="totalPrice">₦0.00</span></div>
                </div>

                <div class="mt-5 rounded-xl border border-sky-100 bg-sky-50 px-4 py-3 text-xs leading-5 text-sky-800">The number remains active for the selected term. Incoming SMS will appear in My Rentals.</div>

                <div id="purchaseError" class="mt-4 hidden rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"></div>

                <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5" role="note">
                    <div class="flex items-start gap-3">
                        <div class="mt-0.5 flex h-8 w-8 flex-none items-center justify-center rounded-full bg-amber-100 text-amber-800">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 4.5l-7.1 12.3A2 2 0 0 0 4.9 20h14.2a2 2 0 0 0 1.7-3.2L13.7 4.5a2 2 0 0 0-3.4 0Z" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </div>
                        <div class="min-w-0 text-xs leading-5 text-amber-900">
                            <p>If the temporary number does not receive text messages, you can easily cancel it within <strong>20 minutes</strong> with no loss.</p>
                            <p class="mt-1.5 font-semibold">To prevent number abuse, too many cancellations may result in your rental requests being restricted or banned.</p>
                        </div>
                    </div>
                </div>

                <label for="rentPin" class="mt-5 block text-sm font-bold text-slate-800">Transaction PIN</label>
                <input id="rentPin" type="password" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="••••" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-center text-lg tracking-[0.7em] outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-100">
            </section>
        @endif
    </div>

    @if(!$areas->isEmpty())
    <div class="fixed inset-x-0 bottom-0 z-40 mx-auto max-w-lg border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
        <button id="nextButton" type="button" disabled class="w-full rounded-xl bg-emerald-800 px-4 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-900/10 disabled:cursor-not-allowed disabled:opacity-40">Choose a country</button>
    </div>
    @endif
</div>

<script>
(() => {
    let currentStep = 1;
    let selectedCountry = null;
    let submitting = false;
    let clientRequestId = crypto.randomUUID();

    const countryStep = document.getElementById('countryStep');
    const reviewStep = document.getElementById('reviewStep');
    const nextButton = document.getElementById('nextButton');

    const money = value => '₦' + Number(value || 0).toLocaleString('en-NG', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));

    function showStep(step) {
        currentStep = step;
        countryStep?.classList.toggle('hidden', step !== 1);
        reviewStep?.classList.toggle('hidden', step !== 2);
        document.getElementById('progress1')?.classList.toggle('bg-emerald-700', step >= 1);
        document.getElementById('progress2')?.classList.toggle('bg-emerald-700', step >= 2);
        document.getElementById('progress1')?.classList.toggle('bg-slate-200', step < 1);
        document.getElementById('progress2')?.classList.toggle('bg-slate-200', step < 2);
        document.getElementById('pageTitle').textContent = step === 1 ? 'Choose country' : 'Review rental';
        updateBottomButton();
        window.scrollTo({top: 0, behavior: 'smooth'});
    }
    window.showStep = showStep;

    function updateBottomButton() {
        if (currentStep === 1) {
            nextButton.disabled = !selectedCountry;
            nextButton.textContent = selectedCountry ? 'Continue to review' : 'Choose a country';
            return;
        }

        const monthInput = document.getElementById('monthSelect');
        const pinInput = document.getElementById('rentPin');
        const months = Number(monthInput?.value || 0);
        const periodValid = Number.isInteger(months) && months >= Number(monthInput?.min || 1) && months <= 120;

        nextButton.disabled = submitting || !periodValid || pinInput?.value.length !== 4;
        nextButton.textContent = submitting ? 'Processing rental…' : 'Confirm & rent number';

        if (selectedCountry) {
            document.getElementById('monthlyPrice').textContent = money(selectedCountry.dataset.price);
            document.getElementById('totalPrice').textContent = money(Number(selectedCountry.dataset.price) * months);
        }
    }

    document.querySelectorAll('.country-option').forEach(button => {
        button.addEventListener('click', () => {
            selectedCountry = button;
            document.querySelectorAll('.country-option').forEach(item => item.classList.remove('bg-emerald-50', 'ring-2', 'ring-emerald-500'));
            button.classList.add('bg-emerald-50', 'ring-2', 'ring-emerald-500');

            const monthInput = document.getElementById('monthSelect');
            monthInput.min = String(Math.max(1, Number(button.dataset.min || 1)));
            if (Number(monthInput.value) < Number(monthInput.min)) monthInput.value = monthInput.min;

            document.getElementById('reviewCountry').textContent = button.dataset.name;
            const flag = document.getElementById('reviewFlag');
            flag.src = 'https://flagcdn.com/w80/' + button.dataset.code.toLowerCase() + '.png';
            flag.alt = button.dataset.name;
            updateBottomButton();
        });
    });

    document.getElementById('countrySearch')?.addEventListener('input', event => {
        const query = event.target.value.trim().toLowerCase();
        let visible = 0;
        document.querySelectorAll('.country-option').forEach(item => {
            const matches = item.dataset.name.toLowerCase().includes(query) || item.dataset.code.toLowerCase().includes(query);
            item.classList.toggle('hidden', !matches);
            if (matches) visible++;
        });
        document.getElementById('noCountries').classList.toggle('hidden', visible !== 0);
    });

    document.getElementById('monthSelect')?.addEventListener('input', updateBottomButton);
    document.getElementById('rentPin')?.addEventListener('input', updateBottomButton);

    nextButton?.addEventListener('click', () => {
        if (currentStep === 1 && selectedCountry) {
            showStep(2);
        } else if (currentStep === 2) {
            submitRental();
        }
    });

    async function submitRental() {
        if (!selectedCountry || submitting) return;
        submitting = true;
        updateBottomButton();
        document.getElementById('purchaseError').classList.add('hidden');

        try {
            const response = await fetch(@json(route('smsbus-rent.store')), {
                method: 'POST',
                headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                body: JSON.stringify({
                    area_code: selectedCountry.dataset.code,
                    months: Number(document.getElementById('monthSelect').value),
                    quoted_monthly_price: Number(selectedCountry.dataset.price),
                    purpose: 'General use',
                    pin: document.getElementById('rentPin').value,
                    client_request_id: clientRequestId
                })
            });
            const data = await response.json();
            if (response.status === 409 && data.code === 'PRICE_CHANGED') {
                document.getElementById('purchaseError').textContent = data.message;
                document.getElementById('purchaseError').classList.remove('hidden');
                setTimeout(() => window.location.reload(), 1600);
                return;
            }
            if (data.status === 'failed') clientRequestId = crypto.randomUUID();
            if (!response.ok || !data.success) throw new Error(data.message || 'The rental could not be completed.');
            window.location.href = data.redirect || @json(route('history', ['tab' => 'rentals']));
        } catch (error) {
            const box = document.getElementById('purchaseError');
            box.textContent = escapeHtml(error.message || 'The rental could not be completed.');
            box.classList.remove('hidden');
            submitting = false;
            updateBottomButton();
        }
    }

    showStep(1);
})();
</script>
@endsection
