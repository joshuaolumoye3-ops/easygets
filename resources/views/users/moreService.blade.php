@extends('layouts.app')

@section('title', 'More Services')

@section('content')
@php
    $services = [
        ['name' => 'Data',        'about' => 'Mobile data bundles',      'icon' => 'assets/wifi.svg',        'action' => 'Buy data',  'url' => 'app/data'],
        ['name' => 'Airtime',     'about' => 'Top up any network',       'icon' => 'assets/phone.svg',       'action' => 'Recharge',  'url' => 'app/airtime'],
        ['name' => 'Electricity', 'about' => 'Prepaid and postpaid meters', 'icon' => 'assets/electricity.svg', 'action' => 'Pay bill',  'url' => 'app/electricity'],
        ['name' => 'TV / Cable',  'about' => 'Renew your TV subscription',  'icon' => 'assets/tv.svg',       'action' => 'Subscribe', 'url' => 'app/cabletv'],
        ['name' => 'eSIM',        'about' => 'Data plans for travel',    'icon' => 'assets/e-sim.svg',       'action' => 'Activate',  'url' => 'app/esim'],
    ];
@endphp

<div class="max-w-xl mx-auto px-5 pt-6 pb-24 font-[Inter]">
    <header class="flex items-center mb-5">
        <a href="{{ url('app/dashboard') }}" aria-label="Back to dashboard"
           class="w-9 h-9 -ml-2 flex items-center justify-center rounded-full text-green-800 hover:bg-green-50">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
        </a>
        <h1 class="flex-1 text-center text-lg font-semibold text-gray-900 pr-7">More Services</h1>
    </header>

    <label for="serviceSearch" class="sr-only">Search services</label>
    <div class="relative mb-6">
        <svg class="w-4 h-4 text-gray-400 absolute left-4 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/>
        </svg>
        <input type="search" id="serviceSearch" autocomplete="off" placeholder="Search for a service"
               class="w-full rounded-full border border-gray-200 bg-white py-2.5 pl-10 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-green-800">
    </div>

    <ul id="serviceList" class="bg-white rounded-2xl shadow-sm border border-gray-100 divide-y divide-gray-100">
        @foreach ($services as $service)
            <li data-search="{{ strtolower($service['name'] . ' ' . $service['about']) }}">
                <a href="{{ url($service['url']) }}" class="flex items-center gap-4 p-4 hover:bg-gray-50 transition-colors">
                    <span class="w-12 h-12 shrink-0 rounded-full bg-green-50 flex items-center justify-center">
                        <img src="{{ asset($service['icon']) }}" alt="" class="w-7 h-7 object-contain">
                    </span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-sm font-semibold text-gray-900">{{ $service['name'] }}</span>
                        <span class="block text-xs text-gray-500 truncate">{{ $service['about'] }}</span>
                    </span>
                    <span class="shrink-0 w-24 text-center rounded-full bg-green-800 py-2 text-xs font-medium text-white">{{ $service['action'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <p id="noServices" class="hidden py-10 text-center text-sm text-gray-500">No service matches your search.</p>
</div>

<script>
    document.getElementById('serviceSearch').addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        let shown = 0;

        document.querySelectorAll('#serviceList li').forEach(function (item) {
            const match = item.dataset.search.includes(term);
            item.classList.toggle('hidden', !match);
            shown += match ? 1 : 0;
        });

        document.getElementById('serviceList').classList.toggle('hidden', shown === 0);
        document.getElementById('noServices').classList.toggle('hidden', shown !== 0);
    });
</script>
@endsection
