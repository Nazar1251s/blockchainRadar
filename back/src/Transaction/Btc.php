<?php

namespace App\Transaction;

/**
 * Перетворення сатоші ↔ BTC рядком без втрати точності (bcmath у контейнері немає).
 */
final class Btc
{
    /** Схоже на адресу Bitcoin (base58 1…/3…, bech32 bc1…/tb1…); інакше blockchain.info відхилить увесь запит */
    public static function isAddress(string $address): bool
    {
        return 1 === preg_match('/^([13mn2][a-km-zA-HJ-NP-Z1-9]{25,34}|(bc1|tb1)[02-9ac-hj-np-z]{8,87})$/', $address);
    }

    public static function fromSatoshi(int|string $satoshi): string
    {
        $satoshi = (string) $satoshi;
        $negative = str_starts_with($satoshi, '-');
        $digits = str_pad(ltrim($satoshi, '-'), 9, '0', STR_PAD_LEFT);
        $result = substr($digits, 0, -8).'.'.substr($digits, -8);

        return ($negative ? '-' : '').$result;
    }

    /** Нормалізує суму від провайдера ("0.0015", 1.5e-3) до 8 знаків */
    public static function normalize(string|int|float $amount): string
    {
        return number_format((float) $amount, 8, '.', '');
    }

    /** $amount × $rate з округленням до центів */
    public static function usd(?string $amount, ?string $rate): ?string
    {
        if (null === $amount || null === $rate) {
            return null;
        }

        return number_format((float) $amount * (float) $rate, 2, '.', '');
    }
}
