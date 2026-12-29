<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

class LogAccountVault
{
    public static function seal(array $accounts): array
    {
        return array_map(
            fn (string $account) => Crypt::encryptString($account),
            $accounts
        );
    }

    public static function open(array $encryptedAccounts): array
    {
        return array_map(
            fn (string $account) => Crypt::decryptString($account),
            $encryptedAccounts
        );
    }
}
