<?php

namespace App\Tests\Security;

use App\Entity\Group;
use App\Entity\School;
use App\Entity\User;
use App\Entity\Visit;
use App\Security\Role;
use App\Security\Voter\SameSchoolVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class SameSchoolVoterTest extends TestCase
{
    private function school(string $id): School
    {
        $school = new School();
        $school->id = $id;

        return $school;
    }

    private function user(School $primary, School ...$extra): User
    {
        $user = new User();
        $user->School = $primary;
        foreach ($extra as $school) {
            $user->addExtraSchool($school);
        }

        return $user;
    }

    private function group(School $school): Group
    {
        $group = new Group();
        $group->School = $school;

        return $group;
    }

    private function vote(
        ?User               $user,
        object|string       $subject,
        string              $attribute = SameSchoolVoter::VIEW,
        array               $grantedRoles = [],
        bool                $superAdmin = false
    ): int
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(
            fn(string $role) => in_array($role, $grantedRoles, true)
                || ($superAdmin && $role === Role::SUPER_ADMIN)
        );
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return (new SameSchoolVoter($security))->vote($token, $subject, [$attribute]);
    }

    public function testSchoolAccessForPrimaryAndExtraSchool(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $this->school('a')));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $this->school('b'), SameSchoolVoter::EDIT));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $this->school('c')));
    }

    public function testGroupAccess(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $this->group($this->school('a'))));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $this->group($this->school('b'))));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $this->group($this->school('c'))));
    }

    public function testVisitAccessThroughGroup(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));

        $visit = new Visit();
        $visit->Group = $this->group($this->school('b'));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, $visit));

        $visit->Group = $this->group($this->school('c'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $visit));

        $visit->Group = null;
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $visit));
    }

    public function testUserAccessWhenAnySchoolIsShared(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $this->user($this->school('b'), $this->school('c')))
        );
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $this->user($this->school('c'))));
    }

    public function testAllSupportedActionsOnOwnSchool(): void
    {
        $user = $this->user($this->school('a'));

        foreach ([
                     SameSchoolVoter::VIEW,
                     SameSchoolVoter::EDIT,
                     SameSchoolVoter::CREATE,
                     SameSchoolVoter::DELETE,
                     SameSchoolVoter::CONFIRM,
                 ] as $attribute) {
            $this->assertSame(
                VoterInterface::ACCESS_GRANTED,
                $this->vote($user, $this->school('a'), $attribute),
                $attribute
            );
        }
    }

    public function testAllSupportedActionsDeniedOnAnotherSchool(): void
    {
        $user = $this->user($this->school('a'));

        foreach ([
                     SameSchoolVoter::VIEW,
                     SameSchoolVoter::EDIT,
                     SameSchoolVoter::CREATE,
                     SameSchoolVoter::DELETE,
                     SameSchoolVoter::CONFIRM,
                 ] as $attribute) {
            $this->assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->vote($user, $this->school('b'), $attribute),
                $attribute
            );
        }
    }

    public function testConfirmVisitIsAllowedForAMember(): void
    {
        $user = $this->user($this->school('a'));
        $visit = new Visit();
        $visit->Group = $this->group($this->school('a'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $visit, SameSchoolVoter::CONFIRM)
        );
    }

    public function testDeletingAUserRequiresTheSchoolAdminRole(): void
    {
        $user = $this->user($this->school('a'));

        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($user, $user, SameSchoolVoter::DELETE)
        );
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $user, SameSchoolVoter::DELETE, [Role::SCHOOL_ADMIN])
        );
    }

    public function testDeletingOtherEntitiesDoesNotRequireTheSchoolAdminRole(): void
    {
        $user = $this->user($this->school('a'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $this->school('a'), SameSchoolVoter::DELETE)
        );
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $this->group($this->school('a')), SameSchoolVoter::DELETE)
        );
    }

    public function testSuperAdminIsAlwaysAllowed(): void
    {
        $user = $this->user($this->school('a'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $this->school('c'), SameSchoolVoter::EDIT, [], true)
        );
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $this->user($this->school('c')), SameSchoolVoter::DELETE, [], true)
        );
    }

    public function testInactiveUserIsDenied(): void
    {
        $user = $this->user($this->school('a'));
        $user->Status = false;

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, $this->school('a')));
    }

    public function testAnonymousUserIsDenied(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(null, $this->school('a'))
        );
    }

    public function testUnsupportedAttributeAbstains(): void
    {
        $user = $this->user($this->school('a'));

        $this->assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->vote($user, $this->school('a'), 'approve')
        );
    }

    public function testUnsupportedSubjectAbstains(): void
    {
        $user = $this->user($this->school('a'));

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($user, new \stdClass()));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($user, 'school'));
    }
}
