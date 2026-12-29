@extends('layouts.app')

@section('title', 'Checkout - ' . $product->name)

@section('content')
<div class="max-w-lg mx-auto py-8 px-4 sm:px-6 lg:px_8 font-[Inter]">
    <div class="bg-white rounded-2xl shadow-lg p-6 mb-6">

        {{-- Header --}}
        <div class="flex items-center mb-6">
            <a href="{{ route('logs') }}" class="mr-3 text-gray-400 hover:text-gray-600 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div>
                <h1 class="text-xl font-bold text-gray-800">Checkout</h1>
                <p class="text-sm text-gray-500">Review your order before purchasing</p>
            </div>
        </div>

        {{-- Product Card --}}
        <div class="border border-gray-100 rounded-xl p-5 mb-6 bg-gray-50">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-14 h-14 shrink-0 rounded-2xl bg-white border border-gray-200 flex items-center justify-center overflow-hidden">
                        @if(!empty($product->service_logo_url))
                            <img src="{{ $product->service_logo_url }}" alt="{{ $product->service_name }} logo"
                                class="w-9 h-9 object-contain" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">
                            <span class="hidden w-full h-full flex items-center justify-center bg-green-50 text-green-700 font-bold text-xl">{{ $product->service_initial }}</span>
                        @else
                            <span class="w-full h-full flex items-center justify-center bg-green-50 text-green-700 font-bold text-xl">{{ $product->service_initial }}</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10px] uppercase tracking-wider font-semibold text-gray-400">Service</p>
                        <p class="font-bold text-gray-800 truncate">{{ $product->service_name }}</p>
                    </div>
                </div>
                <div class="shrink-0 flex items-center gap-2 rounded-xl bg-white border border-gray-200 px-2.5 py-2">
                    @if(!empty($product->country_code))
                        <img src="https://flagcdn.com/w40/{{ strtolower($product->country_code) }}.png"
                            alt="{{ $product->country }} flag" class="w-7 h-5 rounded-sm border border-black/5 object-cover"
                            onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">
                        <span class="hidden" aria-hidden="true">🌐</span>
                    @else
                        <span aria-hidden="true">🌐</span>
                    @endif
                    <span class="text-xs font-semibold text-gray-700">{{ $product->country }}</span>
                </div>
            </div>
            <h2 class="font-bold text-gray-800 text-lg mb-2">{{ $product->name }}</h2>
            <p class="text-gray-500 text-sm mb-4">{{ $product->description }}</p>
            <div class="text-2xl font-bold text-green-600">₦{{ number_format($product->price, 2) }}</div>
        </div>

        {{-- Quantity --}}
        <div class="mb-6">
            <label class="block text-sm font-semibold text-gray-700 mb-2">Quantity</label>
            <div class="flex items-center gap-3">
                <button type="button" id="qty-minus"
                    class="w-10 h-10 rounded-lg border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-100 transition font-bold text-lg">−</button>
                <input type="number" id="quantity" value="{{ $product->min_quantity }}" min="{{ $product->min_quantity }}" max="{{ $product->max_quantity }}" readonly
                    class="w-16 text-center border border-gray-200 rounded-lg h-10 font-bold text-gray-800 focus:outline-none">
                <button type="button" id="qty-plus"
                    class="w-10 h-10 rounded-lg border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-gray-100 transition font-bold text-lg">+</button>
            </div>
        </div>

        {{-- Order Summary --}}
        <div class="bg-gray-50 rounded-xl p-4 mb-6 border border-gray-100">
            <div class="flex justify-between text-sm text-gray-600 mb-2">
                <span>Price per unit</span>
                <span class="font-semibold">₦{{ number_format($product->price, 2) }}</span>
            </div>
            <div class="flex justify-between text-sm text-gray-600 mb-2">
                <span>Quantity</span>
                <span class="font-semibold" id="summary-qty">{{ $product->min_quantity }}</span>
            </div>
            <div class="border-t border-gray-200 pt-2 mt-2 flex justify-between font-bold text-gray-800">
                <span>Total</span>
                <span class="text-green-600" id="summary-total">₦{{ number_format($product->price * $product->min_quantity, 2) }}</span>
            </div>
            {{-- Referral split hint (injected by JS when toggle is on) --}}
            <div id="referral-split-summary" class="hidden mt-2 pt-2 border-t border-gray-100 space-y-1"></div>
        </div>

        {{-- ✅ Referral balance toggle --}}
        @include('partials.referral-balance-toggle', [
            'referralBalance' => auth()->user()->referral_balance ?? 0,
            'isPartner'       => auth()->user()->is_partner       ?? false,
        ])

        {{-- PIN Entry --}}
        <div class="mb-6">
            <label class="block text-sm font-semibold text-gray-700 mb-3">Enter your 4-digit PIN</label>
            <div class="flex gap-3 justify-center" id="pin-inputs">
                @for($i = 0; $i < 4; $i++)
                    <input type="password" maxlength="1" inputmode="numeric" pattern="[0-9]"
                        class="pin-digit w-12 h-12 text-center text-xl font-bold border-2 border-gray-200 rounded-xl focus:border-green-500 focus:outline-none transition"
                        data-index="{{ $i }}">
                @endfor
            </div>
        </div>

        {{-- Error / Success Messages --}}
        <div id="error-msg" class="hidden bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl p-3 mb-4"></div>
        <div id="success-msg" class="hidden bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl p-3 mb-4"></div>

        {{-- Submit Button --}}
        <button id="buy-btn" type="button" onclick="submitPurchase()"
            class="w-full bg-brand-green hover:bg-green-700 text-white font-bold py-3 px-6 rounded-xl shadow transition-colors flex items-center justify-center gap-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
            <span id="buy-btn-text">Confirm Purchase</span>
        </button>
    </div>

    <div class="text-center text-xs text-gray-400">Secure delivery by EasyGets</div>
</div>

<script>
const unitPrice = {{ $product->price }};
const productId = {{ $product->id }};
const minQuantity = {{ $product->min_quantity }};
const maxQuantity = {{ $product->max_quantity }};
const walletBalance = {{ auth()->user()->wallet->balance ?? 0 }};
const purchaseToken = @json($product->purchase_token);
const purchaseUrl = @json(route('logs.process', $product->id));

// ── Quantity controls ─────────────────────────────────────────────────────────
document.getElementById('qty-minus').addEventListener('click', function () {
    const input = document.getElementById('quantity');
    if (parseInt(input.value) > minQuantity) {
        input.value = parseInt(input.value) - 1;
        updateSummary();
    }
});

document.getElementById('qty-plus').addEventListener('click', function () {
    const input = document.getElementById('quantity');
    if (parseInt(input.value) < maxQuantity) {
        input.value = parseInt(input.value) + 1;
        updateSummary();
    }
});

function getTotal() {
    return unitPrice * parseInt(document.getElementById('quantity').value);
}

function updateSummary() {
    const qty   = parseInt(document.getElementById('quantity').value);
    const total = unitPrice * qty;

    document.getElementById('summary-qty').textContent   = qty;
    document.getElementById('summary-total').textContent = '₦' + total.toLocaleString('en-NG', { minimumFractionDigits: 2 });

    // Update referral hint whenever quantity changes
    if (window.ReferralToggle) ReferralToggle.updateHint(total);
    updateReferralSplitSummary(total);
    updateBtnLabel(total);
}

// ── Referral split breakdown inside Order Summary ─────────────────────────────
function updateReferralSplitSummary(total) {
    const box = document.getElementById('referral-split-summary');
    if (!box) return;

    const split = window.ReferralToggle
        ? ReferralToggle.getSummary(total)
        : { useReferral: false, referralDeduction: 0, walletDeduction: total };

    if (!split.useReferral || split.referralDeduction <= 0) {
        box.innerHTML = '';
        box.classList.add('hidden');
        return;
    }

    const fmt = (n) => '₦' + n.toLocaleString('en-NG', { minimumFractionDigits: 2 });
    box.innerHTML = `
        <div class="flex justify-between text-sm text-green-700">
            <span>Referral covers</span>
            <span class="font-semibold">-${fmt(split.referralDeduction)}</span>
        </div>
        <div class="flex justify-between text-sm text-gray-600">
            <span>From wallet</span>
            <span class="font-semibold">${fmt(split.walletDeduction)}</span>
        </div>`;
    box.classList.remove('hidden');
}

// ── Update button label with split breakdown ──────────────────────────────────
function updateBtnLabel(total) {
    const btnText = document.getElementById('buy-btn-text');
    if (!btnText) return;

    const split = window.ReferralToggle
        ? ReferralToggle.getSummary(total)
        : { useReferral: false, referralDeduction: 0, walletDeduction: total };

    if (split.useReferral && split.referralDeduction > 0) {
        const fmt = (n) => n.toLocaleString('en-NG', { minimumFractionDigits: 2 });
        btnText.textContent = `Confirm Purchase — ₦${fmt(total)} (₦${fmt(split.walletDeduction)} wallet + ₦${fmt(split.referralDeduction)} referral)`;
    } else {
        btnText.textContent = 'Confirm Purchase';
    }
}

// ── React to toggle changes ───────────────────────────────────────────────────
document.addEventListener('referralToggleChanged', function () {
    const total = getTotal();
    if (window.ReferralToggle) ReferralToggle.updateHint(total);
    updateReferralSplitSummary(total);
    updateBtnLabel(total);
});

// ── PIN input: auto-advance + backspace ───────────────────────────────────────
document.querySelectorAll('.pin-digit').forEach(function (input, index, inputs) {
    input.addEventListener('input', function () {
        this.value = this.value.replace(/[^0-9]/g, '').slice(-1);
        if (this.value && index < inputs.length - 1) inputs[index + 1].focus();
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Backspace' && !this.value && index > 0) inputs[index - 1].focus();
    });
});

function getPin() {
    return Array.from(document.querySelectorAll('.pin-digit')).map(i => i.value);
}

function showError(msg) {
    const el = document.getElementById('error-msg');
    el.textContent = msg;
    el.classList.remove('hidden');
    document.getElementById('success-msg').classList.add('hidden');
}

function showSuccess(msg) {
    const el = document.getElementById('success-msg');
    el.textContent = msg;
    el.classList.remove('hidden');
    document.getElementById('error-msg').classList.add('hidden');
}

// ── Submit ────────────────────────────────────────────────────────────────────
function submitPurchase() {
    const pin = getPin();
    if (pin.some(d => d === '')) {
        showError('Please enter your full 4-digit PIN.');
        return;
    }

    const total = getTotal();

    // ── Client-side referral-aware balance check ──────────────────────────────
    const split = window.ReferralToggle
        ? ReferralToggle.getSummary(total)
        : { useReferral: false, referralDeduction: 0, walletDeduction: total };

    if (walletBalance < split.walletDeduction) {
        const fmt    = (n) => n.toLocaleString('en-NG', { minimumFractionDigits: 2 });
        const needed = fmt(split.walletDeduction);
        const bal    = fmt(walletBalance);

        if (split.useReferral && split.referralDeduction > 0) {
            showError(
                `Your referral balance covers ₦${fmt(split.referralDeduction)},`
                + ` but your wallet still needs ₦${needed} (balance: ₦${bal}). Please fund your wallet.`
            );
        } else {
            showError(`Insufficient balance. You need ₦${needed} but have ₦${bal}. Please fund your wallet.`);
        }
        return;
    }

    // ── Disable button + show spinner ─────────────────────────────────────────
    const btn = document.getElementById('buy-btn');
    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/></svg> Processing...`;

    // ── Fire request ──────────────────────────────────────────────────────────
    fetch(purchaseUrl, {
        method: 'POST',
        headers: {
            'Content-Type':  'application/json',
            'X-CSRF-TOKEN':  '{{ csrf_token() }}',
            'Accept':        'application/json',
        },
        body: JSON.stringify({
            quantity:              parseInt(document.getElementById('quantity').value),
            pin:                   pin,
            purchase_token:        purchaseToken,
            use_referral_balance:  window.ReferralToggle && ReferralToggle.isOn() ? 1 : 0,
        }),
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showSuccess(data.message);
            setTimeout(() => window.location.href = '{{ route("history") }}?tab=logs', 1500);
        } else {
            showError(data.message || 'Purchase failed. Please try again.');
            resetBtn();
            clearPin();
        }
    })
    .catch(() => {
        showError('A network error occurred. Please try again.');
        resetBtn();
    });
}

function resetBtn() {
    const btn = document.getElementById('buy-btn');
    btn.disabled = false;
    btn.innerHTML = `
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
        <span id="buy-btn-text">Confirm Purchase</span>`;
    // Re-sync label after reset
    updateBtnLabel(getTotal());
}

function clearPin() {
    document.querySelectorAll('.pin-digit').forEach(i => i.value = '');
    document.querySelector('.pin-digit').focus();
}
</script>
@endsection