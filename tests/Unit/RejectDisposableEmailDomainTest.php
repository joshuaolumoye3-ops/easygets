<?php

namespace Tests\Unit;

use App\Rules\RejectDisposableEmailDomain;
use PHPUnit\Framework\TestCase;

class RejectDisposableEmailDomainTest extends TestCase
{
    public function test_it_rejects_reported_disposable_domains(): void
    {
        $this->assertEmailRejected('easyglive1796312528@example.com');
        $this->assertEmailRejected('egsc9x5f42@euploading.com');
    }

    public function test_it_rejects_subdomains_of_blocked_domains(): void
    {
        $this->assertEmailRejected('user@mail.euploading.com');
    }

    public function test_it_rejects_reserved_example_domains(): void
    {
        $this->assertEmailRejected('easyglive1796312528@example.com');
        $this->assertEmailRejected('user@placeholder.test');
    }

    public function test_it_accepts_common_permanent_email_providers(): void
    {
        $this->assertEmailAccepted('person@gmail.com');
        $this->assertEmailAccepted('person@outlook.com');
    }

    private function assertEmailRejected(string $email): void
    {
        $failed = false;

        (new RejectDisposableEmailDomain)->validate('email', $email, function () use (&$failed): void {
            $failed = true;
        });

        $this->assertTrue($failed, "Expected {$email} to be rejected.");
    }

    private function assertEmailAccepted(string $email): void
    {
        $failed = false;

        (new RejectDisposableEmailDomain)->validate('email', $email, function () use (&$failed): void {
            $failed = true;
        });

        $this->assertFalse($failed, "Expected {$email} to be accepted.");
    }
}
