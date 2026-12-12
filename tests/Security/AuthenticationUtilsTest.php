<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\AuthenticationUtils;
use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;
use Carbon\Carbon;

class AuthenticationUtilsTest extends DatabaseTestCase
{
    private ApiKeyManager $akm;
    private AuthenticationUtils $authUtil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->akm = self::getContainer()->get(ApiKeyManager::class);
        $this->authUtil = new AuthenticationUtils($this->em, $this->akm);
    }

    private function persistedUser(string $mail = 'user@example.com'): User
    {
        $school = EntityFactory::school($this->em, 'school-' . $mail);
        $user = EntityFactory::user($this->em, $mail, $school);
        $this->em->flush();

        return $user;
    }

    public function testCreateCookieWithAuthKeyProducesAValidCookieKey(): void
    {
        $user = $this->persistedUser();

        $cookie = $this->authUtil->createCookieWithAuthKey($user);

        $this->assertSame('key', $cookie->getName());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertFalse($cookie->isRaw());
        $this->assertSame(
            Carbon::today()->addDays(360)->getTimestamp(),
            $cookie->getExpiresTime()
        );

        $key = $this->akm->createKeyFromGivenString($cookie->getValue());
        $this->assertSame(Key::TYPE_COOKIE, $key->type);
        $this->assertSame((string) $user->id, $key->id);
        $this->assertTrue($this->akm->isValidKey($key));
    }

    public function testCreateCookieWithAuthKeyHonoursAnExplicitExpiryDate(): void
    {
        $user = $this->persistedUser();
        $expiry = Carbon::parse('2030-01-02 03:04:05');

        $cookie = $this->authUtil->createCookieWithAuthKey($user, $expiry);

        $this->assertSame($expiry->getTimestamp(), $cookie->getExpiresTime());
    }

    public function testCreateKeyStringForUserDefaultsToAUrlKey(): void
    {
        $user = $this->persistedUser();

        $key = $this->akm->createKeyFromGivenString($this->authUtil->createKeyStringForUser($user));

        $this->assertSame(Key::TYPE_URL, $key->type);
        $this->assertSame((string) $user->id, $key->id);
        $this->assertTrue($this->akm->isValidKey($key));
    }

    public function testCreateKeyStringForUserWithALoginType(): void
    {
        $user = $this->persistedUser();

        $code = $this->authUtil->createKeyStringForUser($user, Key::TYPE_LOGIN);
        $key = $this->akm->createKeyFromGivenString($code);

        $this->assertSame(Key::TYPE_LOGIN, $key->type);
        $this->assertSame((string) Key::getDayFiveHoursAgo(), $key->version);
        $this->assertTrue($this->akm->isValidKey($key));
    }

    public function testCreateUrlKeyStringForUserDelegatesToTheUrlType(): void
    {
        $user = $this->persistedUser();

        $key = $this->akm->createKeyFromGivenString($this->authUtil->createUrlKeyStringForUser($user));

        $this->assertSame(Key::TYPE_URL, $key->type);
        $this->assertTrue($this->akm->isValidKey($key));
    }

    public function testGetUserFromKeyReturnsThePersistedUser(): void
    {
        $user = $this->persistedUser('found@example.com');

        $key = $this->akm->createKeyFromValues(Key::TYPE_URL, (string) $user->id);
        $found = $this->authUtil->getUserFromKey($key);

        $this->assertNotNull($found);
        $this->assertSame($user->id, $found->id);
        $this->assertSame('found@example.com', $found->Mail);
    }

    public function testGetUserFromKeyReturnsNullForAnUnknownUser(): void
    {
        $key = $this->akm->createKeyFromValues(Key::TYPE_URL, '999999');

        $this->assertNull($this->authUtil->getUserFromKey($key));
    }
}
