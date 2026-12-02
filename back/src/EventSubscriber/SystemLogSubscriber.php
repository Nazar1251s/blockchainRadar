<?php

namespace App\EventSubscriber;

use App\Enum\LogChannel;
use App\Log\SystemLogger;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Записує в системний лог те, що відбувається поза сервісами:
 * - вхід (вдалий і ні);
 * - зміни через API (POST/PUT/PATCH/DELETE): вдалі — success, відхилені (4xx) — warning;
 * - збої сервера (5xx, необроблені винятки) і команд (виняток або ненульовий код виходу) — error.
 * Читання (GET) і вдалі запуски команд за розкладом не пишуться: їх тисячі на добу.
 */
final class SystemLogSubscriber implements EventSubscriberInterface
{
    /** Виняток запиту: чи це збій, видно лише з остаточного статусу відповіді (AccessDenied стане 401/403) */
    private const string EXCEPTION = '_system_log_exception';

    /** Короткі назви ресурсів API Platform для повідомлень */
    private const array RESOURCES = [
        'Chain' => 'мережу',
        'CryptoapisSubscription' => 'підписку Crypto APIs',
        'Proxy' => 'проксі',
        'TrackedAddress' => 'адресу',
        'Transaction' => 'транзакцію',
        'User' => 'користувача',
        'WhiteList' => 'запис білого списку',
    ];

    private bool $consoleErrorLogged = false;

    public function __construct(private readonly SystemLogger $log)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
            KernelEvents::EXCEPTION => 'onException',
            // Після ExceptionListener і серіалізації: статус і тіло відповіді вже остаточні
            KernelEvents::RESPONSE => ['onResponse', -100],
            ConsoleEvents::ERROR => 'onConsoleError',
            ConsoleEvents::TERMINATE => 'onConsoleTerminate',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        // JWT-автентифікатор на firewall api теж шле цю подію — на кожен запит
        if ('login' !== $event->getFirewallName()) {
            return;
        }
        $this->log->success(LogChannel::Auth, 'Вхід у систему', userEmail: $event->getUser()->getUserIdentifier());
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ('login' !== $event->getFirewallName()) {
            return;
        }
        $email = $event->getPassport()?->getBadge(UserBadge::class)?->getUserIdentifier()
            ?? $this->jsonField($event->getRequest(), 'email');
        $reason = $event->getException()->getMessageKey();

        $this->log->warning(
            LogChannel::Auth,
            'Невдала спроба входу'.($email ? ": {$email}" : ''),
            ['reason' => $reason],
            userEmail: \is_string($email) ? mb_substr($email, 0, 180) : null,
        );
    }

    public function onException(ExceptionEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::EXCEPTION, $event->getThrowable());
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $response = $event->getResponse();
        $status = $response->getStatusCode();
        $path = $request->getPathInfo();
        $context = ['method' => $request->getMethod(), 'path' => $path, 'status' => $status];

        // Збій сервера — на будь-якому шляху й методі
        if ($status >= 500) {
            $e = $request->attributes->get(self::EXCEPTION);
            if ($e instanceof \Throwable) {
                $context += ['exception' => $e::class, 'file' => $e->getFile().':'.$e->getLine()];
            }
            $reason = $e instanceof \Throwable ? $e->getMessage() : ($this->detail($response) ?? "HTTP {$status}");
            $this->log->error(LogChannel::System, "{$request->getMethod()} {$path}: {$reason}", $context);

            return;
        }

        if (\in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            || !str_starts_with($path, '/api/')
            // Вхід — через події security, вебхук пише контролер
            || preg_match('#^/api/(login|logout)$|^/api/webhooks/#', $path)
        ) {
            return;
        }

        $action = $this->describe($request);
        if ($status < 400) {
            $this->log->success(LogChannel::Admin, $action, $context);
        } else {
            $detail = $this->detail($response);
            $this->log->warning(LogChannel::Admin, "Не вдалося: {$action}".($detail ? " — {$detail}" : ''), $context);
        }
    }

    public function onConsoleError(ConsoleErrorEvent $event): void
    {
        $this->consoleErrorLogged = true;
        $e = $event->getError();
        $this->log->error(LogChannel::System, \sprintf('Команда %s: %s', $event->getCommand()?->getName() ?? '?', $e->getMessage()), [
            'exception' => $e::class,
            'file' => $e->getFile().':'.$e->getLine(),
        ]);
    }

    public function onConsoleTerminate(ConsoleTerminateEvent $event): void
    {
        $logged = $this->consoleErrorLogged;
        $this->consoleErrorLogged = false;
        if ($logged || 0 === $event->getExitCode()) {
            return;
        }
        $this->log->error(LogChannel::System, \sprintf(
            'Команда %s завершилась з кодом %d',
            $event->getCommand()?->getName() ?? '?',
            $event->getExitCode(),
        ));
    }

    /** «Створено проксі #5», «Транзакцію #12 підтверджено вручну» */
    private function describe(Request $request): string
    {
        $class = $request->attributes->get('_api_resource_class');
        $short = \is_string($class) ? substr(strrchr('\\'.$class, '\\'), 1) : null;
        $resource = self::RESOURCES[$short] ?? $short;
        $id = $request->attributes->get('id');
        $data = $request->attributes->get('data');
        if (null === $id && \is_object($data) && method_exists($data, 'getId')) {
            $id = $data->getId();
        }
        $suffix = null !== $id ? " #{$id}" : '';
        $path = $request->getPathInfo();

        if (null === $resource) {
            return "{$request->getMethod()} {$path}";
        }
        if (str_ends_with($path, '/confirm')) {
            return "Ручне підтвердження: {$resource}{$suffix}";
        }
        if (str_ends_with($path, '/explain')) {
            return "AI-пояснення: {$resource}{$suffix}";
        }

        return match ($request->getMethod()) {
            'POST' => 'Створено',
            'DELETE' => 'Видалено',
            default => 'Змінено',
        }.": {$resource}{$suffix}";
    }

    /** Причина відмови з тіла відповіді API Platform (problem+json) чи lexik */
    private function detail(Response $response): ?string
    {
        $data = json_decode((string) $response->getContent(), true);
        if (!\is_array($data)) {
            return null;
        }
        $detail = $data['detail'] ?? $data['description'] ?? $data['message'] ?? null;

        return \is_string($detail) ? mb_substr($detail, 0, 500) : null;
    }

    private function jsonField(Request $request, string $field): ?string
    {
        $data = json_decode((string) $request->getContent(), true);
        $value = \is_array($data) ? ($data[$field] ?? null) : null;

        return \is_string($value) ? $value : null;
    }
}
