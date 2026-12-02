<?php

namespace App\Tests\Support;

use App\Ai\TextGenerator;

/**
 * Замість Ollama у тестовому оточенні (config/services_test.yaml): без мережі.
 */
final class FakeTextGenerator implements TextGenerator
{
    public bool $enabled = false;
    public string $reply = 'Тестове пояснення.';
    /** @var list<array{system: string, user: string}> */
    public array $calls = [];

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function generate(string $system, string $user): string
    {
        $this->calls[] = ['system' => $system, 'user' => $user];

        return $this->reply;
    }
}
