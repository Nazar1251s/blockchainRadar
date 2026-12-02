<?php

namespace App\Security;

use App\Entity\User;
use App\Enum\WhiteListType;
use App\Repository\WhiteListRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Пускає користувача лише з IP, дозволеного білим списком (сувора модель: без запису доступу немає).
 *
 * Запис діє на користувача, якщо в ньому немає користувачів (діє на всіх) або користувач у ньому є,
 * і якщо його тип порожній (web і api) або збігається з типом поточного доступу.
 *
 * Перевірка йде після перевірки пароля (щоб не підказувати, чи існує email) і на кожному запиті з JWT.
 * IP_WHITELIST_ENABLED=false вимикає перевірку повністю.
 */
final class IpWhiteListChecker implements UserCheckerInterface
{
    public function __construct(
        private readonly WhiteListRepository $whiteList,
        private readonly RequestStack $requestStack,
        #[Autowire(env: 'bool:IP_WHITELIST_ENABLED')]
        private readonly bool $enabled,
    ) {
    }

    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$this->enabled || !$user instanceof User) {
            return;
        }

        // IP з урахуванням довірених проксі (SYMFONY_TRUSTED_PROXIES)
        $ip = $this->requestStack->getMainRequest()?->getClientIp();

        if (null === $ip || !$this->isAllowed($user, $ip)) {
            throw new IpNotAllowedException($ip);
        }
    }

    private function isAllowed(User $user, string $ip): bool
    {
        foreach ($this->whiteList->findApplicable($user, $this->accessType()) as $entry) {
            if (IpUtils::checkIp($ip, $entry->getIp())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Зараз увесь доступ іде з адмінки (JWT у cookie), тобто це web.
     * Коли з'явиться доступ по токену в заголовку Authorization, тут треба повертати WhiteListType::Api.
     */
    private function accessType(): WhiteListType
    {
        return WhiteListType::Web;
    }
}
