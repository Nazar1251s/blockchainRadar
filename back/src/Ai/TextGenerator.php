<?php

namespace App\Ai;

use App\Provider\ProviderException;

/**
 * Генерація тексту мовною моделлю. Окремий інтерфейс, щоб у тестах підставляти фейк без мережі.
 */
interface TextGenerator
{
    public function isEnabled(): bool;

    /**
     * @throws ProviderException
     */
    public function generate(string $system, string $user): string;
}
