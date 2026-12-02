<?php

namespace App\Tests\Unit;

use App\Entity\User;
use App\Repository\WhiteListRepository;
use App\Security\IpNotAllowedException;
use App\Security\IpWhiteListChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Перемикач IP_WHITELIST_ENABLED.
 */
final class IpWhiteListCheckerTest extends TestCase
{
    public function testDisabledSkipsCheckCompletely(): void
    {
        $repository = $this->createMock(WhiteListRepository::class);
        $repository->expects(self::never())->method('findApplicable');

        $this->checker($repository, enabled: false)->checkPostAuth(new User());

        $this->addToAssertionCount(1);
    }

    public function testEnabledWithoutEntriesDenies(): void
    {
        $repository = $this->createMock(WhiteListRepository::class);
        $repository->expects(self::once())->method('findApplicable')->willReturn([]);

        $this->expectException(IpNotAllowedException::class);

        $this->checker($repository, enabled: true)->checkPostAuth(new User());
    }

    private function checker(WhiteListRepository $repository, bool $enabled): IpWhiteListChecker
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/api/me', server: ['REMOTE_ADDR' => '203.0.113.5']));

        return new IpWhiteListChecker($repository, $requestStack, $enabled);
    }
}
