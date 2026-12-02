<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\TransactionExplanation;
use App\Entity\Transaction;
use App\Provider\ProviderException;
use App\Transaction\TransactionExplainer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * POST /api/transactions/{id}/explain — пояснення транзакції від мовної моделі. Нічого не змінює.
 *
 * @implements ProcessorInterface<Transaction, TransactionExplanation>
 */
final class ExplainTransactionProcessor implements ProcessorInterface
{
    public function __construct(private readonly TransactionExplainer $explainer)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): TransactionExplanation
    {
        \assert($data instanceof Transaction);

        if (!$this->explainer->isEnabled()) {
            throw new ServiceUnavailableHttpException(message: 'AI-пояснення вимкнено: не задано OLLAMA_URL.');
        }

        try {
            return $this->explainer->explain($data);
        } catch (ProviderException $e) {
            throw new HttpException(502, $e->getMessage(), $e);
        }
    }
}
