<?php

namespace App\Http\Controllers;

use App\Models\AdminTransaction;
use App\Services\Electricity\FlutterwaveElectricity;
use App\Services\Electricity\ElectricityPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminElectricityController extends Controller
{
    public function index(FlutterwaveElectricity $api, ElectricityPricing $pricing)
    {
        $pricing->provider();

        return view('admin.electricity-pricing', [
            'companies' => $api->catalog(),
            'rates'     => $pricing->rates(),
            'pricing'   => $pricing,
        ]);
    }

    public function save(Request $request, FlutterwaveElectricity $api, ElectricityPricing $pricing)
    {
        $data = $request->validate([
            'default_percent'  => 'required|numeric|min:0|max:100',
            'percent'          => 'sometimes|array',
            'percent.*'        => 'nullable|numeric|min:0|max:100',
            'apply_to_all'     => 'sometimes|boolean',
        ]);

        $provider = $pricing->provider();

        if (!$provider) {
            return back()->with('error', 'The electricity service has not been set up.');
        }

        $applyToAll = (bool) ($data['apply_to_all'] ?? false);

        DB::transaction(function () use ($data, $api, $pricing, $provider, $applyToAll) {
            $pricing->save($provider, ElectricityPricing::DEFAULT_CODE, (float) $data['default_percent'], 'Electricity default service charge %');

            foreach ($api->catalog() as $company) {
                foreach ($company['products'] as $product) {
                    $key = strtolower($company['code'] . '-' . $product['type']);
                    $value = $applyToAll ? null : ($data['percent'][$key] ?? null);

                    $pricing->save(
                        $provider,
                        $pricing->code($company['code'], $product['type']),
                        $value === null ? null : (float) $value,
                        "{$company['name']} {$product['type']} service charge %"
                    );
                }
            }

            AdminTransaction::create([
                'admin_id'    => Auth::guard('admins')->id(),
                'action'      => 'ELECTRICITY_PRICING',
                'amount'      => 0,
                'description' => Str::limit('Electricity service charge saved. Default ' . $data['default_percent'] . '%'
                    . ($applyToAll ? ' applied to all companies.' : '.'), 500),
                'reference'   => 'ELEC_PRICE_' . strtoupper(Str::random(10)),
            ]);
        });

        return redirect()->route('admin.electricity')->with('success', 'Electricity service charge saved.');
    }
}
