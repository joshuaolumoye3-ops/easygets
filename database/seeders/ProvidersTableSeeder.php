<?php

namespace Database\Seeders;

use App\Models\Provider;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ProvidersTableSeeder extends Seeder
{
    public function run(): void
    {
        // Fetch services
        $dataService = Service::where('slug', 'data')->first();
        $electricityService = Service::where('slug', 'electricity')->first();
        $cableService = Service::where('slug', 'cable')->first();
        $esimService = Service::where('slug', 'esim')->first();
        $otpService = Service::where('slug', 'otp')->first();

        if ($dataService) {
            Provider::updateOrCreate(
                ['api_identifier' => 'demmyglobal'],
                [
                    'service_id' => $dataService->id,
                    'name' => 'Demmy Global',
                    'api_identifier' => 'demmyglobal',
                ]
            );

            Provider::updateOrCreate(
                ['api_identifier' => 'flutterwave-data'],
                [
                    'service_id' => $dataService->id,
                    'name' => 'Flutterwave Data',
                    'api_identifier' => 'flutterwave-data',
                ]
            );
        }

        if ($electricityService) {
            Provider::updateOrCreate(
                ['api_identifier' => 'clubkonnect-electricity'],
                [
                    'service_id' => $electricityService->id,
                    'name' => 'Clubkonnect Electricity',
                    'api_identifier' => 'clubkonnect-electricity',
                ]
            );
        }

        if ($cableService) {
            Provider::updateOrCreate(
                ['api_identifier' => 'clubkonnect-cable'],
                [
                    'service_id' => $cableService->id,
                    'name' => 'Clubkonnect Cable TV',
                    'api_identifier' => 'clubkonnect-cable',
                ]
            );

            Provider::updateOrCreate(
                ['api_identifier' => 'flutterwave-cable'],
                [
                    'service_id' => $cableService->id,
                    'name' => 'Flutterwave Cable TV',
                    'api_identifier' => 'flutterwave-cable',
                ]
            );
        }

        if ($esimService) {
            Provider::updateOrCreate(
                ['api_identifier' => 'admin-esim'],
                [
                    'service_id' => $esimService->id,
                    'name' => 'Admin eSIM',
                    'api_identifier' => 'Admin-esim',
                    'percentage' => 0,
                    'status' => 'active',
                ]
            );
        }

        if ($otpService) {
            Provider::updateOrCreate(
                ['api_identifier' => 'otp'],
                [
                    'service_id' => $otpService->id,
                    'name' => 'Admin otp',
                    'api_identifier' => 'Admin-otp',
                    'percentage' => 1,
                    'status' => 'active',
                ]
            );
        }
    }
}
