<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Provider;
use App\Models\Service;
use App\Services\GramlsocialApiException;
use App\Services\GramlsocialClient;
use App\Support\LogCatalogPresentation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdminGramlsocialController extends Controller
{
    public function sync(GramlsocialClient $client)
    {
        $provider = $this->logsProvider();
        $catalog = [];

        try {
            for ($page = 1; $page <= 100; $page++) {
                $response = $client->products($page, 1000);
                $data = $response['data'] ?? $response;
                $items = $data['products'] ?? $data['items'] ?? $data;
                if (!is_array($items)) {
                    throw new \RuntimeException('The product catalog response was invalid.');
                }

                foreach ($items as $item) {
                    if (is_array($item)) {
                        $catalog[] = $item;
                    }
                }

                if (count($items) < 1000) {
                    break;
                }
            }
        } catch (GramlsocialApiException $exception) {
            Log::warning('Unable to synchronize the logs catalog.', ['http_status' => $exception->httpStatus]);
            return back()->with('error', 'The marketplace catalog is unavailable. Check the API configuration and try again.');
        } catch (\RuntimeException $exception) {
            return back()->with('error', 'The marketplace catalog response was invalid. No products were changed.');
        }

        $normalized = [];
        foreach ($catalog as $item) {
            $id = $item['id'] ?? $item['product_id'] ?? $item['service'] ?? null;
            $name = $item['name'] ?? $item['title'] ?? null;
            $price = $item['price'] ?? $item['rate'] ?? $item['amount'] ?? null;
            if (!is_scalar($id) || (string) $id === '' || !is_string($name) || trim($name) === '' || !is_numeric($price) || (float) $price <= 0) {
                continue;
            }

            $rawCountry = $item['country'] ?? $item['country_name'] ?? $item['countryName'] ?? null;
            if (is_array($rawCountry)) {
                $rawCountryCode = $rawCountry['country_code'] ?? $rawCountry['code'] ?? $rawCountry['iso2'] ?? null;
                $rawCountry = $rawCountry['name'] ?? $rawCountry['title'] ?? null;
            } else {
                $rawCountryCode = null;
            }
            $rawCountryCode = $item['country_code'] ?? $item['countryCode'] ?? $item['iso2'] ?? $rawCountryCode;
            $rawCategory = $item['category'] ?? $item['platform'] ?? $item['service_name'] ?? null;
            if (is_array($rawCategory)) {
                $rawCategory = $rawCategory['name'] ?? $rawCategory['title'] ?? null;
            }
            $presentation = LogCatalogPresentation::presentation(
                $name,
                is_string($item['description'] ?? $item['desc'] ?? null) ? ($item['description'] ?? $item['desc']) : null,
                is_string($rawCountry) ? $rawCountry : null,
                is_string($rawCountryCode) ? $rawCountryCode : null,
                null,
                is_string($rawCategory) ? $rawCategory : null
            );

            $normalized[(string) $id] = [
                'id' => (string) $id,
                'name' => $presentation['name'],
                'price' => round((float) $price, 2),
                'description' => $presentation['description'],
                'category' => is_string($rawCategory) ? LogCatalogPresentation::cleanText($rawCategory) : null,
                'country' => $presentation['country'],
                'country_code' => $presentation['country_code'],
                'image_url' => $this->providerImage($item),
                'min_quantity' => min(1000000, max(1, (int) ($item['min_quantity'] ?? $item['min'] ?? 1))),
                'max_quantity' => min(1000000, max(1, (int) ($item['max_quantity'] ?? $item['max'] ?? 1))),
            ];
        }

        if ($normalized === []) {
            return back()->with('error', 'The catalog contained no valid products. No products were changed.');
        }

        $remoteIds = array_keys($normalized);
        DB::transaction(function () use ($provider, $normalized, $remoteIds) {
            foreach ($normalized as $item) {
                $product = Product::firstOrNew([
                    'provider_id' => $provider->id,
                    'product_code' => 'gramlsocial-' . $item['id'],
                ]);
                $product->fill([
                    'product_id' => $item['id'],
                    'name' => $item['name'],
                    'api_price' => $item['price'],
                    'client_price' => round(
                        $item['price'] * (1 + ((float) ($product->markup_percentage ?? $provider->markup_percentage) / 100)),
                        2
                    ),
                    'description' => $item['description'],
                    'category' => $item['category'],
                    'country' => $item['country'],
                    'country_code' => $item['country_code'] ?: null,
                    'image_url' => $item['image_url'],
                    'min_quantity' => $item['min_quantity'],
                    'max_quantity' => max($item['min_quantity'], $item['max_quantity']),
                    'mode' => 'automatic',
                ]);
                $product->save();
            }

            Product::where('provider_id', $provider->id)
                ->where('product_code', 'like', 'gramlsocial-%')
                ->whereNotIn('product_id', $remoteIds)
                ->update(['is_active' => false]);
        });

        return back()->with('success', count($normalized) . ' marketplace products synchronized.');
    }

    public function updateGlobalMarkup(Request $request)
    {
        $validated = $request->validate([
            'global_percentage' => 'required|numeric|min:0|max:1000',
        ]);

        $provider = $this->logsProvider();
        $provider->update(['markup_percentage' => $validated['global_percentage']]);
        $this->refreshCachedPrices($provider);

        return back()->with('success', 'Global marketplace markup updated.');
    }

    public function updateProductMarkup(Request $request, int $id)
    {
        $validated = $request->validate([
            'markup_percentage' => 'nullable|numeric|min:0|max:1000',
        ]);

        $product = Product::where('provider_id', $this->logsProvider()->id)
            ->where('product_code', 'like', 'gramlsocial-%')
            ->findOrFail($id);
        $provider = $this->logsProvider();
        $percentage = $validated['markup_percentage'] ?? $provider->markup_percentage;
        $product->update([
            'markup_percentage' => $validated['markup_percentage'],
            'client_price' => round((float) $product->api_price * (1 + ((float) $percentage / 100)), 2),
        ]);

        return back()->with('success', 'Product markup updated.');
    }

    private function refreshCachedPrices(Provider $provider): void
    {
        Product::where('provider_id', $provider->id)
            ->where('product_code', 'like', 'gramlsocial-%')
            ->get()
            ->each(function (Product $product) use ($provider) {
                $percentage = $product->markup_percentage ?? $provider->markup_percentage;
                $product->update([
                    'client_price' => round((float) $product->api_price * (1 + ((float) $percentage / 100)), 2),
                ]);
            });
    }

    private function logsProvider(): Provider
    {
        $service = Service::firstOrCreate(
            ['slug' => 'logs'],
            ['name' => 'Marketplace', 'is_active' => true]
        );

        return Provider::firstOrCreate(
            ['code' => 'logs'],
            ['name' => 'Marketplace', 'service_id' => $service->id, 'api_identifier' => 'gramlsocial']
        );
    }

    private function providerImage(array $item): ?string
    {
        foreach (['image_url', 'logo_url', 'icon_url', 'logo', 'image', 'icon'] as $key) {
            $value = $item[$key] ?? null;
            if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)
                && strtolower((string) parse_url($value, PHP_URL_SCHEME)) === 'https') {
                return $value;
            }
        }

        return null;
    }
}
