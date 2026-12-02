<?php

namespace App\Log;

use App\Enum\LogChannel;
use App\Enum\LogLevel;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Пише в таблицю system_log (сторінка «Системні логи») і дублює в звичайний лог контейнера.
 *
 * Пише напряму через DBAL: запис не залежить від стану EntityManager (він міг закритися після помилки)
 * і не потрапляє в чужий flush. Збій запису логу ніколи не ламає саму дію.
 */
class SystemLogger
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function success(LogChannel $channel, string $message, array $context = [], ?string $userEmail = null): void
    {
        $this->log(LogLevel::Success, $channel, $message, $context, $userEmail);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(LogChannel $channel, string $message, array $context = [], ?string $userEmail = null): void
    {
        $this->log(LogLevel::Info, $channel, $message, $context, $userEmail);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(LogChannel $channel, string $message, array $context = [], ?string $userEmail = null): void
    {
        $this->log(LogLevel::Warning, $channel, $message, $context, $userEmail);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(LogChannel $channel, string $message, array $context = [], ?string $userEmail = null): void
    {
        $this->log(LogLevel::Error, $channel, $message, $context, $userEmail);
    }

    /**
     * @param array<string, mixed> $context
     * @param string|null           $userEmail за замовчуванням — поточний користувач (якщо є)
     */
    public function log(LogLevel $level, LogChannel $channel, string $message, array $context = [], ?string $userEmail = null): void
    {
        $psrLevel = match ($level) {
            LogLevel::Success, LogLevel::Info => 'info',
            LogLevel::Warning => 'warning',
            LogLevel::Error => 'error',
        };
        $this->logger->log($psrLevel, "[{$channel->value}] {$message}", $context);

        try {
            $this->connection->insert('system_log', [
                'level' => $level->value,
                'channel' => $channel->value,
                'message' => $message,
                'context' => $context ? json_encode($context, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'user_email' => $userEmail ?? $this->security->getUser()?->getUserIdentifier(),
                'ip' => $this->requestStack->getMainRequest()?->getClientIp(),
                'created_at' => new \DateTimeImmutable()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Не вдалося записати system_log: '.$e->getMessage());
        }
    }
}
