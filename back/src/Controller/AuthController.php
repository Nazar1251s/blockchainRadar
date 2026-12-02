<?php

namespace App\Controller;

use App\Ai\TextGenerator;
use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Cookie\JWTCookieProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class AuthController extends AbstractController
{
    #[Route('/api/me', methods: ['GET'])]
    public function me(
        #[CurrentUser] User $user,
        Request $request,
        #[Autowire(env: 'bool:IP_WHITELIST_ENABLED')] bool $ipWhiteListEnabled,
        TextGenerator $ai,
    ): JsonResponse {
        return $this->json([
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
            // Щоб в адмінці білого списку було видно, з якого IP зараз заходиш
            'ip' => $request->getClientIp(),
            'ipWhiteListEnabled' => $ipWhiteListEnabled,
            // Показувати кнопку «Пояснити» в картці транзакції
            'aiEnabled' => $ai->isEnabled(),
        ]);
    }

    #[Route('/api/logout', methods: ['POST'])]
    public function logout(
        #[Autowire(service: 'lexik_jwt_authentication.cookie_provider.BEARER')]
        JWTCookieProvider $cookieProvider,
    ): Response {
        $response = new Response(status: Response::HTTP_NO_CONTENT);
        // Параметри cookie — з set_cookies у lexik_jwt_authentication.yaml; «..» — порожній JWT
        $response->headers->setCookie($cookieProvider->createCookie('..')->withValue(null)->withExpires(1));

        return $response;
    }
}
