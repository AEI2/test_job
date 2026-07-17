<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Exceptions\HttpException;
use App\Repositories\ErrorLogRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Response;
use Throwable;

final class ErrorHandler
{
    public function __construct(
        private readonly ErrorLogRepository $errorLogs,
        private readonly bool $debug
    ) {
    }

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails
    ): ResponseInterface {
        $status = 500;
        $error = 'internal_error';
        $message = 'Internal server error';
        $details = [];

        if ($exception instanceof HttpException) {
            $status = $exception->getStatusCode();
            $error = $exception->getErrorCode();
            $message = $exception->getMessage();
            $details = $exception->getDetails();
        } elseif ($exception instanceof HttpNotFoundException) {
            $status = 404;
            $error = 'not_found';
            $message = 'Resource not found';
        } else {
            $this->errorLogs->log('error', $exception->getMessage(), [
                'class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'path' => $request->getUri()->getPath(),
            ]);
        }

        if ($status >= 500 && !($exception instanceof HttpException)) {
            // already logged
        } elseif ($status >= 500) {
            $this->errorLogs->log('error', $message, ['path' => $request->getUri()->getPath()]);
        }

        $payload = [
            'error' => $error,
            'message' => $message,
        ];

        if ($details !== []) {
            $payload['details'] = $details;
        }

        if ($this->debug && $status >= 500 && !($exception instanceof HttpException)) {
            $payload['debug'] = [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ];
        }

        $response = new Response($status);
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
