<?php

namespace App\Tests\Unit;

use App\Enum\TransactionStatus;
use App\Provider\Blockchain\BlockchainTx;
use App\Transaction\Btc;
use App\Transaction\StatusChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Розбір транзакцій blockchain.info, перетворення сум, backoff перевірки статусу.
 */
final class BlockchainTxTest extends TestCase
{
    private const string OUR = 'bc1qour';

    public function testIncomingToOurAddressSumsOutputs(): void
    {
        $tx = new BlockchainTx(self::tx(
            inputs: [['addr' => 'bc1qsender', 'value' => 300000]],
            outputs: [[self::OUR, 100000], ['bc1qchange', 150000], [self::OUR, 23456]],
            fee: 26544,
        ));

        self::assertSame([self::OUR => '0.00123456'], $tx->incomingTo([self::OUR => true]));
        self::assertSame('bc1qsender', $tx->fromAddress());
        self::assertSame('0.00026544', $tx->fee());
        self::assertSame(TransactionStatus::Pending, $tx->status());
        self::assertEquals(new \DateTimeImmutable('@1764000000'), $tx->time());
    }

    public function testOutgoingTransactionIsIgnored(): void
    {
        $tx = new BlockchainTx(self::tx(
            inputs: [['addr' => self::OUR, 'value' => 200000]],
            outputs: [['bc1qsomeone', 100000], [self::OUR, 90000]],
        ));

        self::assertSame([], $tx->incomingTo([self::OUR => true]));
    }

    public function testSeveralOfOurAddressesAndMixer(): void
    {
        $tx = new BlockchainTx(self::tx(
            inputs: [['addr' => 'bc1qa', 'value' => 100000], ['addr' => 'bc1qb', 'value' => 100000]],
            outputs: [[self::OUR, 50000], ['bc1qour2', 1], ['bc1qforeign', 10000]],
        ));

        self::assertSame(
            [self::OUR => '0.00050000', 'bc1qour2' => '0.00000001'],
            $tx->incomingTo([self::OUR => true, 'bc1qour2' => true]),
        );
        self::assertSame(BlockchainTx::MIXER, $tx->fromAddress());
        // fee немає в даних: різниця входів і виходів
        self::assertSame('0.00139999', $tx->fee());
    }

    public function testStatus(): void
    {
        self::assertSame(TransactionStatus::Confirmed, new BlockchainTx(self::tx(blockHeight: 900000))->status());
        self::assertSame(TransactionStatus::Invalid, new BlockchainTx(self::tx(doubleSpend: true))->status());
        self::assertSame(TransactionStatus::Pending, new BlockchainTx(self::tx())->status());
    }

    /**
     * @return iterable<array{int|string, string}>
     */
    public static function satoshi(): iterable
    {
        yield [0, '0.00000000'];
        yield [1, '0.00000001'];
        yield [123456789, '1.23456789'];
        yield ['2100000000000000', '21000000.00000000'];
    }

    #[DataProvider('satoshi')]
    public function testFromSatoshi(int|string $satoshi, string $btc): void
    {
        self::assertSame($btc, Btc::fromSatoshi($satoshi));
    }

    public function testAddressFormat(): void
    {
        self::assertTrue(Btc::isAddress('1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa'));
        self::assertTrue(Btc::isAddress('3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy'));
        self::assertTrue(Btc::isAddress('bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq'));
        self::assertFalse(Btc::isAddress('аіві'));
        self::assertFalse(Btc::isAddress('bc1qdevfixture0000000000000000000000000000'));
        self::assertFalse(Btc::isAddress('1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa|x'));
    }

    public function testStatusCheckBackoff(): void
    {
        self::assertSame(20, StatusChecker::delayMinutes(1));
        self::assertSame(40, StatusChecker::delayMinutes(2));
        self::assertSame(80, StatusChecker::delayMinutes(3));
        self::assertSame(20 * 2 ** 19, StatusChecker::delayMinutes(100));
    }

    /**
     * @param list<array{addr: string, value: int}> $inputs
     * @param list<array{string, int}>              $outputs
     *
     * @return array<mixed>
     */
    public static function tx(
        array $inputs = [['addr' => 'bc1qsender', 'value' => 100000]],
        array $outputs = [[self::OUR, 90000]],
        ?int $fee = null,
        ?int $blockHeight = null,
        bool $doubleSpend = false,
        string $hash = 'abc',
    ): array {
        $tx = [
            'hash' => $hash,
            'time' => 1764000000,
            'double_spend' => $doubleSpend,
            'inputs' => array_map(static fn (array $i) => ['prev_out' => $i], $inputs),
            'out' => array_map(static fn (array $o) => ['addr' => $o[0], 'value' => $o[1]], $outputs),
        ];
        if (null !== $fee) {
            $tx['fee'] = $fee;
        }
        if (null !== $blockHeight) {
            $tx['block_height'] = $blockHeight;
        }

        return $tx;
    }
}
