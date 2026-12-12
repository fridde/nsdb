<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\AuthenticationUtils;
use App\Security\AuthKeyAuthenticator;
use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Security\Role;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\EntityFactory;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

class AuthKeyAuthenticatorTest extends DatabaseTestCase
{
    private function keyCode(string $type, string $id = '1', ?string $salt = null): string
    {
        $manager = new ApiKeyManager(new RequestStack(), 'cron-version', 'app-secret');
        $key = $manager->createKeyFromValues($type, $id, null, $salt);

        return $manager->createCodeStringForKey($key);
    }

    private function router(): UrlGeneratorInterface
    {
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(
            fn(string $name, array $parameters = []) => '/generated/'
                . $name
                . (empty($parameters) ? '' : '?' . http_build_query($parameters))
        );

        return $router;
    }

    /**
     * @return array{0: AuthKeyAuthenticator, 1: ApiKeyManager}
     */
    private function authenticator(Request $request): array
    {
        $stack = new RequestStack();
        $stack->push($request);
        $manager = new ApiKeyManager($stack, 'cron-version', 'app-secret');

        return [
            new AuthKeyAuthenticator(new AuthenticationUtils($this->em, $manager), $manager, $this->router()),
            $manager,
        ];
    }

    private function requestWithKey(string $code, string $uri = '/'): Request
    {
        return Request::create($uri, 'GET', ['key' => $code]);
    }

    private function persistedUser(string $mail = 'user@example.com'): User
    {
        $school = EntityFactory::school($this->em, 'school-' . $mail);
        $user = EntityFactory::user($this->em, $mail, $school);
        $this->em->flush();

        return $user;
    }

    public function testSupportsIsFalseWithoutAKey(): void
    {
        [$authenticator] = $this->authenticator(new Request());

        $this->assertFalse($authenticator->supports(new Request()));
    }

    public function testSupportsIsFalseForAnInvalidKeyType(): void
    {
        [$authenticator] = $this->authenticator($this->requestWithKey('x-1-abcde-12345678'));

        $this->assertFalse($authenticator->supports(new Request()));
    }

    public function testSupportsIsTrueForEveryValidKeyType(): void
    {
        foreach ([Key::TYPE_COOKIE, Key::TYPE_LOGIN, Key::TYPE_CRON, Key::TYPE_URL] as $type) {
            [$authenticator] = $this->authenticator($this->requestWithKey($this->keyCode($type)));

            $this->assertTrue($authenticator->supports(new Request()), $type);
        }
    }

    public function testAuthenticateThrowsForAnInvalidKey(): void
    {
        $request = $this->requestWithKey('u-1-abcde-00000000');
        [$authenticator] = $this->authenticator($request);

        $this->expectException(AuthenticationException::class);

        $authenticator->authenticate($request);
    }

    public function testAuthenticateThrowsWhenTheUserDoesNotExist(): void
    {
        $request = $this->requestWithKey($this->keyCode(Key::TYPE_URL, '999999'));
        [$authenticator] = $this->authenticator($request);

        $this->expectException(UserNotFoundException::class);

        $authenticator->authenticate($request);
    }

    public function testCronKeyProducesASuperAdminInMemoryUser(): void
    {
        $request = $this->requestWithKey($this->keyCode(Key::TYPE_CRON));
        [$authenticator] = $this->authenticator($request);

        $user = $authenticator->authenticate($request)->getUser();

        $this->assertInstanceOf(InMemoryUser::class, $user);
        $this->assertSame('cron', $user->getUserIdentifier());
        $this->assertContains(Role::SUPER_ADMIN, $user->getRoles());
    }

    public function testValidLoginKeyResolvesThePersistedUser(): void
    {
        $user = $this->persistedUser('login@example.com');
        $request = $this->requestWithKey($this->keyCode(Key::TYPE_LOGIN, (string) $user->id));
        [$authenticator] = $this->authenticator($request);

        $passport = $authenticator->authenticate($request);
        $badge = $passport->getBadge(UserBadge::class);

        $this->assertNotNull($badge);
        $this->assertSame('login@example.com', $badge->getUserIdentifier());
    }

    public function testLoginSuccessRedirectsWithoutTheKeyAndSetsACookie(): void
    {
        $user = $this->persistedUser('success@example.com');
        $code = $this->keyCode(Key::TYPE_LOGIN, (string) $user->id);
        $request = $this->requestWithKey($code, '/skola/a?key=' . $code . '&foo=bar');
        [$authenticator, $manager] = $this->authenticator($request);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $response = $authenticator->onAuthenticationSuccess($request, $token, 'main');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/skola/a?foo=bar', $response->getTargetUrl());

        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $this->assertSame('key', $cookies[0]->getName());

        $cookieKey = $manager->createKeyFromGivenString($cookies[0]->getValue());
        $this->assertSame(Key::TYPE_COOKIE, $cookieKey->type);
        $this->assertTrue($manager->isValidKey($cookieKey));
    }

    public function testCookieKeySuccessDoesNotRedirect(): void
    {
        $user = $this->persistedUser('cookie@example.com');
        $request = $this->requestWithKey($this->keyCode(Key::TYPE_COOKIE, (string) $user->id));
        [$authenticator] = $this->authenticator($request);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        $this->assertNull($authenticator->onAuthenticationSuccess($request, $token, 'main'));
    }

    public function testCookieFailureRedirectsAndClearsTheCookie(): void
    {
        $request = $this->requestWithKey('c-1-abcde-invalid', '/foo?key=c-1-abcde-invalid');
        [$authenticator] = $this->authenticator($request);

        $response = $authenticator->onAuthenticationFailure($request, new AuthenticationException());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/foo?key=c-1-abcde-invalid', $response->getTargetUrl());

        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $this->assertSame('key', $cookies[0]->getName());
        $this->assertLessThan(time(), $cookies[0]->getExpiresTime());
    }

    public function testLoginFailureRedirectsToTheOutdatedLoginPage(): void
    {
        $request = $this->requestWithKey('l-1-abcde-invalid');
        [$authenticator] = $this->authenticator($request);

        $response = $authenticator->onAuthenticationFailure($request, new AuthenticationException());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/generated/outdated login link', $response->getTargetUrl());
    }

    public function testOtherKeyFailureReturnsAnErrorResponse(): void
    {
        $request = $this->requestWithKey('u-1-abcde-invalid');
        [$authenticator] = $this->authenticator($request);

        $response = $authenticator->onAuthenticationFailure($request, new AuthenticationException());

        $this->assertNotInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame('The key provided was not valid', $response->getContent());
    }

    public function testStartRedirectsToEnterMailWithTheOriginalUri(): void
    {
        $request = Request::create('http://example.com/skola/a?x=1');
        [$authenticator] = $this->authenticator(new Request());

        $response = $authenticator->start($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(Response::HTTP_TEMPORARY_REDIRECT, $response->getStatusCode());

        $location = $response->getTargetUrl();
        $this->assertStringStartsWith('/generated/enter_mail?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('http://example.com/skola/a?x=1', $params['redirect']);
        $this->assertSame('1', $params['x']);
    }
}
