<?php

declare(strict_types=1);

namespace App\Controllers;

use App\DTO\ContactRequest;
use App\Services\ContactService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ContactController
{
    public function __construct(private readonly ContactService $service)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $server = $request->getServerParams();
        $ip = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? $server['REMOTE_ADDR'] ?? '');
        if (str_contains($ip, ',')) {
            $ip = trim(explode(',', $ip)[0]);
        }

        $result = $this->service->submit(ContactRequest::fromArray($data, $ip));
        $response->getBody()->write((string) json_encode($result, JSON_UNESCAPED_UNICODE));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
