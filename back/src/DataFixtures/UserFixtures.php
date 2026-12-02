<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserFixtures extends Fixture
{
    private const array USERS = [
        ['email' => 'admin@gmail.com', 'password' => 'admin', 'roles' => ['ROLE_ADMIN']],
        ['email' => 'user@gmail.com', 'password' => 'user', 'roles' => []],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::USERS as $data) {
            if ($this->users->findOneBy(['email' => $data['email']])) {
                continue;
            }

            $user = new User()
                ->setEmail($data['email'])
                ->setRoles($data['roles']);
            $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));

            $manager->persist($user);
        }

        $manager->flush();
    }
}
