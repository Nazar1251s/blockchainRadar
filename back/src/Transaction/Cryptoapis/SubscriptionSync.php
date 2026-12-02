<?php

namespace App\Transaction\Cryptoapis;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use App\Entity\CryptoapisSubscription;
use App\Entity\TrackedAddress;
use App\Enum\Currency;
use App\Provider\Cryptoapis\CryptoapisClient;
use App\Provider\ProviderException;
use App\Repository\ChainRepository;
use App\Repository\CryptoapisSubscriptionRepository;
use App\Repository\TrackedAddressRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Підписки Crypto APIs: для кожної BTC-адреси — confirmed і unconfirmed.
 * Ліміт підписок вичерпано — видаляємо найстарішу й пробуємо ще раз (як у старому проєкті).
 * Підписки видалених адрес прибираємо в провайдера.
 */
class SubscriptionSync
{
    public const string LIMIT_REACHED = 'blockchain_events_callbacks_limit_reached';
    public const array EVENTS = [CryptoapisSubscription::COINS_UNCONFIRMED, CryptoapisSubscription::COINS_CONFIRMED];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CryptoapisClient $client,
        private readonly ChainRepository $chains,
        private readonly TrackedAddressRepository $addresses,
        private readonly CryptoapisSubscriptionRepository $subscriptions,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SystemLogger $logger,
        #[Autowire(env: 'DEFAULT_URI')]
        private readonly string $defaultUri = '',
    ) {
    }

    /**
     * @return array{created: int, removed: int, errors: int}
     */
    public function sync(int $limit = 50): array
    {
        $result = ['created' => 0, 'removed' => 0, 'errors' => 0];
        if (!$this->client->isEnabled()) {
            return $result;
        }

        foreach ($this->subscriptions->findOrphaned($limit) as $subscription) {
            try {
                $this->remove($subscription);
                ++$result['removed'];
            } catch (ProviderException $e) {
                ++$result['errors'];
                $this->logger->warning(LogChannel::Providers, "Crypto APIs: підписку {$subscription->getReferenceId()} не видалено: {$e->getMessage()}");
            }
        }

        $chain = $this->chains->findActive(Currency::Bitcoin);
        if (null === $chain) {
            return $result;
        }

        foreach ($this->addresses->findWithoutCryptoapisSubscriptions($chain, self::EVENTS, $limit) as $address) {
            $existing = array_map(
                static fn (CryptoapisSubscription $s) => $s->getEventType(),
                $this->subscriptions->findBy(['trackedAddress' => $address]),
            );
            try {
                foreach (array_diff(self::EVENTS, $existing) as $event) {
                    $this->subscribe($address, $event);
                    ++$result['created'];
                }
                $address->setCryptoapisError(null);
            } catch (ProviderException $e) {
                ++$result['errors'];
                $address->setCryptoapisError($e->getMessage());
                $this->logger->warning(LogChannel::Providers, "Crypto APIs: підписка для {$address->getAddress()} не створена: {$e->getMessage()}");
            }
            $this->entityManager->flush();
        }

        return $result;
    }

    public function subscribe(TrackedAddress $address, string $event, bool $retry = true): CryptoapisSubscription
    {
        $callbackUrl = $this->callbackUrl();
        try {
            $item = $this->client->createSubscription($event, (string) $address->getAddress(), $callbackUrl);
        } catch (ProviderException $e) {
            if (!$retry || self::LIMIT_REACHED !== $e->errorCode) {
                throw $e;
            }
            $oldest = $this->subscriptions->findOldest() ?? throw $e;
            $this->logger->info(LogChannel::Providers, "Ліміт підписок Crypto APIs: видаляю найстарішу {$oldest->getReferenceId()}");
            $this->remove($oldest);

            return $this->subscribe($address, $event, false);
        }

        $subscription = new CryptoapisSubscription($address, $event, (string) $item['referenceId'], $callbackUrl, (bool) ($item['isActive'] ?? true));
        $this->entityManager->persist($subscription);
        $this->entityManager->flush();

        return $subscription;
    }

    public function remove(CryptoapisSubscription $subscription): void
    {
        try {
            $this->client->removeSubscription($subscription->getReferenceId());
        } catch (ProviderException $e) {
            // У провайдера її вже немає — прибираємо й у себе
            if (404 !== $e->statusCode) {
                throw $e;
            }
        }
        $this->entityManager->remove($subscription);
        $this->entityManager->flush();
    }

    private function callbackUrl(): string
    {
        $path = $this->urlGenerator->generate('cryptoapis_webhook');

        return '' !== $this->defaultUri ? rtrim($this->defaultUri, '/').$path : $this->urlGenerator->generate('cryptoapis_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
