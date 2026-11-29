@extends('layouts.app')

@section('title', 'History')

@section('content')
<div class="max-w-md mx-auto py-6 min-h-screen bg-gray-50">
    <!-- Header -->
    <div class="relative flex items-center px-4 mb-4 h-12 bg-white">
        <a href="{{ route('dashboard') }}" class="focus:outline-none z-10">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-gray-800 hover:text-green-700" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M12.707 4.293a1 1 0 00-1.414 0L5.586 10l5.707 5.707a1 1 0 001.414-1.414L8.414 10l4.293-4.293a1 1 0 000-1.414z" clip-rule="evenodd" />
            </svg>
        </a>
        <h1 class="absolute inset-0 flex justify-center items-center text-lg font-semibold">History</h1>
    </div>

    <!-- Tabs -->
    <div class="grid grid-cols-6 gap-1 px-2 sm:px-4 mb-6 bg-white py-4">
        <button id="activationsBtn" class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-green-800 text-white transition-colors">One-time</button>
        <button id="rentalsBtn" class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-gray-200 text-gray-600 transition-colors">Rentals</button>
        <button id="socialsBtn"     class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-gray-200 text-gray-600 transition-colors">Socials</button>
        <button id="logsBtn"        class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-gray-200 text-gray-600 transition-colors">Logs</button>
        <button id="esimBtn"        class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-gray-200 text-gray-600 transition-colors">eSIM</button>
        <button id="giftcardsBtn" class="text-center py-2.5 px-1 rounded-full font-semibold text-[10px] sm:text-xs leading-tight whitespace-nowrap bg-gray-200 text-gray-600 transition-colors">Giftcards</button>
    </div>

    <div id="rentalsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out hidden">
        @forelse($rentals as $rental)
            <button type="button" onclick="openRentalModal({{ $rental['id'] }})" class="flex w-full items-center justify-between gap-3 border-b border-gray-200 bg-white px-2 py-4 text-left hover:bg-emerald-50/50">
                <span class="flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-full bg-emerald-50 text-xs font-bold text-emerald-800">{{ strtoupper($rental['area_code']) }}</span>
                    <span class="min-w-0"><span class="block truncate font-semibold text-gray-900">{{ $rental['dialing_code'] ? '+' . $rental['dialing_code'] . ' ' : '' }}{{ $rental['mobile_number'] ?? 'Rental pending' }}</span><span class="mt-0.5 block truncate text-xs text-gray-500">{{ $rental['area_name'] }}{{ $rental['purpose'] ? ' · ' . $rental['purpose'] : '' }}</span><span class="mt-0.5 block text-xs text-gray-400">Expires {{ $rental['expires_at'] ? \Carbon\Carbon::parse($rental['expires_at'])->format('M d, Y') : 'after confirmation' }}</span></span>
                </span>
                <span class="flex-shrink-0 text-right"><span class="block text-sm font-bold text-gray-900">₦{{ $rental['amount'] }}</span><span class="mt-1 inline-block text-xs font-semibold {{ $rental['status'] === 'active' ? 'text-emerald-700' : ($rental['status'] === 'failed' ? 'text-red-700' : 'text-amber-700') }}">{{ ucfirst($rental['status']) }}</span></span>
            </button>
        @empty
            <div class="py-12 text-center">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-800"><svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h4" stroke-width="1.8" stroke-linecap="round"/></svg></div>
                <p class="font-semibold text-gray-800">No rented numbers yet</p>
                <p class="mt-1 text-sm text-gray-500">Rent a number to keep its incoming SMS in one place.</p>
                <a href="{{ route('smsbus-rent.index') }}" class="mt-4 inline-flex items-center gap-2 bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Browse available numbers</a>
            </div>
        @endforelse
    </div>

    <!-- ══════════════════════════════════════════════════════════
         ACTIVATIONS TAB
    ══════════════════════════════════════════════════════════ -->
    <div id="activationsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out">
        <div id="pollingIndicator" class="hidden bg-blue-50 border border-blue-200 rounded-lg p-3 flex items-center space-x-2">
            <div class="animate-spin rounded-full h-4 w-4 border-2 border-blue-600 border-t-transparent"></div>
            <span class="text-sm text-blue-700 font-medium">Auto-checking for SMS codes...</span>
        </div>

        @forelse($activations as $activation)
            <div data-activation-id="{{ $activation['id'] }}"
                 data-otp-order-id="{{ $activation['request_id'] ?? '' }}"
                 data-otp-status="{{ $activation['raw_status'] ?? '' }}"
                 onclick="openActivationModal(event, {{ $activation['id'] }})"
                 class="cursor-pointer flex items-center justify-between bg-white p-4 rounded-xl shadow-sm hover:shadow-md transition-shadow relative group">
                <div class="flex items-center space-x-3">
                    <img src="https://flagcdn.com/w40/{{ $activation['flag'] }}.png"
                         alt="flag"
                         class="w-10 h-10 rounded-full object-cover border-2 border-gray-100">
                    <div>
                        <p class="font-semibold text-gray-800">{{ $activation['number'] }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $activation['service_name'] }} • {{ $activation['country_name'] }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $activation['date'] }}</p>
                    </div>
                </div>
                <div class="text-right">
                    <span class="otp-status inline-block px-2 py-1 text-xs font-semibold rounded-full mt-1
                        {{ $activation['raw_status'] === 'completed' ? 'bg-green-100 text-green-700' :
                          ($activation['raw_status'] === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-700') }}">
                        {{ $activation['status'] }}
                    </span>
                    @if($activation['raw_status'] === 'pending')
                        <div class="hidden group-hover:flex items-center space-x-1 text-xs text-blue-600 mt-1">
                            <div class="animate-spin rounded-full h-3 w-3 border-2 border-blue-600 border-t-transparent"></div>
                            <span>Checking...</span>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-12">
                <div class="text-6xl mb-4">📱</div>
                <p class="text-gray-500 font-medium">No activation history yet</p>
                <p class="text-sm text-gray-400 mt-1">Your SMS activations will appear here</p>
            </div>
        @endforelse
    </div>

    <!-- ══════════════════════════════════════════════════════════
         SOCIALS TAB
    ══════════════════════════════════════════════════════════ -->
    <div id="socialsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out hidden">

        <div id="socialPollingIndicator" class="hidden bg-purple-50 border border-purple-200 rounded-lg p-3 flex items-center space-x-2">
            <div class="animate-spin rounded-full h-4 w-4 border-2 border-purple-600 border-t-transparent"></div>
            <span class="text-sm text-purple-700 font-medium">Updating order statuses...</span>
        </div>

        @forelse($socialBoosts as $boost)
            <div id="social-card-{{ $boost['id'] }}"
                 onclick="openSocialModal({{ $boost['id'] }})"
                 class="cursor-pointer flex items-center justify-between bg-white p-4 rounded-xl shadow-sm hover:shadow-md transition-shadow">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center text-xl">
                        {{ $boost['service_logo'] }}
                    </div>
                    <div>
                        <p class="font-semibold text-gray-800">{{ $boost['service_name'] }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $boost['category'] }} • {{ number_format($boost['quantity']) }} • {{ $boost['provider_label'] }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $boost['date'] }}</p>
                    </div>
                </div>
                <div class="text-right">
                    <span id="social-badge-{{ $boost['id'] }}"
                          class="inline-block px-2 py-1 text-xs font-semibold rounded-full mt-1 {{ socialBadgeClass($boost['raw_status']) }}">
                        {{ $boost['status'] }}
                    </span>
                    @if(in_array($boost['raw_status'], ['pending', 'processing']))
                        <div id="social-spinner-{{ $boost['id'] }}" class="flex items-center justify-end space-x-1 text-xs text-purple-600 mt-1">
                            <div class="animate-spin rounded-full h-3 w-3 border-2 border-purple-400 border-t-transparent"></div>
                            <span>Checking...</span>
                        </div>
                    @endif
                    @if($boost['quantity'] > 0 && $boost['remains'] !== null)
                        @php $pct = max(0, min(100, round(($boost['quantity'] - $boost['remains']) / $boost['quantity'] * 100))); @endphp
                        <div id="social-progress-bar-{{ $boost['id'] }}" class="w-16 mt-1 ml-auto">
                            <div class="w-full bg-gray-200 rounded-full h-1">
                                <div id="social-progress-fill-{{ $boost['id'] }}"
                                     class="bg-purple-500 h-1 rounded-full transition-all"
                                     style="width: {{ $pct }}%"></div>
                            </div>
                            <p id="social-progress-pct-{{ $boost['id'] }}" class="text-xs text-gray-400 text-right mt-0.5">{{ $pct }}%</p>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-12">
                <div class="text-6xl mb-4">🚀</div>
                <p class="text-gray-500 font-medium">No social boost history yet</p>
                <p class="text-sm text-gray-400 mt-1">Your social orders will appear here</p>
                <a href="{{ route('social-boost.index') }}" class="inline-block mt-4 px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors">
                    Start Boosting
                </a>
            </div>
        @endforelse
    </div>

    <!-- ══════════════════════════════════════════════════════════
         LOGS TAB
    ══════════════════════════════════════════════════════════ -->
    <div id="logsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out hidden">

        @if(empty($logs) || count($logs) === 0)
            <div class="logs-empty">
                <div class="logs-empty-icon">
                    <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                              d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                    </svg>
                </div>
                <h3>No logs orders yet</h3>
                <p>Once you purchase a logs access package, your credentials and order status will appear here.</p>
                <a href="{{ route('logs') }}">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Browse Logs Products
                </a>
            </div>
        @else
            @foreach($logs as $log)
                @php
                    $credentials = [];
                    if (!empty($log['credentials']) && is_array($log['credentials'])) {
                        $credentials = array_values($log['credentials']);
                    } elseif (!empty($log['login_details'])) {
                        $credentials = [trim($log['login_details'])];
                    }
                    $fulfilledCount = count(array_filter($credentials, function ($value) {
                        return trim((string)$value) !== '';
                    }));
                    $quantity = max(1, intval($log['quantity'] ?? ($fulfilledCount ?: 1)));
                    $isFulfilled = $fulfilledCount === $quantity;
                    $isPending = strtolower($log['status'] ?? '') === 'pending';
                    $statusText = $isFulfilled
                        ? 'Fulfilled'
                        : ($isPending
                            ? ($fulfilledCount > 0 ? "Partial ({$fulfilledCount}/{$quantity})" : 'Pending')
                            : ucfirst($log['status'] ?? 'Unknown'));
                    $chipClass = $isFulfilled ? 'chip-fulfilled' : ($isPending ? 'chip-pending' : 'chip-failed');
                    $firstCredential = '';
                    foreach ($credentials as $cred) {
                        if (trim((string)$cred) !== '') {
                            $firstCredential = $cred;
                            break;
                        }
                    }
                @endphp
                <div class="log-card cursor-pointer hover:shadow-md transition-shadow" onclick="openLogsModal({{ $log['id'] }})" id="log-{{ $log['id'] }}">
                    {{-- Header row --}}
                    <div class="log-card-head">
                        <div class="log-icon {{ $isFulfilled ? 'fulfilled' : '' }}">
                            @if($isFulfilled)
                                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            @else
                                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            @endif
                        </div>

                        <div class="log-meta">
                            <div class="log-name">{{ $log['product_name'] ?? $log['service_name'] ?? 'Logs' }}</div>
                            <div class="log-sub">
                                @if(!empty($log['reference']))
                                    <span class="log-ref">{{ $log['reference'] }}</span>
                                @endif
                                @if(!empty($log['country']))
                                    <span class="log-sep"></span>
                                    <span>{{ $log['country'] }}</span>
                                @endif
                                <span class="log-sep"></span>
                                <span class="log-amt">{{ $log['amount'] ?? '₦0.00' }}</span>
                                @if($quantity > 1)
                                    <span class="log-sep"></span>
                                    <span>{{ $fulfilledCount }}/{{ $quantity }} delivered</span>
                                @endif
                                <span class="log-sep"></span>
                                <span>{{ $log['date'] ?? 'N/A' }}</span>
                            </div>
                        </div>

                        <div style="flex-shrink:0;">
                                <span class="log-status-chip {{ $chipClass }}">
                                    <span class="dot"></span>
                                    {{ $statusText }}
                                </span>
                            </div>
                        </div>
                </div>{{-- .log-card --}}
            @endforeach
        @endif

    </div>{{-- #logsContent --}}

    <!-- ══════════════════════════════════════════════════════════
         ESIM TAB
    ══════════════════════════════════════════════════════════ -->
    <div id="esimsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out hidden">
        @forelse($esims as $esim)
            <div onclick="openEsimModal({{ $esim['id'] }})"
                 class="cursor-pointer flex items-center justify-between bg-white p-4 rounded-xl shadow-sm hover:shadow-md transition-shadow">
                <div class="flex items-center space-x-3">
                    @if(!empty($esim['country_code']))
                        <img src="https://flagcdn.com/w40/{{ $esim['country_code'] }}.png" alt="flag"
                             class="w-10 h-10 rounded-full object-cover border-2 border-gray-100"
                             onerror="this.outerHTML='<div class=&quot;w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-lg&quot;>📶</div>'">
                    @else
                        <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-lg">📶</div>
                    @endif
                    <div>
                        <p class="font-semibold text-gray-800">{{ $esim['country_name'] }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ $esim['package'] ?? 'eSIM Plan' }}{{ $esim['validity'] ? ' • ' . $esim['validity'] : '' }}
                        </p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $esim['date'] }}</p>
                    </div>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold text-gray-900 mb-1">{{ $esim['amount'] }}</p>
                    <span class="inline-block px-2 py-1 text-xs font-semibold rounded-full {{ esimBadgeClass($esim['raw_status']) }}">
                        {{ $esim['status'] }}
                    </span>
                </div>
            </div>
        @empty
            <div class="text-center py-12">
                <div class="text-6xl mb-4">📶</div>
                <p class="text-gray-500 font-medium">No eSIM purchases yet</p>
                <p class="text-sm text-gray-400 mt-1">Your eSIM orders will appear here</p>
                <a href="{{ route('esim') }}" class="inline-block mt-4 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                    Browse eSIM Plans
                </a>
            </div>
        @endforelse
    </div>{{-- #esimsContent --}}

    <!-- ══════════════════════════════════════════════════════════
         GIFTCARDS TAB
    ══════════════════════════════════════════════════════════ -->
    <div id="giftcardsContent" class="space-y-3 px-4 transition-all duration-500 ease-in-out hidden">
        @forelse($giftcards as $giftcard)
            <div onclick="openGiftcardModal({{ $giftcard['id'] }})"
                 class="cursor-pointer flex flex-col gap-3 bg-white p-4 rounded-xl shadow-sm hover:shadow-md transition-shadow {{ !empty($giftcard['failure_reason']) ? 'border border-red-100' : '' }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center space-x-3 min-w-0">
                        @if(!empty($giftcard['image']))
                            <img src="{{ $giftcard['image'] }}" alt="giftcard"
                                 class="w-10 h-10 rounded-lg object-cover border-2 border-gray-100 flex-shrink-0"
                                 onerror="this.outerHTML='<div class=&quot;w-10 h-10 rounded-lg bg-amber-100 flex items-center justify-center text-lg&quot;>🎁</div>'">
                        @else
                            <div class="w-10 h-10 rounded-lg bg-amber-100 flex items-center justify-center text-xl flex-shrink-0">🎁</div>
                        @endif
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800 truncate">{{ $giftcard['title'] ?? 'Giftcard' }}</p>
                            <p class="text-xs text-gray-500 mt-0.5 truncate">
                                {{ ucfirst($giftcard['type'] ?? 'purchase') }} • {{ $giftcard['reference'] ?? 'N/A' }}
                            </p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $giftcard['date'] }}</p>
                        </div>
                    </div>
                    <div class="text-right flex-shrink-0">
                        <p class="text-sm font-semibold text-gray-900 mb-1">{{ $giftcard['amount'] }}</p>
                        @php $giftcardStatus = strtolower($giftcard['raw_status'] ?? ''); @endphp
                        <span class="inline-block px-2 py-1 text-xs font-semibold rounded-full {{ in_array($giftcardStatus, ['success', 'completed'], true) ? 'bg-green-100 text-green-700' : (in_array($giftcardStatus, ['failed', 'rejected', 'refunded'], true) ? 'bg-red-100 text-red-700' : (in_array($giftcardStatus, ['pending', 'processing'], true) ? 'bg-yellow-100 text-yellow-800' : 'bg-gray-100 text-gray-700')) }}">
                            {{ $giftcard['status'] ?? 'Unknown' }}
                        </span>
                    </div>
                </div>
                @if(!empty($giftcard['failure_reason']))
                    <div class="flex gap-2 rounded-lg border border-red-100 bg-red-50 px-3 py-2.5 text-left" role="note">
                        <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-red-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm-.75-11a.75.75 0 011.5 0v4a.75.75 0 01-1.5 0V7zm.75 8a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
                        <div class="min-w-0"><p class="text-xs font-bold text-red-800">{{ $giftcardStatus === 'refunded' ? 'Refund information' : 'Why this order failed' }}</p><p class="mt-0.5 text-xs leading-5 text-red-700">{{ $giftcard['failure_reason'] }}</p></div>
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center py-12">
                <div class="text-6xl mb-4">🎁</div>
                <p class="text-gray-500 font-medium">No giftcard history yet</p>
                <p class="text-sm text-gray-400 mt-1">Your giftcard orders will appear here</p>
                <a href="{{ route('giftcards.index') }}" class="inline-block mt-4 px-6 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition-colors">
                    Buy Giftcards
                </a>
            </div>
        @endforelse
    </div>{{-- #giftcardsContent --}}

</div>{{-- .max-w-md --}}

<!-- ══════════════════════════════════════════════════════════
     ACTIVATION MODAL
══════════════════════════════════════════════════════════ -->
<div id="activationModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto"></div>
</div>

<div id="rentalModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="rentalModalTitle">
    <div class="max-h-[94vh] w-full max-w-xl overflow-y-auto bg-white shadow-2xl">
        <div id="rentalModalBody"></div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     SOCIAL BOOST MODAL
══════════════════════════════════════════════════════════ -->
<div id="socialModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto"></div>
</div>

<!-- ══════════════════════════════════════════════════════════
     LOGS MODAL
══════════════════════════════════════════════════════════ -->
<div id="logsModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto"></div>
</div>

<!-- ══════════════════════════════════════════════════════════
     ESIM MODAL
══════════════════════════════════════════════════════════ -->
<div id="esimModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto"></div>
</div>

<div id="giftcardModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] overflow-y-auto"></div>
</div>

<!-- Full-screen image viewer (eSIM QR codes / setup images) -->
<div id="esimImageModal" class="fixed inset-0 bg-black bg-opacity-90 hidden items-center justify-center z-[60]">
    <button id="closeEsimImageModal" class="absolute top-5 right-5 text-white hover:text-gray-300 text-4xl font-bold">&times;</button>
    <img id="esimFullScreenImage" src="" alt="" class="max-w-[90%] max-h-[90%] object-contain rounded-lg">
</div>

@include('partials.footer')

@php
function socialBadgeClass(string $status): string {
    return match($status) {
        'success', 'completed' => 'bg-green-100 text-green-700',
        'processing'           => 'bg-blue-100 text-blue-700',
        'pending'              => 'bg-yellow-100 text-yellow-700',
        'partial'              => 'bg-orange-100 text-orange-700',
        'failed'               => 'bg-red-100 text-red-700',
        'cancelled'            => 'bg-gray-100 text-gray-700',
        'refunded'             => 'bg-purple-100 text-purple-700',
        default                => 'bg-gray-100 text-gray-700',
    };
}

function esimBadgeClass(string $status): string {
    return match($status) {
        'success', 'completed' => 'bg-green-100 text-green-700',
        'pending'              => 'bg-yellow-100 text-yellow-700',
        'failed'               => 'bg-red-100 text-red-700',
        'cancelled'            => 'bg-gray-100 text-gray-700',
        'refunded'             => 'bg-purple-100 text-purple-700',
        default                => 'bg-gray-100 text-gray-700',
    };
}
@endphp

{{-- ══════════════════════════════════════════════════════════
     STYLES
══════════════════════════════════════════════════════════ --}}
<style>
/* ── Animations ──────────────────────────────────────────── */
@keyframes spin      { to { transform: rotate(360deg); } }
@keyframes pulse     { 0%,100%{opacity:1} 50%{opacity:.5} }
@keyframes slide-in  { from{transform:translateX(100%);opacity:0} to{transform:translateX(0);opacity:1} }
@keyframes slide-out { from{transform:translateX(0);opacity:1}    to{transform:translateX(100%);opacity:0} }
@keyframes logPulse  { 0%,100%{opacity:1} 50%{opacity:.35} }

.animate-spin      { animation: spin 1s linear infinite; }
.animate-pulse     { animation: pulse 2s cubic-bezier(.4,0,.6,1) infinite; }
.animate-slide-in  { animation: slide-in .3s ease-out; }
.animate-slide-out { animation: slide-out .3s ease-out; }

/* ── Log cards ───────────────────────────────────────────── */
.log-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    margin-bottom: 14px;
    overflow: hidden;
    transition: border-color .2s, box-shadow .2s, transform .2s;
    cursor: pointer;
}
.log-card:hover {
    border-color: #d1d5db;
    box-shadow: 0 4px 12px rgba(0,0,0,.08);
    transform: translateY(-2px);
}

.log-card-head {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 18px 14px;
}

.log-icon {
    width: 44px; height: 44px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 20px; flex-shrink: 0;
    background: rgba(107,114,128,.08);
    border: 1px solid rgba(107,114,128,.15);
    color: #6b7280;
}
.log-icon.fulfilled {
    background: rgba(16,185,129,.1);
    border-color: rgba(16,185,129,.2);
    color: #059669;
}

.log-meta { flex: 1; min-width: 0; }
.log-name {
    font-size: 14px; font-weight: 700; color: #111827;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    margin-bottom: 5px;
}
.log-sub {
    display: flex; align-items: center; gap: 7px;
    font-size: 12px; color: #9ca3af; flex-wrap: wrap;
}
.log-ref {
    font-family: ui-monospace, monospace; font-size: 11px; font-weight: 600;
    color: #4f46e5;
    background: rgba(79,70,229,.08);
    border: 1px solid rgba(79,70,229,.15);
    padding: 2px 7px; border-radius: 6px;
}
.log-amt   { color: #d97706; font-weight: 700; font-family: ui-monospace, monospace; }
.log-sep   { width: 3px; height: 3px; border-radius: 50%; background: #d1d5db; flex-shrink: 0; }

/* Status chips */
.log-status-chip {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 11px; border-radius: 20px;
    font-size: 11.5px; font-weight: 700; white-space: nowrap;
}
.log-status-chip .dot { width: 6px; height: 6px; border-radius: 50%; }
.chip-fulfilled { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
.chip-fulfilled .dot { background: #10b981; }
.chip-pending   { background: #fffbeb; color: #92400e; border: 1px solid #fcd34d; }
.chip-pending   .dot { background: #f59e0b; animation: logPulse 2s infinite; }
.chip-failed    { background: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }
.chip-failed    .dot { background: #ef4444; }

/* Credentials block */
.log-creds {
    margin: 0 18px 16px;
    background: #f9fafb;
    border: 1px solid #d1fae5;
    border-left: 3px solid #10b981;
    border-radius: 0 10px 10px 0;
    padding: 14px 16px;
    position: relative;
}
.log-creds-title {
    display: flex; align-items: center; gap: 7px;
    font-size: 11px; font-weight: 700;
    color: #065f46; margin-bottom: 10px;
    text-transform: uppercase; letter-spacing: 0.6px;
}
.log-creds-body {
    font-family: ui-monospace, monospace;
    font-size: 12.5px; color: #374151;
    white-space: pre-wrap; word-break: break-all; line-height: 1.8;
    margin: 0;
}
.log-copy-btn {
    position: absolute; top: 12px; right: 12px;
    background: #fff; border: 1px solid #d1d5eb;
    color: #4f46e5; border-radius: 8px;
    padding: 5px 11px; font-size: 11.5px; font-weight: 700;
    cursor: pointer; font-family: inherit;
    display: flex; align-items: center; gap: 5px;
    transition: background .2s, color .2s, border-color .2s;
}
.log-copy-btn:hover { background: #4f46e5; color: #fff; border-color: #4f46e5; }
.log-copy-btn.copied {
    background: #ecfdf5; border-color: #a7f3d0; color: #065f46;
}

/* Admin notes */
.log-notes {
    margin: 0 18px 16px;
    background: #fffbeb;
    border: 1px solid #fcd34d;
    border-radius: 10px;
    padding: 12px 15px;
    font-size: 12.5px; color: #92400e; line-height: 1.6;
}
.log-notes-label {
    font-size: 11px; font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.6px;
    color: #b45309; margin-bottom: 4px;
}

/* Pending state */
.log-pending-block {
    margin: 0 18px 18px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 18px 20px;
    display: flex; gap: 14px; align-items: flex-start;
}
.log-pending-icon {
    width: 42px; height: 42px; border-radius: 10px;
    background: #fffbeb; border: 1px solid #fcd34d;
    display: flex; align-items: center; justify-content: center;
    color: #d97706; flex-shrink: 0;
}
.log-pending-text h4 {
    font-size: 14px; font-weight: 700; color: #111827; margin: 0 0 5px;
}
.log-pending-text p {
    font-size: 13px; color: #6b7280; margin: 0; line-height: 1.6;
}
.log-pending-steps {
    display: flex; gap: 6px; margin-top: 12px; flex-wrap: wrap;
}
.log-pending-step {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 11.5px; color: #9ca3af;
    background: #fff; border: 1px solid #e5e7eb;
    padding: 4px 10px; border-radius: 20px;
}
.log-pending-step.done {
    color: #065f46; border-color: #a7f3d0; background: #ecfdf5;
}

/* Logs empty state */
.logs-empty {
    padding: 64px 24px; text-align: center;
    display: flex; flex-direction: column; align-items: center; gap: 14px;
}
.logs-empty-icon {
    width: 64px; height: 64px; border-radius: 14px;
    background: rgba(79,70,229,.08); border: 1px solid rgba(79,70,229,.18);
    display: flex; align-items: center; justify-content: center;
    color: #4f46e5; margin-bottom: 4px;
}
.logs-empty h3 { font-size: 16px; font-weight: 700; color: #374151; margin: 0; }
.logs-empty p  { font-size: 13px; color: #9ca3af; max-width: 280px; line-height: 1.7; margin: 0; }
.logs-empty a  {
    display: inline-flex; align-items: center; gap: 7px;
    height: 38px; padding: 0 18px;
    background: rgba(79,70,229,.08); color: #4f46e5;
    border: 1px solid rgba(79,70,229,.2); border-radius: 10px;
    font-size: 13px; font-weight: 700; text-decoration: none;
    transition: background .2s, color .2s;
}
.logs-empty a:hover { background: #4f46e5; color: #fff; }
</style>

{{-- ══════════════════════════════════════════════════════════
     JAVASCRIPT
══════════════════════════════════════════════════════════ --}}
<script>
// ─── Server data ──────────────────────────────────────────────────────────────
const ALL_ACTIVATIONS   = @json($activations);
const ALL_RENTALS       = @json($rentals ?? []);
const ALL_SOCIAL_BOOSTS = @json($socialBoosts);
const ALL_LOGS          = @json($logs ?? []);
const ALL_ESIMS         = @json($esims ?? []);
const ALL_GIFTCARDS     = @json($giftcards ?? []);

// Build a keyed map for quick O(1) lookup in modal
const logsData = {};
ALL_LOGS.forEach(log => { logsData[log.id] = log; });

const esimsData = {};
ALL_ESIMS.forEach(e => { esimsData[e.id] = e; });

const giftcardsData = {};
ALL_GIFTCARDS.forEach(g => { giftcardsData[g.id] = g; });

// ─── State ────────────────────────────────────────────────────────────────────
let pollingInterval         = null;
let currentActivationId     = null;
let currentSocialBoostId    = null;
let globalPollingInterval   = null;
let socialPollingInterval   = null;
let activationPollingStatus = {};   // { activationId: true/false }
let socialPollingStatus     = {};   // { boostId: true/false }
let socialLiveData          = {};   // { boostId: latestDataFromApi }

// ─── Badge helpers (mirrors PHP) ─────────────────────────────────────────────
function badgeClass(status) {
    const map = {
        success:    'bg-green-100 text-green-700',
        completed:  'bg-green-100 text-green-700',
        processing: 'bg-blue-100 text-blue-700',
        pending:    'bg-yellow-100 text-yellow-700',
        partial:    'bg-orange-100 text-orange-700',
        failed:     'bg-red-100 text-red-700',
        cancelled:  'bg-gray-100 text-gray-700',
        refunded:   'bg-purple-100 text-purple-700',
    };
    return map[status] || 'bg-gray-100 text-gray-700';
}

function statusLabel(status) {
    const map = {
        pending:    'Processing',
        processing: 'In Progress',
        success:    'Completed',
        completed:  'Completed',
        partial:    'Partial',
        failed:     'Failed',
        cancelled:  'Cancelled',
        refunded:   'Refunded',
    };
    return map[status] || (status ? status.charAt(0).toUpperCase() + status.slice(1) : '');
}

// ═════════════════════════════════════════════════════════════════════════════
// DOM READY
// ═════════════════════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', function () {

    // ── Activation background polling ──────────────────────────────────────
    ALL_ACTIVATIONS.forEach(a => {
        if (a.raw_status === 'pending') activationPollingStatus[a.id] = true;
    });
    if (Object.keys(activationPollingStatus).length > 0) startGlobalPolling();

    // ── Social boost background polling ───────────────────────────────────
    const pendingSocials = ALL_SOCIAL_BOOSTS.filter(
        b => b.raw_status === 'pending' || b.raw_status === 'processing'
    );
    if (pendingSocials.length > 0) {
        pendingSocials.forEach(b => { socialPollingStatus[b.id] = true; });
        startSocialPolling();
    }

    // ── Tab switching ──────────────────────────────────────────────────────
    document.getElementById('activationsBtn').addEventListener('click', () => showTab('activations'));
    document.getElementById('socialsBtn').addEventListener('click',     () => showTab('socials'));
    document.getElementById('logsBtn').addEventListener('click',        () => showTab('logs'));
    document.getElementById('esimBtn').addEventListener('click',        () => showTab('esim'));
    document.getElementById('giftcardsBtn').addEventListener('click',   () => showTab('giftcards'));
    document.getElementById('rentalsBtn').addEventListener('click',     () => showTab('rentals'));
    document.getElementById('giftcardModal').addEventListener('click', e => { if (e.target === e.currentTarget) closeGiftcardModal(); });
    document.getElementById('rentalModal').addEventListener('click', e => { if (e.target === e.currentTarget) closeRentalModal(); });

    // ── URL param redirect ─────────────────────────────────────────────────
    const tabParam = new URLSearchParams(window.location.search).get('tab');
    if (tabParam === 'logs')    showTab('logs');
    else if (tabParam === 'socials') showTab('socials');
    else if (tabParam === 'esim')    showTab('esim');
    else if (tabParam === 'giftcards') showTab('giftcards');
    else if (tabParam === 'rentals') showTab('rentals');
    else showTab('activations');

    // ── Modal backdrop click ───────────────────────────────────────────────
    document.getElementById('activationModal').addEventListener('click', e => {
        if (e.target === e.currentTarget) closeActivationModal();
    });
    document.getElementById('socialModal').addEventListener('click', e => {
        if (e.target === e.currentTarget) closeSocialModal();
    });
    document.getElementById('logsModal').addEventListener('click', e => {
        if (e.target === e.currentTarget) closeLogsModal();
    });
    document.getElementById('esimModal').addEventListener('click', e => {
        if (e.target === e.currentTarget) closeEsimModal();
    });
    document.getElementById('closeEsimImageModal').addEventListener('click', closeEsimImageModal);
    document.getElementById('esimImageModal').addEventListener('click', e => {
        if (e.target === e.currentTarget) closeEsimImageModal();
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// TAB SWITCHING
// ═════════════════════════════════════════════════════════════════════════════
function showTab(tab) {
    ['activationsContent', 'socialsContent', 'logsContent', 'esimsContent', 'giftcardsContent', 'rentalsContent'].forEach(id => {
        document.getElementById(id)?.classList.add('hidden');
    });
    const btnIds = { activations: 'activationsBtn', socials: 'socialsBtn', logs: 'logsBtn', esim: 'esimBtn', giftcards: 'giftcardsBtn', rentals: 'rentalsBtn' };
    Object.values(btnIds).forEach(id => {
        const btn = document.getElementById(id);
        if (!btn) return;
        btn.classList.remove('bg-green-800', 'text-white');
        btn.classList.add('bg-gray-200', 'text-gray-600');
    });
    const contentId = tab === 'activations' ? 'activationsContent'
                    : tab === 'socials'      ? 'socialsContent'
                    : tab === 'esim'         ? 'esimsContent'
                    : tab === 'giftcards'    ? 'giftcardsContent'
                    : tab === 'rentals'      ? 'rentalsContent'
                    : 'logsContent';
    document.getElementById(contentId)?.classList.remove('hidden');
    const activeBtn = document.getElementById(btnIds[tab]);
    if (activeBtn) {
        activeBtn.classList.remove('bg-gray-200', 'text-gray-600');
        activeBtn.classList.add('bg-green-800', 'text-white');
    }
}

// ═════════════════════════════════════════════════════════════════════════════
// LOGS — copy credentials inline (no modal needed)
// ═════════════════════════════════════════════════════════════════════════════
function copyLogCreds(id) {
    const body = document.getElementById('creds-body-' + id);
    const btn  = document.getElementById('copy-btn-' + id);
    if (!body || !btn) return;

    navigator.clipboard.writeText(body.innerText).then(function () {
        btn.classList.add('copied');
        btn.innerHTML = `<svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
        </svg> Copied!`;
        setTimeout(function () {
            btn.classList.remove('copied');
            btn.innerHTML = `<svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
            </svg> Copy`;
        }, 2500);
    }).catch(function () {
        // Fallback: select the text so the user can Ctrl+C
        const range = document.createRange();
        range.selectNodeContents(body);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
    });
}

// ═════════════════════════════════════════════════════════════════════════════
// SOCIAL BOOST POLLING
// ═════════════════════════════════════════════════════════════════════════════
function startSocialPolling() {
    if (socialPollingInterval) return;
    document.getElementById('socialPollingIndicator')?.classList.remove('hidden');

    // Fire once immediately, then every 6 s
    Object.keys(socialPollingStatus).forEach(id => pollOneSocialBoost(parseInt(id)));

    socialPollingInterval = setInterval(() => {
        const stillPending = Object.values(socialPollingStatus).some(v => v);
        if (!stillPending) { stopSocialPolling(); return; }
        Object.entries(socialPollingStatus).forEach(([id, active]) => {
            if (active) pollOneSocialBoost(parseInt(id));
        });
    }, 6000);
}

function stopSocialPolling() {
    if (socialPollingInterval) { clearInterval(socialPollingInterval); socialPollingInterval = null; }
    document.getElementById('socialPollingIndicator')?.classList.add('hidden');
}

function pollOneSocialBoost(boostId) {
    fetch('/app/history/get-social-status', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ transaction_id: boostId }),
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success || !data.data) return;
        const d           = data.data;
        const localStatus = d.local_status;

        socialLiveData[boostId] = d;

        if (['success', 'completed', 'failed', 'cancelled', 'refunded', 'partial'].includes(localStatus)) {
            socialPollingStatus[boostId] = false;
        }

        updateSocialCard(boostId, localStatus, d);

        if (currentSocialBoostId === boostId) updateModalStatus(d);
    })
    .catch(() => {});
}

function updateSocialCard(boostId, localStatus, data) {
    const badge   = document.getElementById(`social-badge-${boostId}`);
    const spinner = document.getElementById(`social-spinner-${boostId}`);

    if (badge) {
        badge.textContent = statusLabel(localStatus);
        badge.className   = `inline-block px-2 py-1 text-xs font-semibold rounded-full mt-1 ${badgeClass(localStatus)}`;
    }

    if (spinner && ['success', 'completed', 'failed', 'cancelled', 'refunded'].includes(localStatus)) {
        spinner.classList.add('hidden');
    }

    const qty = ALL_SOCIAL_BOOSTS.find(b => b.id === boostId)?.quantity || 0;
    if (qty > 0 && data.remains !== null && data.remains !== undefined) {
        const remains = parseInt(data.remains);
        const pct     = Math.max(0, Math.min(100, Math.round((qty - remains) / qty * 100)));

        const fill  = document.getElementById(`social-progress-fill-${boostId}`);
        const pctEl = document.getElementById(`social-progress-pct-${boostId}`);
        const bar   = document.getElementById(`social-progress-bar-${boostId}`);

        if (fill)  fill.style.width  = pct + '%';
        if (pctEl) pctEl.textContent = pct + '%';
        if (bar)   bar.classList.remove('hidden');
    }
}

// ═════════════════════════════════════════════════════════════════════════════
// SOCIAL BOOST MODAL
// ═════════════════════════════════════════════════════════════════════════════
function openSocialModal(boostId) {
    currentSocialBoostId = boostId;
    const modal = document.getElementById('socialModal');
    const boost = ALL_SOCIAL_BOOSTS.find(b => b.id === boostId);
    if (!boost) return;

    const live       = socialLiveData[boostId] || {};
    const remains    = live.remains      ?? boost.remains;
    const startCount = live.start_count  ?? boost.start_count;
    const rawStatus  = live.local_status ?? boost.raw_status;
    const label      = statusLabel(rawStatus);
    const qty        = boost.quantity || 0;

    const pct = (qty > 0 && remains !== null && remains !== undefined)
        ? Math.max(0, Math.min(100, Math.round((qty - parseInt(remains)) / qty * 100)))
        : 0;

    const isActive = rawStatus === 'pending' || rawStatus === 'processing';
    const deliveredCount = (qty > 0 && remains !== null && remains !== undefined)
        ? Math.max(0, qty - parseInt(remains))
        : 0;
    const partialCancelledNote = (rawStatus === 'cancelled' || rawStatus === 'refunded')
        && qty > 0 && remains !== null && remains !== undefined && deliveredCount > 0
        ? `<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900"><span class="font-semibold">Cancelled after partial delivery:</span> ${deliveredCount.toLocaleString()} of ${qty.toLocaleString()} delivered.</div>`
        : '';

    // Prefer DB transaction id for admin search; fall back to provider request_id
    const adminTxId = boost.id || boost.request_id || '';

    modal.querySelector('.bg-white').innerHTML = `
        <div class="p-6">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-900">Order Details</h2>
                <button onclick="closeSocialModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="bg-gradient-to-br from-purple-50 to-purple-100 rounded-xl p-4 mb-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-3">
                        <div class="w-12 h-12 bg-white rounded-lg flex items-center justify-center text-2xl shadow-sm">
                            ${boost.service_logo}
                        </div>
                        <div>
                            <p class="font-semibold text-gray-800">${boost.service_name}</p>
                            <p class="text-xs text-gray-500">${boost.category} · via ${boost.provider_label || 'MoreThanPanel'}</p>
                        </div>
                    </div>
                    <span id="modal-status-badge" class="px-2 py-1 text-xs font-semibold rounded-full ${badgeClass(rawStatus)}">
                        ${label}
                    </span>
                </div>
            </div>

            ${boost.link ? `
            <div class="bg-gray-50 rounded-xl p-4 mb-4">
                <p class="text-xs text-gray-500 font-medium uppercase mb-1">Target Link</p>
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-gray-900 truncate">${boost.link}</p>
                    <button onclick="copyToClipboard('${boost.link.replace(/'/g,"\\'")}', this)" class="text-purple-600 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                    </button>
                </div>
            </div>` : ''}

            ${partialCancelledNote}

            <div class="bg-white border-2 border-gray-200 rounded-xl p-4 mb-4">
                <div class="flex items-center justify-between mb-3">
                    <p class="text-xs text-gray-500 font-medium uppercase">Order Progress</p>
                    ${isActive ? `
                    <button onclick="checkSocialStatus(${boost.id})" id="refresh-status-btn"
                            class="text-xs text-purple-600 hover:text-purple-700 font-medium flex items-center gap-1">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        Refresh
                    </button>` : ''}
                </div>

                <div class="grid grid-cols-2 gap-3 text-sm mb-3">
                    <div>
                        <p class="text-gray-500">Quantity</p>
                        <p class="font-semibold text-gray-900">${qty.toLocaleString()}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Start Count</p>
                        <p class="font-semibold text-gray-900" id="modal-start-count">
                            ${startCount !== null && startCount !== undefined ? parseInt(startCount).toLocaleString() : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-gray-500">Remaining</p>
                        <p class="font-semibold text-gray-900" id="modal-remains">
                            ${remains !== null && remains !== undefined ? parseInt(remains).toLocaleString() : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-gray-500">Delivered</p>
                        <p class="font-semibold text-purple-700" id="modal-delivered">
                            ${(remains !== null && remains !== undefined) ? (qty - parseInt(remains)).toLocaleString() : '—'}
                        </p>
                    </div>
                </div>

                <div id="modal-progress-bar">
                    <div class="w-full bg-gray-200 rounded-full h-2.5">
                        <div id="modal-progress-fill"
                             class="h-2.5 rounded-full transition-all duration-500 ${rawStatus === 'success' || rawStatus === 'completed' ? 'bg-green-500' : 'bg-purple-600'}"
                             style="width:${pct}%"></div>
                    </div>
                    <div class="flex justify-between mt-1">
                        <p class="text-xs text-gray-400">${isActive ? 'In progress...' : label}</p>
                        <p class="text-xs text-gray-500 font-medium" id="modal-progress-text">${pct}% complete</p>
                    </div>
                </div>
            </div>

            <div class="bg-gray-50 rounded-xl p-4 mb-4">
                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="text-gray-500">Amount</p>
                        <p class="font-semibold text-gray-900">${boost.amount}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Service Type</p>
                        <p class="font-semibold text-gray-900">${boost.service_type}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Date</p>
                        <p class="font-semibold text-gray-900 text-xs">${boost.date}</p>
                    </div>
                    <div>
                        <p class="text-gray-500">Order ID</p>
                        <p class="font-semibold text-gray-900 text-xs">${boost.request_id}</p>
                    </div>
                </div>
            </div>

            ${(rawStatus === 'pending' || rawStatus === 'processing') ? `
            <div class="border-t border-gray-200 pt-4 mt-4">
                     <a href="https://wa.me/2348022746033?text=${encodeURIComponent('Hey easygets admin, I\'m having issue with the socials that I bought. Here is the transaction id: ' + (adminTxId ? ('#' + adminTxId) : 'N/A'))}" target="_blank" rel="noopener noreferrer"
                         class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#25D366] text-white font-semibold py-3 px-4 hover:bg-[#1ebe57] transition-colors">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M20.52 3.48A11.87 11.87 0 0 0 12.08 0C5.49 0 .07 5.4.06 12.02c0 2.12.55 4.18 1.6 6L.03 24l6.12-1.6a11.98 11.98 0 0 0 5.93 1.8h.01c6.59 0 12.01-5.4 12.02-12.02.01-3.2-1.24-6.2-3.49-8.7ZM12.08 21.9h-.01c-1.9 0-3.77-.51-5.4-1.47l-.39-.23-3.63.95 1-3.53-.25-.37A9.9 9.9 0 0 1 2.2 12c0-5.47 4.46-9.93 9.96-9.93 2.66 0 5.16 1.04 7.03 2.92a9.82 9.82 0 0 1 2.93 7.01c-.01 5.47-4.47 9.93-9.95 9.93Zm5.44-7.44c-.3-.15-1.77-.87-2.05-.97-.28-.1-.48-.15-.68.15-.2.3-.78.97-.96 1.17-.18.2-.35.22-.65.07-.3-.15-1.26-.47-2.4-1.49-.89-.8-1.49-1.8-1.67-2.1-.17-.3-.02-.46.13-.6.14-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.38-.03-.53-.08-.15-.68-1.64-.93-2.24-.24-.57-.49-.5-.68-.51l-.58-.01c-.2 0-.53.08-.8.38-.27.3-1.03 1.01-1.03 2.46 0 1.45 1.06 2.86 1.2 3.06.15.2 2.08 3.18 5.04 4.46.7.3 1.25.48 1.68.62.71.22 1.35.19 1.86.12.57-.08 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.42-.08-.12-.28-.2-.58-.35Z"/>
                    </svg>
                    Report an issue to admin
                </a>
            </div>` : ''}
        </div>`;

    modal.classList.remove('hidden');
    modal.classList.add('flex');

    if (activation.raw_status === 'pending') {
        setTimeout(() => updateCountdown(activation.expires_at), 10);
        startPolling(activationId, activation.expires_at);
    }
}

function closeActivationModal() {
    document.getElementById('activationModal').classList.add('hidden');
    document.getElementById('activationModal').classList.remove('flex');
    stopPolling();
    currentActivationId = null;
}

function startPolling(activationId, expiresAt) {
    stopPolling();
    updateCountdown(expiresAt);
    window.countdownInterval = setInterval(() => updateCountdown(expiresAt), 1000);
    pollingInterval          = setInterval(() => checkForSms(activationId), 5000);
}

function stopPolling() {
    if (pollingInterval)          { clearInterval(pollingInterval); pollingInterval = null; }
    if (window.countdownInterval) { clearInterval(window.countdownInterval); window.countdownInterval = null; }
}

function updateCountdown(expiresAt) {
    const timer = document.getElementById('countdownTimer');
    if (!timer) return;
    const remaining = new Date(expiresAt).getTime() - Date.now();
    if (remaining <= 0) { timer.textContent = 'This activation has expired'; stopPolling(); return; }
    const h = Math.floor(remaining / 3600000);
    const m = Math.floor((remaining % 3600000) / 60000);
    const s = Math.floor((remaining % 60000) / 1000);
    timer.textContent = `Expires in ${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
}

function checkForSms(activationId) {
    fetch('/app/history/get-sms', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ activation_id: activationId }),
    })
    .then(r => r.json())
    .then(data => {
        if (data.success && data.sms_code) {
            stopPolling();
            const smsSection = document.getElementById('smsCodeSection');
            if (smsSection) {
                smsSection.innerHTML = `
                    <div class="bg-green-50 border-2 border-green-200 rounded-lg p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-3xl font-bold text-green-700 tracking-wider">${data.sms_code}</p>
                            <button onclick="copyToClipboard('${data.sms_code}', this)" class="text-green-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                </svg>
                            </button>
                        </div>
                    </div>`;
                const badge = document.getElementById('statusBadge');
                if (badge) {
                    badge.textContent = 'Completed';
                    badge.className   = 'px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-700';
                }
            }
            updateActivationCardFrontend(activationId, data.sms_code, 'completed');
            showToast('SMS received', 'success');
        } else if (data.status === 'expired') {
            stopPolling();
            const smsSection = document.getElementById('smsCodeSection');
            if (smsSection) smsSection.innerHTML = `
                <div class="text-center py-4">
                    <p class="text-red-600 font-medium">No SMS received</p>
                    <p class="text-sm text-gray-500 mt-1">This activation has expired</p>
                </div>`;
            const badge = document.getElementById('statusBadge');
            if (badge) {
                badge.textContent = 'Expired';
                badge.className   = 'px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-700';
            }
            updateActivationCardFrontend(activationId, null, 'expired');
        }
    })
    .catch(() => {});
}

function cancelActivation(activationId, btnEl) {
    if (!confirm('Cancel this activation? Your balance will be refunded.')) return;
    if (btnEl) { btnEl.disabled = true; btnEl.textContent = 'Cancelling...'; }

    fetch('/app/history/cancel-activation', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ activation_id: activationId }),
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message || 'Cancelled and refunded', 'success');
            closeActivationModal();
            updateActivationCardFrontend(activationId, null, 'cancelled');
        } else {
            alert(data.message || 'Failed to cancel');
            if (btnEl) { btnEl.disabled = false; btnEl.textContent = 'Cancel & Refund'; }
        }
    })
    .catch(() => {
        alert('An error occurred');
        if (btnEl) { btnEl.disabled = false; btnEl.textContent = 'Cancel & Refund'; }
    });
}

function rentalEscape(value) {
    return String(value ?? '').replace(/[
    navigator.clipboard.writeText(text).then(() => {
        showToast('Copied!', 'success');
        if (btnEl) {
            const orig = btnEl.innerHTML;
            btnEl.innerHTML = '✓';
            setTimeout(() => btnEl.innerHTML = orig, 1500);
        }
    }).catch(() => showToast('Failed to copy', 'error'));
}

function closeGiftcardModal() {
    const modal = document.getElementById('giftcardModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function openGiftcardModal(id) {
    const modal = document.getElementById('
function openGiftcardModal(id) {
    const modal = document.getElementById('giftcardModal');
    const giftcard = giftcardsData[id];
    if (!modal || !giftcard) return;

    const rawStatus = String(giftcard.raw_status || '').toLowerCase();
    const badgeClass = {
        success: 'bg-green-100 text-green-700',
        completed: 'bg-green-100 text-green-700',
        pending: 'bg-yellow-100 text-yellow-700',
        processing: 'bg-blue-100 text-blue-700',
        failed: 'bg-red-100 text-red-700',
        cancelled: 'bg-gray-100 text-gray-700',
        refunded: 'bg-purple-100 text-purple-700',
    }[rawStatus] || 'bg-gray-100 text-gray-700';
    const failureReason = String(giftcard.failure_reason || '').trim();
    const isFailure = ['failed', 'rejected', 'refunded'].includes(rawStatus);

    modal.querySelector('.bg-white').innerHTML = `
        <div class="p-6">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-900">Giftcard Details</h2>
                <button onclick="closeGiftcardModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="bg-gradient-to-br from-amber-50 to-orange-100 rounded-xl p-4 mb-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-3">
                        ${giftcard.image ? `<img src="${escapeHtml(String(giftcard.image))}" alt="giftcard" class="w-12 h-12 rounded-lg object-cover" onerror="this.outerHTML='<div class=&quot;w-12 h-12 bg-amber-100 rounded-lg flex items-center justify-center text-xl&quot;>🎁</div>'">` : `<div class="w-12 h-12 bg-amber-100 rounded-lg flex items-center justify-center text-xl">🎁</div>`}
                        <div>
                            <p class="font-semibold text-gray-800">${escapeHtml(String(giftcard.title || 'Giftcard'))}</p>
                            <p class="text-xs text-gray-600">${escapeHtml((giftcard.type || 'purchase').charAt(0).toUpperCase() + (giftcard.type || 'purchase').slice(1))}</p>
                        </div>
                    </div>
                    <span class="px-2 py-1 text-xs font-semibold rounded-full ${badgeClass}">${escapeHtml(String(giftcard.status || 'Unknown'))}</span>
                </div>
            </div>

            ${isFailure ? `
            <section class="${rawStatus === 'refunded' ? 'bg-emerald-50 border-emerald-200' : 'bg-red-50 border-red-200'} border rounded-xl p-4 mb-4" aria-live="polite">
                <div class="flex items-start gap-3">
                    <span class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full ${rawStatus === 'refunded' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'}">
                        ${rawStatus === 'refunded' ? '✓' : '!'}
                    </span>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold ${rawStatus === 'refunded' ? 'text-emerald-900' : 'text-red-900'}">${rawStatus === 'refunded' ? 'Purchase refunded' : (rawStatus === 'rejected' ? 'Card submission rejected' : 'Order not completed')}</h3>
                        <p class="mt-1 text-sm leading-5 ${rawStatus === 'refunded' ? 'text-emerald-800' : 'text-red-800'}">${escapeHtml(failureReason || (rawStatus === 'refunded' ? 'The purchase could not be completed and the amount was returned to your wallet.' : 'We could not complete this order. Please contact support if you need help.'))}</p>
                        ${rawStatus === 'refunded' ? '<p class="mt-2 text-xs font-semibold text-emerald-800">The refunded amount is back in your wallet.</p>' : ''}
                    </div>
                </div>
            </section>` : ''}

            <div class="bg-gray-50 rounded-xl p-4 mb-4">
                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div><p class="text-gray-500">Amount</p><p class="font-semibold text-gray-900">${escapeHtml(String(giftcard.amount || '₦0.00'))}</p></div>
                    <div><p class="text-gray-500">Date</p><p class="font-semibold text-gray-900 text-xs">${escapeHtml(String(giftcard.date || 'N/A'))}</p></div>
                    <div class="col-span-2"><p class="text-gray-500">Reference</p><p class="font-semibold text-gray-900 text-xs break-all">${escapeHtml(String(giftcard.reference || '—'))}</p></div>
                </div>
            </div>

            ${giftcard.reference ? `
            <div class="bg-white border-2 border-gray-200 rounded-xl p-4">
                <div class="flex items-center justify-between">
                    <p class="text-xs text-gray-500 font-medium uppercase">Reference</p>
                    <button data-reference="${escapeHtml(String(giftcard.reference))}" onclick="gcCopy(this.dataset.reference, this)" class="text-amber-600 flex-shrink-0" aria-label="Copy reference">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                    </button>
                </div>
                <p class="mt-2 text-sm font-mono text-gray-900 break-all">${escapeHtml(String(giftcard.reference))}</p>
            </div>` : ''}
        </div>`;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function gcCopy(value, btnEl) {
    navigator.clipboard.writeText(value).then(() => {
        showToast('Reference copied!', 'success');
        if (btnEl) {
            const orig = btnEl.innerHTML;
            btnEl.innerHTML = '✓';
            setTimeout(() => btnEl.innerHTML = orig, 1500);
        }
    }).catch(() => showToast('Failed to copy', 'error'));
}

function gcRefresh(id) {
    const giftcard = giftcardsData[id];
    if (!giftcard) return;
    showToast('Giftcard status is up to date.', 'success');
    openGiftcardModal(id);
}

let rentalCancelInterval = null;

function closeRentalModal() {
    const modal = document.getElementById('rentalModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    if (rentalCancelInterval) clearInterval(rentalCancelInterval);
    rentalCancelInterval = null;
}

function openRentalModal(id) {
    const rental = ALL_RENTALS.find(item => Number(item.id) === Number(id));
    if (!rental) return;

    const modal = document.getElementById('rentalModal');
    const body = document.getElementById('rentalModalBody');
    const expiry = rental.expires_at ? new Date(rental.expires_at).toLocaleString() : 'Not available';
    const keepAtDate = rental.keep_at ? new Date(rental.keep_at) : null;
    const cancelDeadline = rental.cancel_deadline ? new Date(rental.cancel_deadline) : null;
    const canCancel = Boolean(rental.can_cancel && cancelDeadline && cancelDeadline > new Date() && rental.status === 'active');
    const canRenew = rental.status === 'active' && keepAtDate && keepAtDate > new Date();
    const number = `${rental.dialing_code ? '+' + rental.dialing_code + ' ' : ''}${rental.mobile_number || ''}`;

    body.innerHTML = `
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700">${rentalEscape(rental.area_name)} · ${rentalEscape(rental.area_code)}</p>
                    <h2 id="rentalModalTitle" class="mt-1 truncate text-xl font-bold text-slate-950">${rentalEscape(number || 'Rental pending')}</h2>
                    <p class="mt-1 text-sm text-slate-500">General use · ${rentalEscape(rental.months)} month rental</p>
                </div>
                <button type="button" onclick="closeRentalModal()" class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200" aria-label="Close rental details">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m6 6 12 12M18 6 6 18" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            </div>
        </div>

        <div class="px-5 py-5 sm:px-6">
            <div class="rounded-2xl bg-slate-950 p-4 text-white">
                <div class="flex items-start justify-between gap-4">
                    <div><p class="text-xs text-slate-400">Number status</p><p class="mt-1 text-base font-bold ${rental.status === 'cancelled' ? 'text-slate-300' : 'text-emerald-300'}">${rental.status === 'cancelled' ? 'Cancelled & refunded' : rental.status === 'active_received' ? 'Messages received' : rental.status === 'needs_attention' ? 'Needs review' : rental.status.charAt(0).toUpperCase() + rental.status.slice(1)}</p></div>
                    <span class="rounded-full ${canCancel ? 'bg-amber-400/15 text-amber-200' : 'bg-white/10 text-slate-300'} px-3 py-1 text-xs font-semibold">${canCancel ? 'Free cancellation available' : 'Cancellation unavailable'}</span>
                </div>
                ${canCancel ? `<div id="rentalCancelCountdown" class="mt-3 border-t border-white/10 pt-3 text-sm text-slate-300">Cancellation window closes <strong class="text-white">soon</strong></div>` : ''}
            </div>

            <div class="mt-4 grid grid-cols-2 gap-3">
                <div class="rounded-2xl border border-slate-200 p-3"><p class="text-xs text-slate-500">Expires</p><p class="mt-1 text-sm font-bold text-slate-900">${rentalEscape(expiry)}</p></div>
                <div class="rounded-2xl border border-slate-200 p-3"><p class="text-xs text-slate-500">Renewal deadline</p><p class="mt-1 text-sm font-bold text-slate-900">${rental.keep_at ? rentalEscape(keepAtDate.toLocaleString()) : 'Unavailable'}</p></div>
            </div>

            ${canCancel ? `
            <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                <div class="flex items-start gap-3">
                    <div class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-amber-100 text-amber-800">↩</div>
                    <div class="min-w-0 flex-1"><h3 class="text-sm font-bold text-amber-950">Cancel this rental</h3><p class="mt-1 text-xs leading-5 text-amber-800">Available only within 20 minutes and only before this number receives an SMS.</p></div>
                </div>
                <button type="button" id="openRentalCancelButton" class="mt-4 w-full rounded-xl border border-red-200 bg-white px-4 py-3 text-sm font-bold text-red-700 hover:bg-red-50">Cancel & refund rental</button>
                <div id="rentalCancelConfirmPanel" class="mt-3 hidden rounded-xl border border-red-100 bg-white p-3">
                    <p class="text-sm font-bold text-slate-900">Confirm cancellation</p>
                    <p class="mt-1 text-xs leading-5 text-slate-500">The full paid rental amount will be returned to your wallet only after SMS-Bus confirms cancellation.</p>
                    <label for="rentalCancelPin" class="mt-3 block text-xs font-bold text-slate-700">Transaction PIN</label>
                    <input id="rentalCancelPin" type="password" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="••••" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-center text-lg tracking-[0.7em] outline-none focus:border-red-400 focus:ring-4 focus:ring-red-100">
                    <div class="mt-3 grid grid-cols-2 gap-2"><button type="button" id="keepRentalButton" class="rounded-xl border border-slate-200 px-3 py-2.5 text-sm font-bold text-slate-700">Keep rental</button><button type="button" id="confirmRentalCancelButton" class="rounded-xl bg-red-700 px-3 py-2.5 text-sm font-bold text-white disabled:opacity-40" disabled>Confirm cancel</button></div>
                </div>
            </div>` : ''}

            ${rental.status === 'active_received' ? `<div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-5 text-slate-600">This number has received SMS and is no longer eligible for cancellation.</div>` : ''}

            <section class="mt-5">
                <div class="mb-3 flex items-end justify-between gap-3"><div><h3 class="text-base font-bold text-slate-900">Incoming messages</h3><p class="mt-1 text-xs text-slate-500">Latest SMS received on this number</p></div><button id="rentalRefreshMessages" type="button" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">Refresh</button></div>
                <div id="rentalMessages" class="min-h-24 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3"><p class="py-5 text-center text-sm text-slate-500">Loading messages…</p></div>
                <div class="mt-3 flex items-center justify-between"><button id="rentalPrevPage" type="button" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 disabled:opacity-40">Previous</button><span id="rentalPageLabel" class="text-xs text-slate-500"></span><button id="rentalNextPage" type="button" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 disabled:opacity-40">Next</button></div>
            </section>

            <form id="rentalRemarkForm" class="mt-5 border-t border-slate-100 pt-4">
                <label for="rentalRemark" class="block text-sm font-bold text-slate-800">Private note</label>
                <div class="mt-2 flex gap-2"><input id="rentalRemark" maxlength="200" value="${rentalEscape(rental.remark || '')}" placeholder="For example, WhatsApp account" class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-emerald-600 focus:outline-none focus:ring-4 focus:ring-emerald-100"><button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Save</button></div>
                <p id="rentalRemarkStatus" class="mt-2 hidden text-xs"></p>
            </form>

            ${canRenew ? `<form id="rentalRenewForm" class="mt-5 border-t border-slate-100 pt-4"><h3 class="font-bold text-slate-900">Renew this number</h3><p class="mt-1 text-xs leading-5 text-slate-500">Renewal must complete before the reservation deadline.</p><div class="mt-3 grid grid-cols-2 gap-2"><input id="rentalRenewMonths" type="number" inputmode="numeric" min="1" max="120" value="1" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"><input id="rentalRenewPin" type="password" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="Transaction PIN" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm"></div><p class="mt-3 text-sm font-bold text-slate-900">Estimated total: <span id="rentalRenewTotal">₦${Number(rental.monthly_price || 0).toLocaleString('en-NG',{minimumFractionDigits:2,maximumFractionDigits:2})}</span></p><button id="rentalRenewButton" class="mt-3 w-full rounded-xl bg-emerald-800 px-4 py-3 text-sm font-bold text-white">Renew number</button><p id="rentalRenewStatus" class="mt-2 hidden text-sm" role="status"></p></form>` : ''}
        </div>`;

    rentalMessagePage = 1;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    loadRentalMessages(rental, 1);

    document.getElementById('rentalRefreshMessages').addEventListener('click', () => loadRentalMessages(rental, rentalMessagePage));
    document.getElementById('rentalPrevPage').addEventListener('click', () => loadRentalMessages(rental, Math.max(1, rentalMessagePage - 1)));
    document.getElementById('rentalNextPage').addEventListener('click', () => loadRentalMessages(rental, rentalMessagePage + 1));
    document.getElementById('rentalRemarkForm').addEventListener('submit', event => saveRentalRemark(event, rental));
    document.getElementById('rentalRenewForm')?.addEventListener('submit', event => renewRental(event, rental));

    if (canCancel) {
        startRentalCancelCountdown(cancelDeadline);
        document.getElementById('openRentalCancelButton').addEventListener('click', () => openRentalCancelConfirm(rental));
    }
}

let rentalCancelInterval = null;

function startRentalCancelCountdown(deadline) {
    if (rentalCancelInterval) clearInterval(rentalCancelInterval);
    const render = () => {
        const element = document.getElementById('rentalCancelCountdown');
        if (!element) return;
        const remaining = deadline.getTime() - Date.now();
        if (remaining <= 0) {
            clearInterval(rentalCancelInterval);
            element.innerHTML = 'The 20-minute cancellation window has <strong class="text-white">ended</strong>';
            const button = document.getElementById('openRentalCancelButton');
            if (button) button.closest('.rounded-2xl')?.remove();
            return;
        }
        const minutes = Math.floor(remaining / 60000);
        const seconds = Math.floor((remaining % 60000) / 1000);
        element.innerHTML = `Cancellation window closes in <strong class="text-white">${minutes}:${String(seconds).padStart(2, '0')}</strong>`;
    };
    render();
    rentalCancelInterval = setInterval(render, 1000);
}

function openRentalCancelConfirm(rental) {
    const button = document.getElementById('openRentalCancelButton');
    const panel = document.getElementById('rentalCancelConfirmPanel');
    if (!panel) return;
    button?.classList.add('hidden');
    panel.classList.remove('hidden');

    const pin = document.getElementById('rentalCancelPin');
    const confirmButton = document.getElementById('confirmRentalCancelButton');
    pin.focus();
    pin.addEventListener('input', () => {
        pin.value = pin.value.replace(/[^0-9]/g, '').slice(0, 4);
        confirmButton.disabled = pin.value.length !== 4;
    });
    document.getElementById('keepRentalButton').addEventListener('click', () => {
        panel.classList.add('hidden');
        button?.classList.remove('hidden');
        pin.value = '';
        confirmButton.disabled = true;
    });
    confirmButton.addEventListener('click', () => cancelRental(rental, pin.value));
}

async function cancelRental(rental, pin) {
    const button = document.getElementById('confirmRentalCancelButton');
    const status = document.getElementById('rentalCancelStatus');
    if (button) { button.disabled = true; button.textContent = 'Cancelling…'; }

    try {
        const response = await fetch(rental.cancel_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ pin })
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Cancellation failed. No refund was made.');
        if (status) {
            status.classList.remove('hidden');
            status.className = 'mt-3 rounded-xl bg-emerald-100 px-3 py-2 text-sm text-emerald-800';
            status.textContent = result.message || 'Rental cancelled and refunded.';
        }
        showToast(result.message || 'Rental cancelled and refunded.', 'success');
        setTimeout(() => window.location.reload(), 900);
    } catch (error) {
        if (status) {
            status.classList.remove('hidden');
            status.className = 'mt-3 rounded-xl bg-red-100 px-3 py-2 text-sm text-red-800';
            status.textContent = error.message || 'Cancellation failed. No refund was made.';
        }
        if (button) { button.disabled = false; button.textContent = 'Confirm cancel'; }
    }
}

/* ─── Rental messages ──────────────────────────────────────────────────────── */
function loadRentalMessages(rental, page = 1) {
    const messagesEl = document.getElementById('rentalMessages');
    if (!messagesEl) return;
    messagesEl.innerHTML = '<p class="py-5 text-center text-sm text-slate-500">Loading messages…</p>';

    const separator = rental.messages_url.includes('?') ? '&' : '?';
    fetch(`${rental.messages_url}${separator}page=${encodeURIComponent(page)}`, {
        method: 'GET',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
    })
    .then(response => response.json())
    .then(payload => {
        if (!payload.success) throw new Error(payload.message || 'Failed to load messages');
        const data = payload.data || {};
        const messages = Array.isArray(data.list) ? data.list : [];
        rentalMessagePage = Number(data.page_num || page);
        const totalPages = Math.max(1, Number(data.total_page || 1));

        if (messages.length) {
            rental.status = 'active_received';
            const cancelArea = document.querySelector('#rentalCancelStatus')?.closest('.rounded-2xl');
            cancelArea?.remove();
        }

        messagesEl.innerHTML = messages.length === 0
            ? '<p class="py-5 text-center text-sm text-slate-500">No messages yet</p>'
            : messages.map(message => `
                <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="whitespace-pre-wrap break-words text-sm leading-6 text-slate-800">${rentalEscape(message.content)}</p>
                    <p class="mt-2 text-xs text-slate-500">${rentalEscape(message.receive_at ? new Date(message.receive_at).toLocaleString() : 'Received time unavailable')}</p>
                </article>
            `).join('');

        document.getElementById('rentalPageLabel').textContent = `Page ${rentalMessagePage} of ${totalPages}`;
        document.getElementById('rentalPrevPage').disabled = rentalMessagePage <= 1;
        document.getElementById('rentalNextPage').disabled = rentalMessagePage >= totalPages;
    })
    .catch(error => {
        messagesEl.innerHTML = `<p class="py-5 text-center text-sm text-red-600">${rentalEscape(error.message || 'Failed to load messages')}</p>`;
    });
}

function saveRentalRemark(event, rental) {
    event.preventDefault();
    const remark = (document.getElementById('rentalRemark')?.value || '').trim();
    const statusEl = document.getElementById('rentalRemarkStatus');
    if (statusEl) {
        statusEl.classList.add('hidden');
        statusEl.textContent = '';
    }

    if (remark.length === 0) {
        showToast('Remark cannot be empty', 'error');
        return;
    }

    fetch(rental.remark_url, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ remark }),
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            rental.remark = remark;
            showToast('Remark saved', 'success');
            if (statusEl) {
                statusEl.classList.remove('hidden');
                statusEl.textContent = 'Remark saved';
                setTimeout(() => { statusEl.classList.add('hidden'); statusEl.textContent = ''; }, 3000);
            }
        } else {
            throw new Error(data.message || 'Failed to save remark');
        }
    })
    .catch(error => {
        console.error(error);
        if (statusEl) {
            statusEl.classList.remove('hidden');
            statusEl.textContent = error.message;
        }
    });
}

function renewRental(event, rental) {
    event.preventDefault();
    const months = Number(document.getElementById('rentalRenewMonths')?.value || 0);
    const pin = document.getElementById('rentalRenewPin')?.value || '';
    const statusEl = document.getElementById('rentalRenewStatus');
    if (statusEl) {
        statusEl.classList.add('hidden');
        statusEl.textContent = '';
    }

    if (!months || !pin) {
        showToast('Please fill in all fields', 'error');
        return;
    }

    if (!Number.isInteger(months) || months < 1 || months > 120 || !/^\d{4}$/.test(pin)) {
        showToast('Enter a valid period and 4-digit PIN', 'error');
        if (statusEl) {
            statusEl.classList.remove('hidden');
            statusEl.textContent = 'Enter a valid period and 4-digit PIN';
        }
        return;
    }

    fetch(rental.renew_url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ months, pin }),
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast('Renewal successful', 'success');
            setTimeout(() => window.location.reload(), 900);
        } else {
            throw new Error(data.message || 'Failed to renew rental');
        }
    })
    .catch(error => {
        console.error(error);
        if (statusEl) {
            statusEl.classList.remove('hidden');
            statusEl.textContent = error.message;
        }
    });
}
</script>

@endsection