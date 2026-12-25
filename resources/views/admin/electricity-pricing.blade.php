@extends('layouts.admin')
@section('title', 'Electricity Pricing')

@section('content')
<main style="padding-top:70px; width:100%; min-height:100vh; background:#0f1115; color:#fff;">
    <div style="padding:30px 28px; max-width:960px;">
        <h1 style="font-size:24px; font-weight:700; margin-bottom:6px;">Electricity pricing</h1>
        <p style="color:#9ca3af; font-size:14px; margin-bottom:22px;">
            The percentage is built into the price and is never shown to customers. At 2%, a customer who pays ₦5,100 gets ₦5,000 on the meter.
        </p>

        @if (session('error') || $errors->any())
            <div style="background:#7f1d1d; padding:12px 16px; border-radius:8px; margin-bottom:18px;">
                {{ session('error') ?: $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.electricity.save') }}">
            @csrf

            <div style="background:#1a1d23; padding:20px; border-radius:12px; margin-bottom:20px;">
                <label for="default_percent" style="display:block; font-weight:600; margin-bottom:8px;">Default service charge (%)</label>
                <input type="number" id="default_percent" name="default_percent" step="0.01" min="0" max="100" required
                    value="{{ old('default_percent', $rates['fee:default'] ?? 0) }}"
                    style="width:160px; padding:10px; border-radius:8px; border:none; color:#111;">
                <label style="display:block; margin-top:12px; font-size:14px; color:#d1d5db;">
                    <input type="checkbox" name="apply_to_all" value="1">
                    Use this for every company (clears the individual values below)
                </label>
            </div>

            <div style="background:#1a1d23; border-radius:12px; overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:14px;">
                    <thead style="background:#222630; text-align:left;">
                        <tr>
                            <th style="padding:12px 16px;">Company</th>
                            <th style="padding:12px 16px;">Meter type</th>
                            <th style="padding:12px 16px;">Limits</th>
                            <th style="padding:12px 16px;">Flutterwave fee</th>
                            <th style="padding:12px 16px;">Charge (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if (empty($companies))
                            <tr><td colspan="5" style="padding:16px; color:#fca5a5;">Companies did not load from Flutterwave. Run electricity:check on the server.</td></tr>
                        @endif
                        @foreach ($companies as $company)
                            @foreach ($company['products'] as $product)
                                @php $key = strtolower($company['code'] . '-' . $product['type']); @endphp
                                <tr style="border-top:1px solid rgba(255,255,255,0.06);">
                                    <td style="padding:10px 16px;">{{ $company['name'] }}</td>
                                    <td style="padding:10px 16px;">{{ $product['type'] }}</td>
                                    <td style="padding:10px 16px; color:#9ca3af;">₦{{ number_format($product['min']) }} – ₦{{ number_format($product['max']) }}</td>
                                    <td style="padding:10px 16px; color:#9ca3af;">₦{{ number_format($product['provider_fee'] ?? 0, 2) }}</td>
                                    <td style="padding:10px 16px;">
                                        <input type="number" step="0.01" min="0" max="100" name="percent[{{ $key }}]"
                                            value="{{ old('percent.' . $key, $rates[$pricing->code($company['code'], $product['type'])] ?? '') }}"
                                            placeholder="Default"
                                            style="width:110px; padding:7px; border-radius:6px; border:none; color:#111;">
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>

            <button type="submit" style="margin-top:18px; background:#16a34a; border:none; padding:11px 24px; border-radius:8px; color:#fff; font-weight:600; cursor:pointer;">
                Save pricing
            </button>
        </form>
    </div>
</main>
@endsection
