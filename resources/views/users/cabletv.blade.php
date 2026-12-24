@extends('layouts.app')
@section('title', 'TV Subscription')

@section('content')
@php $field = 'w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-full text-gray-700 focus:ring-2 focus:ring-brand-green focus:border-brand-green outline-none disabled:opacity-60'; @endphp
<div class="max-w-md mx-auto px-4 py-8 mt-16 md:mt-0 font-[Inter]">
    <div class="relative flex items-center justify-center mb-8">
        <a href="{{ route('dashboard') }}" aria-label="Back" class="absolute left-0 text-gray-600 hover:text-gray-800">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-800">TV / Cable</h1>
    </div>

    @if($catalogUnavailable ?? false)
        <p class="mb-6 rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800">TV packages are temporarily unavailable. Please try again shortly.</p>
    @endif

    <div id="resultPanel" class="hidden mb-6 rounded-xl border px-4 py-4 text-sm" role="status"></div>

    <form id="cableForm" class="space-y-6" novalidate>
        <div>
            <label for="network" class="block text-sm font-semibold text-gray-700 mb-2">Company</label>
            <select id="network" class="{{ $field }}"><option value="">Choose a company</option></select>
        </div>
        <div>
            <label for="package" class="block text-sm font-semibold text-gray-700 mb-2">Package</label>
            <select id="package" class="{{ $field }}" disabled><option value="">Choose a package</option></select>
        </div>
        <div>
            <label for="smartcard" class="block text-sm font-semibold text-gray-700 mb-2">Smartcard / IUC number</label>
            <div class="flex gap-2">
                <input id="smartcard" inputmode="numeric" maxlength="30" autocomplete="off" class="{{ $field }} flex-1 min-w-0">
                <button type="button" id="verifyBtn" class="px-5 rounded-full border border-brand-green text-brand-green font-semibold disabled:opacity-50">Verify</button>
            </div>
            <p id="customer" class="mt-2 text-sm hidden"></p>
        </div>
        <div>
            <label for="phone" class="block text-sm font-semibold text-gray-700 mb-2">Phone number</label>
            <input id="phone" type="tel" inputmode="numeric" maxlength="11" class="{{ $field }}" placeholder="08012345678">
        </div>
        <div class="flex justify-between text-sm border-t border-gray-100 pt-4">
            <span class="text-gray-500">Wallet balance: ₦{{ number_format($wallet->balance ?? 0, 2) }}</span>
            <span class="font-bold text-gray-800">You pay <span id="price">₦0.00</span></span>
        </div>
        <button type="submit" id="payBtn" class="w-full bg-brand-green text-white font-bold py-3 rounded-lg disabled:opacity-50" disabled>Pay now</button>
    </form>
</div>

<div id="pinModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 px-4">
    <div class="bg-white rounded-2xl shadow-2xl p-6 max-w-sm w-full">
        <h2 class="text-lg font-semibold text-center text-gray-800 mb-3">Confirm purchase</h2>
        <p id="summary" class="mb-4 text-sm text-gray-600 text-center whitespace-pre-line bg-gray-50 rounded-lg p-3"></p>
        <label for="pin" class="block text-sm font-medium text-gray-700 text-center mb-2">Enter your 4-digit PIN</label>
        <input id="pin" type="password" inputmode="numeric" maxlength="4" autocomplete="off" class="w-40 mx-auto block text-center text-2xl tracking-[0.5em] border border-gray-300 rounded-lg py-2">
        <p id="pinError" class="hidden mt-3 text-sm text-center text-red-600"></p>
        <div class="flex gap-3 mt-5">
            <button type="button" id="cancelBtn" class="flex-1 py-3 rounded-xl border border-gray-200 text-gray-600 font-semibold">Cancel</button>
            <button type="button" id="confirmBtn" class="flex-1 py-3 rounded-xl bg-brand-green text-white font-semibold disabled:opacity-50">Confirm</button>
        </div>
    </div>
</div>

<script>
(() => {
    const plans = @json($plans);
    const balance = Number(@json((float) ($wallet->balance ?? 0)));
    const urls = { verify: @json(route('verify.smartcard')), buy: @json(route('cabletv.purchase')) };
    const $ = (id) => document.getElementById(id);
    const money = (v) => '₦' + Number(v).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let verifiedName = null;
    let token = null;

    const uuid = () => crypto.randomUUID ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));

    const company = () => Object.keys(plans || {}).find((name) => plans[name][0].ID === $('network').value);
    const selected = () => company() ? plans[company()][0].PRODUCT.find((p) => p.PACKAGE_ID === $('package').value) : null;

    Object.keys(plans || {}).forEach((name) => $('network').add(new Option(name, plans[name][0].ID)));

    function note(text, ok) {
        $('customer').textContent = text;
        $('customer').className = 'mt-2 text-sm ' + (ok ? 'text-green-700 font-semibold' : 'text-red-600');
    }

    // Any change to what is being bought needs a fresh verification and a fresh request token.
    function reset() {
        verifiedName = null;
        token = null;
        $('customer').className = 'hidden';
        refresh();
    }

    function refresh() {
        const plan = selected();
        $('price').textContent = money(plan ? plan.PACKAGE_AMOUNT : 0);
        $('payBtn').disabled = !(plan && verifiedName && /^0\d{10}$/.test($('phone').value));
    }

    $('network').addEventListener('change', () => {
        $('package').length = 1;
        if (company()) {
            plans[company()][0].PRODUCT.forEach((p) =>
                $('package').add(new Option(`${p.PACKAGE_NAME} - ${money(p.PACKAGE_AMOUNT)}`, p.PACKAGE_ID)));
        }
        $('package').disabled = !company();
        reset();
    });
    $('package').addEventListener('change', reset);
    $('smartcard').addEventListener('input', () => { $('smartcard').value = $('smartcard').value.replace(/\s/g, ''); reset(); });
    $('phone').addEventListener('input', () => { $('phone').value = $('phone').value.replace(/\D/g, ''); token = null; refresh(); });

    async function call(url, body) {
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: body ? JSON.stringify(body) : undefined,
            cache: 'no-store',
        });
        return { ok: response.ok, data: await response.json() };
    }

    $('verifyBtn').addEventListener('click', async () => {
        if (!selected() || !$('smartcard').value) return note('Choose a package and enter your number first.', false);

        const asked = $('package').value + '|' + $('smartcard').value;
        $('verifyBtn').disabled = true;
        $('verifyBtn').textContent = 'Checking…';
        try {
            const { ok, data } = await call(urls.verify, { package: $('package').value, smartCardNo: $('smartcard').value });
            if (asked !== $('package').value + '|' + $('smartcard').value) return;
            verifiedName = ok && data.status ? data.customer_name : null;
            note(verifiedName ? verifiedName : (data.message || 'Verification failed.'), !!verifiedName);
        } catch (e) {
            note('Verification failed. Please try again.', false);
        } finally {
            $('verifyBtn').disabled = false;
            $('verifyBtn').textContent = 'Verify';
            refresh();
        }
    });

    $('cableForm').addEventListener('submit', (event) => {
        event.preventDefault();
        if ($('payBtn').disabled) return;
        const plan = selected();
        if (balance < Number(plan.PACKAGE_AMOUNT)) {
            return show('error', 'Your wallet balance is not enough for this package. Please fund your wallet.');
        }
        $('summary').textContent = `${company()} · ${plan.PACKAGE_NAME}\n${verifiedName}\n${$('smartcard').value}\n${money(plan.PACKAGE_AMOUNT)}`;
        $('pin').value = '';
        $('pinError').classList.add('hidden');
        $('pinModal').classList.remove('hidden');
        $('pin').focus();
    });
    $('cancelBtn').addEventListener('click', () => $('pinModal').classList.add('hidden'));

    function show(kind, message, rows = []) {
        const colours = { success: 'bg-green-50 border-green-200 text-green-800', pending: 'bg-amber-50 border-amber-200 text-amber-800', error: 'bg-red-50 border-red-200 text-red-700' };
        const panel = $('resultPanel');
        panel.className = 'mb-6 rounded-xl border px-4 py-4 text-sm ' + colours[kind];
        panel.replaceChildren();
        [message, ...rows.filter(([, v]) => v).map(([k, v]) => `${k}: ${v}`)].forEach((line, i) => {
            const p = document.createElement('p');
            p.textContent = line;
            if (i === 0) p.className = 'font-semibold';
            panel.appendChild(p);
        });
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function finish(result) {
        const data = result.data || {};
        const rows = [['Package', data.package_name], ['Smartcard', data.smartcard], ['Amount', data.formatted_amount], ['Reference', data.transaction_reference]];
        if (result.status_code === 'success') { token = null; show('success', result.message, rows); return true; }
        if (result.status_code === 'failed') { token = null; show('error', result.message, rows); return true; }
        show('pending', result.message || 'Your purchase is being processed. Check your history shortly.', rows);
        return false;
    }

    $('confirmBtn').addEventListener('click', async () => {
        const pin = $('pin').value;
        if (!/^\d{4}$/.test(pin)) {
            $('pinError').textContent = 'Please enter your 4-digit PIN.';
            return $('pinError').classList.remove('hidden');
        }

        token = token || uuid();
        $('confirmBtn').disabled = true;
        $('confirmBtn').textContent = 'Processing…';
        try {
            const { data } = await call(urls.buy, {
                network: $('network').value, package: $('package').value, smartcardNumber: $('smartcard').value,
                phoneNumber: $('phone').value, pin, client_token: token,
            });
            if (data.error_type === 'pin_validation') {
                $('pinError').textContent = data.message;
                return $('pinError').classList.remove('hidden');
            }
            $('pinModal').classList.add('hidden');
            if (!data.status_code) return show('error', data.message || 'Please check your details and try again.');

            let done = finish(data);
            const statusUrl = data.data && data.data.status_url;
            for (let attempt = 0; !done && statusUrl && attempt < 8; attempt++) {
                await new Promise((resolve) => setTimeout(resolve, 3500));
                done = finish((await call(statusUrl)).data);
            }
        } catch (e) {
            $('pinModal').classList.add('hidden');
            show('pending', 'We could not confirm the result. Check your transaction history before trying again.');
        } finally {
            $('confirmBtn').disabled = false;
            $('confirmBtn').textContent = 'Confirm';
        }
    });
})();
</script>
@endsection
