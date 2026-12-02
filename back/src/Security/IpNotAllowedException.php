<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/**
 * IP клієнта не дозволений білим списком. Код 403: lexik віддає його як статус відповіді на /api/login.
 */
final class IpNotAllowedException extends CustomUserMessageAccountStatusException
{
    public function __construct(?string $ip)
    {
        parent::__construct(
            'Доступ з IP {{ ip }} заборонено.',
            ['{{ ip }}' => $ip ?? 'невідомо'],
            Response::HTTP_FORBIDDEN,
        );
    }
}
