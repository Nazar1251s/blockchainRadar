<?php

namespace App\Provider\Http;

use App\Entity\Proxy;
use App\Provider\ProviderException;
use App\Repository\ProxyRepository;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * GET-запити JSON через пул проксі (як MakeRequest у старому проєкті):
 * береться активний проксі, яким найдавніше користувались; якщо він не відповів, повернув 429 або 5xx —
 * пробуємо наступний. Коли активних проксі немає, запит іде напряму.
 *
 * Кожна спроба пишеться в proxy_log, стан проксі оновлюється. Пишемо через DBAL, а не через EntityManager,
 * щоб не зачепити flush чужих незбережених змін.
 */
class ProxiedHttpClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ProxyRepository $proxies,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly int $maxAttempts = 3,
        private readonly float $timeout = 15,
    ) {
    }

    /**
     * @return array<mixed>
     *
     * @throws ProviderException усі спроби невдалі або відповідь 4xx (крім 429)
     */
    public function getJson(string $url): array
    {
        $tried = [];
        $lastError = null;

        for ($attempt = 1; $attempt <= $this->maxAttempts; ++$attempt) {
            $proxy = $this->proxies->findNextForRequest($tried);
            if (null === $proxy && [] !== $tried) {
                break; // проксі закінчились
            }
            if (null !== $proxy) {
                $tried[] = (int) $proxy->getId();
            }

            try {
                return $this->attempt($url, $proxy);
            } catch (RetryableException $e) {
                $lastError = $e->getPrevious();
                if (null === $proxy) {
                    break; // напряму повторювати немає сенсу
                }
            }
        }

        throw $lastError instanceof ProviderException ? $lastError : new ProviderException('Запит не вдався: '.$url);
    }

    /**
     * @return array<mixed>
     */
    private function attempt(string $url, ?Proxy $proxy): array
    {
        $options = ['timeout' => $this->timeout, 'headers' => ['Accept' => 'application/json']];
        if (null !== $proxy) {
            $options['proxy'] = $proxy->toUrl();
        }

        $status = null;
        try {
            $response = $this->httpClient->request('GET', $url, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            $this->record($proxy, $url, false, $e->getMessage(), $status);
            throw new RetryableException(new ProviderException($e->getMessage(), $status, previous: $e));
        }

        if (429 === $status || $status >= 500) {
            $error = "HTTP {$status}";
            $this->record($proxy, $url, false, $error, $status);
            throw new RetryableException(new ProviderException($error.': '.mb_substr($content, 0, 200), $status));
        }

        // Проксі спрацював, навіть якщо сервіс відповів 4xx (наприклад, невідомий хеш)
        $this->record($proxy, $url, true, null, $status);

        $data = json_decode($content, true);
        if ($status >= 400) {
            $message = \is_array($data) ? (string) ($data['message'] ?? $data['error'] ?? "HTTP {$status}") : "HTTP {$status}";
            throw new ProviderException($message, $status);
        }
        if (!\is_array($data)) {
            throw new ProviderException('Відповідь не JSON: '.mb_substr($content, 0, 200), $status);
        }

        return $data;
    }

    private function record(?Proxy $proxy, string $url, bool $ok, ?string $error, ?int $status): void
    {
        $now = new \DateTimeImmutable();
        try {
            $this->connection->insert('proxy_log', [
                'proxy_id' => $proxy?->getId(),
                'url' => $url,
                'ok' => $ok,
                'error' => $error,
                'status_code' => $status,
                'requested_at' => $now->format('Y-m-d H:i:s'),
            ], ['ok' => 'boolean']);
            if (null !== $proxy) {
                $this->connection->update('proxy', [
                    'last_request_at' => $now->format('Y-m-d H:i:s'),
                    'last_request_ok' => $ok,
                    'last_error' => $error,
                ], ['id' => $proxy->getId()], ['last_request_ok' => 'boolean']);
                // Щоб наступний вибір у цьому ж процесі бачив свіжий час
                $proxy->recordRequest($ok, $error, $now);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Не вдалося записати proxy_log: '.$e->getMessage());
        }

        if (!$ok) {
            $this->logger->notice(\sprintf('Запит %s через %s не вдався: %s', $url, $proxy?->getHost() ?? 'напряму', $error));
        }
    }
}
