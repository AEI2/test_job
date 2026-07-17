<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\HealthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class HealthController
{
    public function __construct(private readonly HealthService $health)
    {
    }

    public function health(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $payload = $this->health->check();
        $status = ($payload['status'] ?? '') === 'ok' ? 200 : 503;
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($status);
    }

    public function metrics(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $payload = $this->health->metrics();
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
