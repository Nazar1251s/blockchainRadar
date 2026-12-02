<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\CryptoapisSubscription;
use App\Provider\ProviderException;
use App\Transaction\Cryptoapis\SubscriptionSync;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Видалення підписки з адмінки: спершу в Crypto APIs, потім у нас.
 *
 * @implements ProcessorInterface<CryptoapisSubscription, null>
 */
final readonly class RemoveCryptoapisSubscriptionProcessor implements ProcessorInterface
{
    public function __construct(private SubscriptionSync $sync)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        try {
            $this->sync->remove($data);
        } catch (ProviderException $e) {
            throw new HttpException(502, 'Crypto APIs не видалив підписку: '.$e->getMessage(), $e);
        }

        return null;
    }
}
