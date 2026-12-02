<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/transactions/{id}/confirm — ручне підтвердження транзакції адміном.
 *
 * @implements ProcessorInterface<Transaction, Transaction>
 */
final class ConfirmTransactionProcessor implements ProcessorInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Transaction
    {
        \assert($data instanceof Transaction);

        if (!$data->canBeConfirmedManually()) {
            throw new ConflictHttpException('Транзакцію вже підтверджено.');
        }

        $data->confirmManually();
        $this->entityManager->flush();

        return $data;
    }
}
