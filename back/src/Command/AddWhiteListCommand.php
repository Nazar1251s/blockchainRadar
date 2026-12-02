<?php

namespace App\Command;

use App\Entity\WhiteList;
use App\Enum\WhiteListType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Додає запис у білий список з консолі: для першого запуску (порожній список нікого не пускає)
 * і щоб повернути доступ, якщо адмін відрізав собі IP.
 */
#[AsCommand('app:white-list:add', 'Дозволяє доступ з IP або CIDR-діапазону')]
final class AddWhiteListCommand
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @param list<string> $user
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('IP (192.168.0.10) або діапазон CIDR (192.168.0.0/24, 2001:db8::/32)')]
        string $ip,
        #[Option('Лише для цих користувачів (email); без опції — для всіх')]
        array $user = [],
        #[Option('web або api; без опції — обидва')]
        ?string $type = null,
        #[Option('Коментар')]
        ?string $comment = null,
    ): int {
        $entry = new WhiteList()
            ->setIp($ip)
            ->setComment($comment);

        if (null !== $type) {
            $whiteListType = WhiteListType::tryFrom($type);
            if (null === $whiteListType) {
                $io->error('--type має бути web або api.');

                return Command::INVALID;
            }
            $entry->setType($whiteListType);
        }

        foreach ($user as $email) {
            $found = $this->users->findOneBy(['email' => $email]);
            if (null === $found) {
                $io->error("Користувача {$email} не знайдено.");

                return Command::FAILURE;
            }
            $entry->addUser($found);
        }

        $violations = $this->validator->validate($entry);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error($violation->getMessage());
            }

            return Command::INVALID;
        }

        $this->entityManager->persist($entry);
        $this->entityManager->flush();

        $io->success(\sprintf(
            'Дозволено %s (%s) для %s.',
            $entry->getIp(),
            $entry->getType()?->value ?? 'web і api',
            $user ? implode(', ', $user) : 'усіх користувачів',
        ));

        return Command::SUCCESS;
    }
}
