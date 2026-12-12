<?php

namespace App\Tests\Security\Voter;

use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Security\Voter\ApiKeyVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class ApiKeyVoterTest extends TestCase
{
    private function keyCode(string $type, string $id = '1'): string
    {
        $manager = new ApiKeyManager(new RequestStack(), 'cron-version', 'app-secret');
        $key = $manager->createKeyFromValues($type, $id);

        return $manager->createCodeStringForKey($key);
    }

    private function vote(string $attribute, ?string $keyCode, ?string $subject = null): int
    {
        $stack = new RequestStack();
        $request = new Request();
        if ($keyCode !== null) {
            $request->query->set('key', $keyCode);
        }
        $stack->push($request);

        $voter = new ApiKeyVoter(new ApiKeyManager($stack, 'cron-version', 'app-secret'));
        $token = $this->createStub(TokenInterface::class);

        return $voter->vote($token, $subject, [$attribute]);
    }

    public function testGrantsAValidKeyOfTheRequestedType(): void
    {
        foreach ([Key::TYPE_URL, Key::TYPE_COOKIE, Key::TYPE_ANON, Key::TYPE_CRON] as $type) {
            $this->assertSame(
                VoterInterface::ACCESS_GRANTED,
                $this->vote($type, $this->keyCode($type)),
                $type
            );
        }
    }

    public function testDeniesAKeyOfAnotherType(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(Key::TYPE_URL, $this->keyCode(Key::TYPE_COOKIE))
        );
    }

    public function testDeniesATamperedKey(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(Key::TYPE_URL, 'u-1-abcde-00000000')
        );
    }

    public function testDeniesWhenNoKeyIsGiven(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(Key::TYPE_URL, null));
    }

    public function testAbstainsForUnsupportedAttributes(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->vote('view', $this->keyCode(Key::TYPE_URL))
        );
    }

    /**
     * Documents the current gap: TYPE_LOGIN is not part of Key::getAllTypes(),
     * so this voter never votes on login keys.
     */
    public function testAbstainsOnLoginKeys(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->vote(Key::TYPE_LOGIN, $this->keyCode(Key::TYPE_LOGIN))
        );
    }
}
