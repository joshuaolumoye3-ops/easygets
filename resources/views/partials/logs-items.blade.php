@forelse($products as $product)
@php
    $flagCode = preg_match('/^[A-Z]{2}$/', (string) ($product->country_code ?? ''))
        ? strtolower($product->country_code)
        : null;
@endphp
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden flex flex-col hover:shadow-md hover:border-gray-200 transition">
    <div class="p-3 flex items-center justify-between gap-2 border-b border-gray-50">
        <div class="flex min-w-0 items-center gap-2">
            <div class="w-11 h-11 shrink-0 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-center overflow-hidden">
                @if(!empty($product->service_logo_url))
                    <img
                        src="{{ $product->service_logo_url }}"
                        alt="{{ $product->service_name }} logo"
                        class="w-7 h-7 object-contain"
                        loading="lazy"
                        onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')"
                    >
                    <span class="hidden w-full h-full flex items-center justify-center bg-emerald-50 text-emerald-700 font-bold text-lg">
                        {{ $product->service_initial ?? 'S' }}
                    </span>
                @else
                    <span class="w-full h-full flex items-center justify-center bg-emerald-50 text-emerald-700 font-bold text-lg">
                        {{ $product->service_initial ?? 'S' }}
                    </span>
                @endif
            </div>
            <div class="min-w-0">
                <p class="text-[9px] uppercase tracking-wider text-gray-400 font-semibold">Service</p>
                <p class="text-xs font-bold text-gray-800 truncate">{{ $product->service_name ?? 'Digital service' }}</p>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-1.5 rounded-lg bg-blue-50 px-2 py-1.5">
            @if($flagCode)
                <img
                    src="https://flagcdn.com/w40/{{ $flagCode }}.png"
                    alt="{{ $product->country }} flag"
                    class="w-6 h-4 rounded-sm object-cover border border-black/5"
                    loading="lazy"
                    onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')"
                >
                <span class="hidden text-sm" aria-hidden="true">🌐</span>
            @else
                <span class="text-sm" aria-hidden="true">🌐</span>
            @endif
            <span class="text-[10px] font-semibold text-blue-800 max-w-[78px] truncate">{{ $product->country ?: 'Global / Mixed' }}</span>
        </div>
    </div>

    {{-- Product Info --}}
    <div class="p-3 flex flex-col flex-1">

        {{-- Name --}}
        <h2 class="font-semibold text-gray-900 text-xs leading-snug line-clamp-3 mb-1 min-h-[3rem]">
            {{ $product->name }}
        </h2>

        {{-- Description --}}
        @if(!empty($product->description))
            <p class="text-[11px] text-gray-400 line-clamp-1 mb-2">
                {{ Str::limit($product->description, 50) }}
            </p>
        @endif

        {{-- Badges --}}
        <div class="flex items-center gap-1 flex-wrap mb-3">
            @if(!empty($product->mode))
                <span class="text-[10px] text-indigo-700 bg-indigo-50 rounded-full px-2 py-0.5">
                    {{ ucfirst($product->mode) }}
                </span>
            @endif
        </div>

        {{-- Price + Buy --}}
        <div class="mt-auto">
            <span class="block font-bold text-brand-green text-sm mb-2">
                ₦{{ number_format($product->price, 2) }}
            </span>
            <a href="{{ route('logs.checkout', $product->id) }}"
               class="flex items-center justify-center w-full bg-brand-green hover:bg-green-700 text-white font-semibold py-2 rounded-xl text-xs transition-colors duration-200">
                Buy
            </a>
        </div>

    </div>
</div>
@empty
<div class="col-span-2 text-center py-16">
    <img src="/assets/empty.svg" class="mx-auto mb-4 w-20 h-20 opacity-50" alt="No marketplace products">
    <h3 class="text-base font-semibold text-gray-600 mb-1">No marketplace products found</h3>
    <p class="text-gray-400 text-sm">Try adjusting your search criteria.</p>
</div>
@endforelse