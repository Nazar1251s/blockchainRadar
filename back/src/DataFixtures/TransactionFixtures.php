<?php

namespace App\DataFixtures;

use App\Entity\Chain;
use App\Entity\TrackedAddress;
use App\Entity\Transaction;
use App\Enum\Currency;
use App\Enum\Provider;
use App\Enum\TransactionSource;
use App\Enum\TransactionStage;
use App\Enum\TransactionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Приклади транзакцій для розробки адмінки, поки немає фонової перевірки блокчейну.
 * doctrine:fixtures:load --append --group=TransactionFixtures
 */
class TransactionFixtures extends Fixture implements FixtureGroupInterface
{
    private const string ADDRESS = 'bc1qdevfixture0000000000000000000000000000';

    public static function getGroups(): array
    {
        return ['TransactionFixtures'];
    }

    public function load(ObjectManager $manager): void
    {
        $chain = $manager->getRepository(Chain::class)->findOneBy(['currency' => Currency::Bitcoin]);
        if (null === $chain) {
            throw new \RuntimeException('Немає мережі bitcoin: спершу запусти app:chains:sync.');
        }

        $tracked = $manager->getRepository(TrackedAddress::class)->findOneBy(['address' => self::ADDRESS])
            ?? new TrackedAddress()->setAddress(self::ADDRESS)->setChain($chain);
        $manager->persist($tracked);

        $statuses = [TransactionStatus::Pending, TransactionStatus::Confirmed, TransactionStatus::Invalid];
        for ($i = 1; $i <= 30; ++$i) {
            $hash = hash('sha256', 'dev-fixture-'.$i);
            if ($manager->getRepository(Transaction::class)->findOneBy(['hash' => $hash])) {
                continue;
            }

            $status = $statuses[$i % 3];
            $occurredAt = new \DateTimeImmutable("-{$i} hours");
            $amount = number_format($i * 0.0123, 8, '.', '');
            $rate = (string) (60000 + $i * 100);

            $transaction = new Transaction()
                ->setTrackedAddress($tracked)
                ->setHash($hash)
                ->setSource(TransactionSource::Manual)
                ->setFromAddress('bc1qsender'.str_pad((string) $i, 32, '0', STR_PAD_LEFT))
                ->setProvider(Provider::Cryptoapis)
                ->setProviderPayload(['fixture' => true, 'n' => $i])
                ->setOccurredAt($occurredAt)
                ->setCreatedAt($occurredAt->modify('+3 minutes'))
                ->setAmount($amount)
                ->setFee('0.00001200')
                ->setStatus($status)
                ->setValid(TransactionStatus::Invalid === $status ? false : (TransactionStatus::Confirmed === $status ? true : null))
                ->setValidMessage(TransactionStatus::Invalid === $status ? 'Транзакцію не знайдено в блокчейні' : null)
                ->addMessages(['Транзакцію виявлено']);

            foreach ([Provider::Cryptoapis, Provider::Blockchain, Provider::Blockchair] as $k => $provider) {
                $transaction->rate($provider, TransactionStage::Pending)
                    ->setRateUsd($rate)
                    ->setRateAt($occurredAt->modify("+{$k} minutes"))
                    ->setAmountUsd(self::usd((float) $amount * (float) $rate))
                    ->setFeeUsd(Provider::Blockchair === $provider ? null : self::usd(0.000012 * (float) $rate));
            }

            if (TransactionStatus::Confirmed === $status) {
                $transaction
                    ->setConfirmedAt($occurredAt->modify('+40 minutes'))
                    ->setConfirmedAmount($amount)
                    ->setConfirmedFee('0.00001200')
                    ->addMessages(['Транзакцію підтверджено']);
                $transaction->rate(Provider::Cryptoapis, TransactionStage::Confirmed)
                    ->setRateUsd($rate)
                    ->setRateAt($occurredAt->modify('+41 minutes'))
                    ->setAmountUsd(self::usd((float) $amount * (float) $rate))
                    ->setFeeUsd(self::usd(0.000012 * (float) $rate));
                $transaction->markEnriched(TransactionStage::Confirmed, $occurredAt->modify('+41 minutes'));
            }
            // Курси вже задані: воркер не має їх перезаписувати
            $transaction->markEnriched(TransactionStage::Pending, $occurredAt->modify('+3 minutes'));

            $manager->persist($transaction);
        }

        $manager->flush();
    }

    private static function usd(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
