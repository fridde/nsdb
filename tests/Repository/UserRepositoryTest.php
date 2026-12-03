<?php

namespace App\Tests\Repository;

use App\Entity\School;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class UserRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em->getConfiguration()->setUseSchemaEditorApi(true);
        $tool = new SchemaTool($this->em);
        $tool->dropDatabase();
        $tool->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    private function school(string $id): School
    {
        $school = new School();
        $school->id = $id;
        $school->Name = $id;
        $school->Coordinates = null;
        $school->VisitOrder = 1;
        $this->em->persist($school);

        return $school;
    }

    private function user(string $mail, School $primary, School ...$extra): User
    {
        $user = new User();
        $user->Mail = $mail;
        $user->FirstName = $mail;
        $user->LastName = null;
        $user->Mobil = null;
        $user->Acronym = null;
        $user->School = $primary;
        foreach ($extra as $school) {
            $user->addExtraSchool($school);
        }
        $this->em->persist($user);

        return $user;
    }

    public function testHasSchoolReturnsPrimaryAndExtraSchoolMembersWithoutDuplicates(): void
    {
        $a = $this->school('a');
        $b = $this->school('b');
        $c = $this->school('c');
        $this->user('onlya', $a);
        $this->user('onlyb', $b);
        $this->user('a-and-b', $a, $b, $c);
        $this->user('b-and-a', $b, $a);
        $this->user('onlyc', $c);
        $this->em->flush();
        $this->em->clear();

        /** @var UserRepository $repo */
        $repo = $this->em->getRepository(User::class);
        $b = $this->em->find(School::class, 'b');

        $mails = $repo->hasSchool($b)->getMatching()
            ->map(fn(User $u) => $u->Mail)->getValues();
        sort($mails);

        $this->assertSame(['a-and-b', 'b-and-a', 'onlyb'], $mails);
    }

    public function testHasSchoolWithoutAnyExtraSchoolMembers(): void
    {
        $a = $this->school('a');
        $this->school('b');
        $this->user('onlya', $a);
        $this->em->flush();
        $this->em->clear();

        /** @var UserRepository $repo */
        $repo = $this->em->getRepository(User::class);

        $this->assertCount(1, $repo->hasSchool($this->em->find(School::class, 'a'))->getMatching());
        $this->assertCount(0, $repo->hasSchool($this->em->find(School::class, 'b'))->getMatching());
    }
}
