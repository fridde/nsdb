<?php

namespace App\Tests\Security;

use App\Security\MailAddressAnalyzer;
use PHPUnit\Framework\TestCase;

class MailAddressAnalyzerTest extends TestCase
{
    private function analyzer(): object
    {
        return new class {
            use MailAddressAnalyzer;
        };
    }

    public function testMicrosoftDomains(): void
    {
        $analyzer = $this->analyzer();

        foreach (['edu.sigtuna.se', 'sigtuna.se', 'varingaskolan.se'] as $domain) {
            $this->assertSame(
                'microsoft',
                $analyzer->determineOAuthScheme('user@' . $domain),
                $domain
            );
        }
    }

    public function testGoogleDomain(): void
    {
        $this->assertSame(
            'google',
            $this->analyzer()->determineOAuthScheme('user@engelska.se')
        );
    }

    public function testOtherDomainsReturnNull(): void
    {
        $analyzer = $this->analyzer();

        $this->assertNull($analyzer->determineOAuthScheme('user@gmail.com'));
        $this->assertNull($analyzer->determineOAuthScheme('user@example.com'));
    }

    public function testDomainMatchingIsCaseInsensitiveAndTrimmed(): void
    {
        $analyzer = $this->analyzer();

        $this->assertSame(
            'microsoft',
            $analyzer->determineOAuthScheme('  User@EDU.Sigtuna.SE  ')
        );
        $this->assertSame(
            'google',
            $analyzer->determineOAuthScheme('User@Engelska.Se')
        );
    }

    public function testInvalidInputWithoutAtReturnsNull(): void
    {
        $analyzer = $this->analyzer();

        $this->assertNull($analyzer->determineOAuthScheme(''));
        $this->assertNull($analyzer->determineOAuthScheme('not-a-mail-address'));
    }
}
