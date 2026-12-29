<?php

namespace Tests\Unit;

use App\Support\LogAccountVault;
use Tests\TestCase;

class LogAccountVaultTest extends TestCase
{
    public function test_delivered_accounts_are_encrypted_at_rest_and_can_be_retrieved(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);

        $accounts = ['Username: customer@example.com' . "\n" . 'Password: private'];
        $encrypted = LogAccountVault::seal($accounts);

        $this->assertNotSame($accounts[0], $encrypted[0]);
        $this->assertSame($accounts, LogAccountVault::open($encrypted));
    }
}
