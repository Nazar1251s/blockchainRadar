<?php

namespace App\Tests\Unit;

use App\Entity\WhiteList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * IP у записі — адреса IPv4/IPv6 або діапазон CIDR.
 */
final class WhiteListValidationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'IPv4' => ['192.168.0.10', true];
        yield 'IPv4 з пробілами' => [' 192.168.0.10 ', true];
        yield 'IPv4 неіснуюча' => ['999.1.1.1', false];
        yield 'IPv4 діапазон' => ['192.168.0.0/24', true];
        yield 'IPv4 діапазон /0' => ['0.0.0.0/0', true];
        yield 'IPv4 діапазон /33' => ['192.168.0.0/33', false];
        yield 'IPv4 діапазон з порожньою маскою' => ['192.168.0.0/', false];
        yield 'IPv4 діапазон з нечисловою маскою' => ['192.168.0.0/2a', false];
        yield 'IPv4 діапазон через дефіс' => ['192.168.0.1-192.168.0.9', false];
        yield 'IPv6' => ['2001:db8::1', true];
        yield 'IPv6 діапазон' => ['2001:db8::/32', true];
        yield 'IPv6 діапазон /128' => ['2001:db8::1/128', true];
        yield 'IPv6 діапазон /129' => ['2001:db8::/129', false];
        yield 'дві маски' => ['10.0.0.0/8/8', false];
        yield 'не IP' => ['localhost', false];
        yield 'порожній' => ['', false];
    }

    #[DataProvider('cases')]
    public function testIpFormat(string $ip, bool $valid): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $violations = $validator->validate(new WhiteList()->setIp($ip));

        self::assertSame($valid, 0 === \count($violations), (string) $violations);
        if (!$valid) {
            self::assertSame('ip', $violations[0]->getPropertyPath());
        }
    }
}
