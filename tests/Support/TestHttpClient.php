<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Support;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class TestHttpClient implements ClientInterface
{
    public array $requests = [];

    private array $responses = [];

    public function queueJson(array $payload, int $status = 200): void
    {
        $this->responses[] = new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    public function queueResponse(int $status = 200): void
    {
        $this->responses[] = new Response($status);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses);

        if (! $response instanceof ResponseInterface) {
            throw new RuntimeException('No queued HTTP response.');
        }

        return $response;
    }

    public function lastFormBody(): array
    {
        $request = end($this->requests);
        Assert::assertInstanceOf(RequestInterface::class, $request);
        parse_str((string) $request->getBody(), $body);

        return $body;
    }
}
