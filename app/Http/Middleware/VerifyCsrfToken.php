<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'app/webhook/flutterwave',
        'app/flutterwave/webhook',
        'flutterwave/webhook',
        'webhook/flutterwave',
        // Unsigned notice only; the order is re-checked with ClubKonnect.
        'app/clubkonnect/electricity/callback',
    ];
}