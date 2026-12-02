<?php

namespace App\Provider\Blockchain;

use App\Enum\TransactionStatus;
use App\Transaction\Btc;

/**
 * Розбір транзакції у форматі blockchain.info (rawtx, multiaddr.txs, websocket "x").
 */
final class BlockchainTx
{
    /** Кілька різних адрес-відправників (як у старому проєкті) */
    public const string MIXER = 'mixer';

    /**
     * @param array<mixed> $tx
     */
    public function __construct(private readonly array $tx)
    {
    }

    /**
     * @return array<mixed>
     */
    public function raw(): array
    {
        return $this->tx;
    }

    public function hash(): ?string
    {
        return isset($this->tx['hash']) && \is_string($this->tx['hash']) ? $this->tx['hash'] : null;
    }

    /**
     * Як getTransactionStatus у старому BlockchainService: є блок — підтверджена, double spend — невалідна.
     */
    public function status(): TransactionStatus
    {
        $height = $this->tx['block_height'] ?? null;
        if (\is_int($height) && $height > 0) {
            return TransactionStatus::Confirmed;
        }
        if (true === ($this->tx['double_spend'] ?? false)) {
            return TransactionStatus::Invalid;
        }

        return TransactionStatus::Pending;
    }

    public function time(): ?\DateTimeImmutable
    {
        $time = $this->tx['time'] ?? null;

        return is_numeric($time) && $time > 0 ? new \DateTimeImmutable('@'.(int) $time) : null;
    }

    /**
     * Адреси входів (відправники).
     *
     * @return list<string>
     */
    public function inputAddresses(): array
    {
        $addresses = [];
        foreach ($this->tx['inputs'] ?? [] as $input) {
            $address = $input['prev_out']['addr'] ?? null;
            if (\is_string($address) && '' !== $address) {
                $addresses[$address] = true;
            }
        }

        return array_keys($addresses);
    }

    /** Відправник: одна адреса, MIXER, якщо їх кілька, або null */
    public function fromAddress(): ?string
    {
        $inputs = $this->inputAddresses();

        return match (\count($inputs)) {
            0 => null,
            1 => $inputs[0],
            default => self::MIXER,
        };
    }

    /** Комісія в BTC: поле fee або різниця входів і виходів */
    public function fee(): ?string
    {
        if (isset($this->tx['fee']) && is_numeric($this->tx['fee'])) {
            return Btc::fromSatoshi((int) $this->tx['fee']);
        }

        $in = 0;
        foreach ($this->tx['inputs'] ?? [] as $input) {
            if (!isset($input['prev_out']['value']) || !is_numeric($input['prev_out']['value'])) {
                return null;
            }
            $in += (int) $input['prev_out']['value'];
        }
        $out = 0;
        foreach ($this->tx['out'] ?? [] as $output) {
            $out += (int) ($output['value'] ?? 0);
        }

        return $in > 0 && $in >= $out ? Btc::fromSatoshi($in - $out) : null;
    }

    /**
     * Надходження на наші адреси: адреса → сума в BTC (кілька виходів на одну адресу сумуються).
     * Вихідні транзакції (серед входів є наша адреса) пропускаються повністю, як у старому коді.
     *
     * @param array<string, mixed> $ourAddresses ключі — наші адреси
     *
     * @return array<string, string>
     */
    public function incomingTo(array $ourAddresses): array
    {
        foreach ($this->inputAddresses() as $address) {
            if (isset($ourAddresses[$address])) {
                return [];
            }
        }

        $satoshi = [];
        foreach ($this->tx['out'] ?? [] as $output) {
            $address = $output['addr'] ?? null;
            $value = $output['value'] ?? 0;
            if (!\is_string($address) || !isset($ourAddresses[$address]) || !is_numeric($value) || $value <= 0) {
                continue;
            }
            $satoshi[$address] = ($satoshi[$address] ?? 0) + (int) $value;
        }

        return array_map(Btc::fromSatoshi(...), $satoshi);
    }
}
