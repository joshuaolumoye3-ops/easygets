<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RejectDisposableEmailDomain implements ValidationRule
{
    private const BLOCKED_DOMAINS = [
        '10minutemail.com',
        'dispostable.com',
        'emailondeck.com',
        'euploading.com',
        'fakeinbox.com',
        'fakemail.net',
        'getnada.com',
        'grr.la',
        'guerrillamail.com',
        'inboxkitten.com',
        'mail.tm',
        'maildrop.cc',
        'mailinator.com',
        'moakt.com',
        'mytrashmail.com',
        'sharklasers.com',
        'spam4.me',
        'temp-email.mobi',
        'temp-mail.io',
        'temp-mail.org',
        'tempmail.com',
        'tempmail.net',
        'tempmail.org',
        'throwaway.email',
        'trashmail.com',
        'trashmail.net',
        'yopmail.com',
        'yopmail.fr',
        'example.com',
        'example.net',
        'example.org',
    ];

    private const RESERVED_SUFFIXES = ['.example', '.invalid', '.localhost', '.test'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_contains($value, '@')) {
            return;
        }

        $domain = strtolower(substr(strrchr($value, '@'), 1));

        foreach (self::BLOCKED_DOMAINS as $blockedDomain) {
            if ($domain === $blockedDomain || str_ends_with($domain, '.'.$blockedDomain)) {
                $fail('Please register with a permanent email address.');

                return;
            }
        }

        foreach (self::RESERVED_SUFFIXES as $suffix) {
            if ($domain === ltrim($suffix, '.') || str_ends_with($domain, $suffix)) {
                $fail('Please register with a permanent email address.');

                return;
            }
        }
    }
}
