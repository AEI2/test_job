<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\RequestLogRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final class RequestLogMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly RequestLogRepository $logs)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $started = microtime(true);
        $response = $handler->handle($request);
        $durationMs = (int) round((microtime(true) - $started) * 1000);

        try {
            $server = $request->getServerParams();
            $ip = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? $server['REMOTE_ADDR'] ?? '');
            if (str_contains($ip, ',')) {
                $ip = trim(explode(',', $ip)[0]);
            }

            $this->logs->log(
                $request->getMethod(),
                $request->getUri()->getPath(),
                $ip !== '' ? $ip : null,
                $response->getStatusCode(),
                $durationMs
            );
        } catch (Throwable) {
            // Logging must not break responses.
        }

        return $response;
    }
}
