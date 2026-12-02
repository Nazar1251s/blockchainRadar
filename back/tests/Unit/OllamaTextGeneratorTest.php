<?php

namespace App\Tests\Unit;

use App\Ai\OllamaTextGenerator;
use App\Provider\ProviderException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

class OllamaTextGeneratorTest extends TestCase
{
    public function testSendsChatRequestAndReturnsText(): void
    {
        $response = new JsonMockResponse(['message' => ['role' => 'assistant', 'content' => "  Пояснення.\n"], 'done' => true]);
        $generator = new OllamaTextGenerator(new MockHttpClient($response), 'http://ollama:11434/', 'gemma4:e4b');

        self::assertTrue($generator->isEnabled());
        self::assertSame('Пояснення.', $generator->generate('system', 'user'));

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('http://ollama:11434/api/chat', $response->getRequestUrl());
        $body = json_decode($response->getRequestOptions()['body'], true);
        self::assertSame('gemma4:e4b', $body['model']);
        self::assertFalse($body['stream']);
        self::assertSame([
            ['role' => 'system', 'content' => 'system'],
            ['role' => 'user', 'content' => 'user'],
        ], $body['messages']);
    }

    public function testErrorBecomesProviderException(): void
    {
        $generator = new OllamaTextGenerator(
            new MockHttpClient(new JsonMockResponse(['error' => 'model "x" not found, try pulling it first'], ['http_code' => 404])),
            'http://ollama:11434',
            'x',
        );

        try {
            $generator->generate('system', 'user');
            self::fail('Очікувався ProviderException');
        } catch (ProviderException $e) {
            self::assertSame(404, $e->statusCode);
            self::assertStringContainsString('not found', $e->getMessage());
        }
    }

    public function testUnreachableBecomesProviderException(): void
    {
        $generator = new OllamaTextGenerator(
            new MockHttpClient(new MockResponse('', ['error' => 'Connection refused'])),
            'http://ollama:11434',
            'gemma4:e4b',
        );

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('Ollama недоступна');
        $generator->generate('system', 'user');
    }

    public function testDisabledWithoutUrl(): void
    {
        self::assertFalse((new OllamaTextGenerator(new MockHttpClient(), ' ', 'gemma4:e4b'))->isEnabled());
    }
}
