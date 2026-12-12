<?php

namespace App\Tests\Security\Key;

use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Tests\Support\ClockTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class ApiKeyManagerTest extends TestCase
{
    use ClockTrait;

    private function manager(?RequestStack $stack = null): ApiKeyManager
    {
        return new ApiKeyManager($stack ?? new RequestStack(), 'cron-version', 'app-secret');
    }

    private function managerForRequest(?Request $request): ApiKeyManager
    {
        $stack = new RequestStack();
        if ($request !== null) {
            $stack->push($request);
        }

        return $this->manager($stack);
    }

    public function testFullRoundTripOfAUrlKey(): void
    {
        $this->freezeTime('2026-06-15 12:00:00');
        $manager = $this->manager();

        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $code = $manager->createCodeStringForKey($key);
        $parsed = $manager->createKeyFromGivenString($code);

        $this->assertSame(Key::TYPE_URL, $parsed->type);
        $this->assertSame('42', $parsed->id);
        $this->assertSame(5, strlen($parsed->salt));
        $this->assertSame((string) Key::getHalfAYearAgo(), $parsed->version);
        $this->assertSame(8, strlen($parsed->hash));
        $this->assertTrue($manager->isValidKey($parsed));
    }

    public function testCodeStringHasFourSeparatedParts(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');

        $parts = explode(Key::SEPARATOR, $manager->createCodeStringForKey($key));

        $this->assertCount(4, $parts);
        $this->assertSame([Key::TYPE_URL, '42', $key->salt, $key->hash], $parts);
    }

    public function testTamperedIdIsRejected(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $manager->createCodeStringForKey($key);

        $key->id = '43';

        $this->assertFalse($manager->isValidKey($key));
    }

    public function testTamperedSaltIsRejected(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $manager->createCodeStringForKey($key);

        $key->salt = 'xxxxx';

        $this->assertFalse($manager->isValidKey($key));
    }

    public function testTamperedHashIsRejected(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $manager->createCodeStringForKey($key);

        $key->hash = strrev($key->hash);

        $this->assertFalse($manager->isValidKey($key));
    }

    public function testTamperedTypeIsRejected(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $manager->createCodeStringForKey($key);

        $key->type = Key::TYPE_LOGIN;

        $this->assertFalse($manager->isValidKey($key));
    }

    public function testAnotherAppSecretInvalidatesTheKey(): void
    {
        $manager = $this->manager();
        $key = $manager->createKeyFromValues(Key::TYPE_URL, '42');
        $manager->createCodeStringForKey($key);

        $manager->changeAppSecretTemporarily('other-secret');
        $this->assertFalse($manager->isValidKey($key));

        $manager->changeAppSecretTemporarily('app-secret');
        $this->assertTrue($manager->isValidKey($key));
    }

    public function testHashLengthPerType(): void
    {
        $manager = $this->manager();

        foreach ([
                     Key::TYPE_ANON => 64,
                     Key::TYPE_COOKIE => 64,
                     Key::TYPE_CRON => 16,
                     Key::TYPE_URL => 8,
                     Key::TYPE_LOGIN => 8,
                 ] as $type => $expectedLength) {
            $key = $manager->createKeyFromValues($type, '1');
            $manager->createCodeStringForKey($key);

            $this->assertSame($expectedLength, strlen($key->hash), 'hash length for type ' . $type);
        }
    }

    public function testVersionPerType(): void
    {
        $this->freezeTime('2026-06-15 12:00:00');
        $manager = $this->manager();

        $this->assertSame(
            (string) Key::getDayFiveHoursAgo(),
            $manager->createKeyFromValues(Key::TYPE_ANON, '1')->version
        );
        $this->assertSame(
            (string) Key::getDayFiveHoursAgo(),
            $manager->createKeyFromValues(Key::TYPE_LOGIN, '1')->version
        );
        $this->assertSame(
            (string) Key::getHalfAYearAgo(),
            $manager->createKeyFromValues(Key::TYPE_COOKIE, '1')->version
        );
        $this->assertSame(
            (string) Key::getHalfAYearAgo(),
            $manager->createKeyFromValues(Key::TYPE_URL, '1')->version
        );
        $this->assertSame(
            'cron-version',
            $manager->createKeyFromValues(Key::TYPE_CRON, '1')->version
        );
    }

    public function testAnonAndLoginVersionsShiftAroundFiveInTheMorning(): void
    {
        $this->freezeTime('2026-06-15 04:00:00');
        $beforeFive = $this->manager()->createKeyFromValues(Key::TYPE_LOGIN, '1')->version;

        $this->freezeTime('2026-06-15 05:00:00');
        $afterFive = $this->manager()->createKeyFromValues(Key::TYPE_LOGIN, '1')->version;

        $this->assertSame('165', $beforeFive);
        $this->assertSame('166', $afterFive);
    }

    public function testExplicitVersionIsKept(): void
    {
        $key = $this->manager()->createKeyFromValues(Key::TYPE_URL, '1', '1999');

        $this->assertSame('1999', $key->version);
    }

    public function testNullAndEmptyGivenStringCreateAnEmptyKey(): void
    {
        $manager = $this->manager();

        foreach ([null, ''] as $given) {
            $key = $manager->createKeyFromGivenString($given);

            $this->assertNull($key->type);
            $this->assertFalse($key->isValidType());
        }
    }

    public function testUnknownTypeInGivenStringDoesNotThrow(): void
    {
        $key = $this->manager()->createKeyFromGivenString('x-1-abcde-12345678');

        $this->assertSame('x', $key->type);
        $this->assertFalse($key->isValidType());
        $this->assertFalse($this->manager()->isValidKey($key));
    }

    public function testKeyCodePrecedenceIsQueryThenBodyThenCookie(): void
    {
        $request = new Request(
            ['key' => 'from-query'],
            ['key' => 'from-body'],
            [],
            ['key' => 'from-cookie']
        );
        $this->assertSame('from-query', $this->managerForRequest($request)->getKeyCodeFromRequest());

        $request = new Request([], ['key' => 'from-body'], [], ['key' => 'from-cookie']);
        $this->assertSame('from-body', $this->managerForRequest($request)->getKeyCodeFromRequest());

        $request = new Request([], [], [], ['key' => 'from-cookie']);
        $this->assertSame('from-cookie', $this->managerForRequest($request)->getKeyCodeFromRequest());
    }

    public function testKeyCodeIsNullWhenNothingIsGivenOrNoRequestExists(): void
    {
        $this->assertNull($this->managerForRequest(new Request())->getKeyCodeFromRequest());
        $this->assertNull($this->managerForRequest(null)->getKeyCodeFromRequest());
    }
}
