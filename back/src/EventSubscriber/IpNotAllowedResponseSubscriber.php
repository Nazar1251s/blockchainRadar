<?php

namespace App\EventSubscriber;

use App\Security\IpNotAllowedException;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Відмову за IP віддаємо як 403 з поясненням, а не як 401 «невірний токен»:
 * інакше фронт вважає, що сесія завершилась, і показує не ту причину.
 */
final class IpNotAllowedResponseSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            Events::AUTHENTICATION_FAILURE => 'onFailure',
            Events::JWT_INVALID => 'onFailure',
        ];
    }

    public function onFailure(AuthenticationFailureEvent $event): void
    {
        $exception = $event->getException();
        if (!$exception instanceof IpNotAllowedException) {
            return;
        }

        $event->setResponse(new JsonResponse([
            'code' => Response::HTTP_FORBIDDEN,
            'message' => strtr($exception->getMessageKey(), $exception->getMessageData()),
        ], Response::HTTP_FORBIDDEN));
    }
}
