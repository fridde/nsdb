<?php

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\Role;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    public function testOrderRolesRemovesUnknownRolesAndOrdersKnownOnes(): void
    {
        $this->assertSame(
            [Role::USER, Role::SCHOOL_ADMIN, Role::SUPER_ADMIN],
            Role::orderRoles([Role::SUPER_ADMIN, 'ROLE_UNKNOWN', Role::USER, Role::SCHOOL_ADMIN])
        );
    }

    public function testOrderRolesDeduplicates(): void
    {
        $this->assertSame(
            [Role::USER, Role::SUPER_ADMIN],
            Role::orderRoles([Role::SUPER_ADMIN, Role::USER, Role::USER])
        );
    }

    public function testAddRoleKeepsExistingRolesAndOrdersTheResult(): void
    {
        $this->assertSame(
            [Role::USER, Role::ACTIVE_USER],
            Role::addRole(Role::ACTIVE_USER, [Role::USER])
        );
    }

    public function testAddRoleDoesNotDuplicateAnExistingRole(): void
    {
        $this->assertSame([Role::USER], Role::addRole(Role::USER, [Role::USER]));
    }

    public function testAddRolesAddsAllGivenRoles(): void
    {
        $this->assertSame(
            [Role::USER, Role::ACTIVE_USER, Role::SCHOOL_ADMIN],
            Role::addRoles([Role::SCHOOL_ADMIN, Role::ACTIVE_USER], [Role::USER])
        );
    }

    public function testRemoveRoleRemovesOnlyThatRole(): void
    {
        $this->assertSame(
            [Role::USER, Role::SUPER_ADMIN],
            Role::removeRole(Role::SCHOOL_ADMIN, [Role::USER, Role::SCHOOL_ADMIN, Role::SUPER_ADMIN])
        );
    }

    public function testRemoveRolesRemovesAllGivenRoles(): void
    {
        $this->assertSame(
            [Role::USER],
            Role::removeRoles([Role::ACTIVE_USER, Role::SCHOOL_ADMIN], [Role::USER, Role::ACTIVE_USER, Role::SCHOOL_ADMIN])
        );
    }

    public function testIsAtLeastForEveryImportantPair(): void
    {
        $this->assertTrue(Role::isAtLeast(Role::USER, Role::USER));
        $this->assertTrue(Role::isAtLeast(Role::ACTIVE_USER, Role::USER));
        $this->assertTrue(Role::isAtLeast(Role::SCHOOL_ADMIN, Role::ACTIVE_USER));
        $this->assertTrue(Role::isAtLeast(Role::SUPER_ADMIN, Role::SCHOOL_ADMIN));
        $this->assertTrue(Role::isAtLeast(Role::SUPER_ADMIN, Role::SUPER_ADMIN));

        $this->assertFalse(Role::isAtLeast(Role::USER, Role::ACTIVE_USER));
        $this->assertFalse(Role::isAtLeast(Role::ACTIVE_USER, Role::SCHOOL_ADMIN));
        $this->assertFalse(Role::isAtLeast(Role::SCHOOL_ADMIN, Role::SUPER_ADMIN));
    }

    public function testGetHighestRoleOfEmptyListIsNull(): void
    {
        $this->assertNull(Role::getHighestRole([]));
    }

    public function testGetHighestRoleIgnoresOrderAndUnknownRoles(): void
    {
        $this->assertSame(
            Role::SCHOOL_ADMIN,
            Role::getHighestRole([Role::SCHOOL_ADMIN, 'ROLE_UNKNOWN', Role::USER])
        );
        $this->assertSame(Role::SUPER_ADMIN, Role::getHighestRole([Role::SUPER_ADMIN, Role::USER]));
    }

    public function testIsValidRole(): void
    {
        $this->assertTrue(Role::isValidRole(Role::USER));
        $this->assertTrue(Role::isValidRole(Role::SUPER_ADMIN));
        $this->assertFalse(Role::isValidRole('ROLE_UNKNOWN'));
        $this->assertFalse(Role::isValidRole('user'));
    }

    public function testVerifyThrowsForUnknownRole(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::verify('ROLE_UNKNOWN');
    }

    public function testAddRolesThrowsForUnknownRole(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::addRoles([Role::USER, 'ROLE_UNKNOWN'], []);
    }

    public function testRemoveRolesThrowsForUnknownRole(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::removeRoles(['ROLE_UNKNOWN'], [Role::USER]);
    }

    public function testNewUserAlwaysHasTheUserRole(): void
    {
        $user = new User();

        $this->assertSame([Role::USER], $user->getRoles());
        $this->assertTrue($user->hasRole(Role::USER));
        $this->assertFalse($user->hasAtLeastRole(Role::ACTIVE_USER));
        $this->assertTrue($user->isPending());
    }

    public function testUserRoleTransitionsThroughTheRoleHelpers(): void
    {
        $user = new User();
        $user->addRole(Role::ACTIVE_USER);

        $this->assertSame([Role::USER, Role::ACTIVE_USER], $user->getRoles());
        $this->assertFalse($user->isPending());
        $this->assertTrue($user->hasAtLeastRole(Role::ACTIVE_USER));

        $user->addRoles([Role::SCHOOL_ADMIN, Role::SUPER_ADMIN]);
        $this->assertSame(
            [Role::USER, Role::ACTIVE_USER, Role::SCHOOL_ADMIN, Role::SUPER_ADMIN],
            $user->getRoles()
        );
        $this->assertTrue($user->hasAtLeastRole(Role::SCHOOL_ADMIN));

        $user->removeRole(Role::SUPER_ADMIN);
        $this->assertSame(
            [Role::USER, Role::ACTIVE_USER, Role::SCHOOL_ADMIN],
            $user->getRoles()
        );

        $user->removeRoles([Role::SCHOOL_ADMIN, Role::ACTIVE_USER]);
        $this->assertSame([Role::USER], $user->getRoles());
        $this->assertTrue($user->isPending());
    }
}
