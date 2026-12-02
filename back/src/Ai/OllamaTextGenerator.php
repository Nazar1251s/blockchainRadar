<?php

namespace App\Ai;

use App\Provider\ProviderException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Локальна модель через Ollama (POST {OLLAMA_URL}/api/chat). Дані транзакцій нікуди за межі сервера не йдуть.
 * Порожній OLLAMA_URL — функцію вимкнено (isEnabled() = false).
 */
#[AsAlias(TextGenerator::class)]
class OllamaTextGenerator implements TextGenerator
{
    /** Перший запит чекає, поки Ollama завантажить модель у пам'ять (десятки секунд) */
    private const int TIMEOUT = 180;

    /** Контекст за замовчуванням в Ollama замалий для JSON транзакції з payload — решта мовчки обрізається */
    private const int CONTEXT_TOKENS = 16384;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'OLLAMA_URL')]
        private readonly string $url,
        #[Autowire(env: 'OLLAMA_MODEL')]
        private readonly string $model,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== trim($this->url);
    }

    public function generate(string $system, string $user): string
    {
        if (!$this->isEnabled()) {
            throw new ProviderException('Ollama не налаштовано: потрібен OLLAMA_URL.');
        }

        // Стандартних 30 с max_execution_time не вистачає, поки Ollama завантажує модель
        set_time_limit(self::TIMEOUT + 30);

        try {
            $response = $this->httpClient->request('POST', rtrim($this->url, '/').'/api/chat', [
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
                'json' => [
                    'model' => $this->model,
                    'stream' => false,
                    // Роздуми лише сповільнюють коротке пояснення на локальній машині
                    'think' => false,
                    'options' => ['temperature' => 0.2, 'num_ctx' => self::CONTEXT_TOKENS],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                ],
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);

        } catch (ExceptionInterface $e) {
            throw new ProviderException('Ollama недоступна: '.$e->getMessage(), previous: $e);
        }

        if ($status >= 400) {
            $error = \is_string($data['error'] ?? null) ? $data['error'] : 'HTTP '.$status;
            throw new ProviderException('Ollama: '.$error, $status);
        }

        $text = $data['message']['content'] ?? null;
        if (!\is_string($text) || '' === trim($text)) {
            throw new ProviderException('Ollama повернула порожню відповідь.');
        }

        return trim($text);
    }
}
