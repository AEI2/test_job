<?php

declare(strict_types=1);

use App\Controllers\ContactController;
use App\Controllers\HealthController;
use App\Exceptions\HttpException;
use App\Infrastructure\Database;
use App\Middleware\CorsMiddleware;
use App\Middleware\ErrorHandler;
use App\Middleware\RequestLogMiddleware;
use App\Repositories\ContactRepository;
use App\Repositories\ErrorLogRepository;
use App\Repositories\MetricsRepository;
use App\Repositories\RateLimitRepository;
use App\Repositories\RequestLogRepository;
use App\Services\AiAnalysisService;
use App\Services\ContactService;
use App\Services\HealthService;
use App\Services\MailService;
use App\Validators\ContactValidator;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$settings = require dirname(__DIR__) . '/config/settings.php';

$pdo = null;
$dbError = null;
try {
    $pdo = Database::connection($settings['db']);
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$fallbackPdo = new PDO('sqlite::memory:');
$fallbackPdo->exec(
    'CREATE TABLE IF NOT EXISTS error_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        level TEXT NOT NULL,
        message TEXT NOT NULL,
        context TEXT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )'
);

$errorLogs = new ErrorLogRepository($pdo ?? $fallbackPdo);
$http = new Client();
$aiCfg = $settings['ai'];
$ai = new AiAnalysisService(
    $http,
    (string) $aiCfg['provider'],
    (string) $aiCfg['cursor_api_key'],
    (string) $aiCfg['cursor_base_url'],
    (string) $aiCfg['openai_api_key'],
    (string) $aiCfg['openai_base_url'],
    (string) $aiCfg['openai_model'],
    (int) $aiCfg['timeout'],
    $errorLogs
);
$mail = new MailService($settings['mail'], $errorLogs);

$app = AppFactory::create();

$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($basePath !== '' && $basePath !== '/') {
    $app->setBasePath($basePath);
}

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

$errorMiddleware = $app->addErrorMiddleware((bool) $settings['app']['debug'], true, true);
$errorMiddleware->setDefaultErrorHandler(new ErrorHandler($errorLogs, (bool) $settings['app']['debug']));

if ($pdo instanceof PDO) {
    $app->add(new RequestLogMiddleware(new RequestLogRepository($pdo)));
}
$app->add(new CorsMiddleware($settings['cors']['origins']));

$requireDb = static function () use ($pdo, $dbError): PDO {
    if (!$pdo instanceof PDO) {
        throw new HttpException(
            'Database unavailable. Set DB_* in .env and run: php bin/migrate.php. Detail: ' . ($dbError ?? 'unknown'),
            503,
            [],
            'database_unavailable'
        );
    }

    return $pdo;
};

$app->get('/', static function (Request $request, Response $response): Response {
    $html = file_get_contents(__DIR__ . '/index.html');
    $response->getBody()->write($html === false ? 'Landing missing' : $html);

    return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
});

$app->post('/api/contact', static function (Request $request, Response $response) use ($requireDb, $ai, $mail, $settings): Response {
    $db = $requireDb();
    $controller = new ContactController(new ContactService(
        new ContactValidator(),
        new RateLimitRepository($db, $settings['rate_limit']['max'], $settings['rate_limit']['window']),
        $ai,
        $mail,
        new ContactRepository($db)
    ));

    return $controller($request, $response);
});

$app->get('/api/health', static function (Request $request, Response $response) use ($requireDb, $settings, $ai, $pdo, $dbError): Response {
    if ($pdo instanceof PDO) {
        $controller = new HealthController(new HealthService(
            $settings['db'],
            $ai,
            new MetricsRepository($pdo)
        ));

        return $controller->health($request, $response);
    }

    $payload = [
        'status' => 'degraded',
        'database' => [
            'ok' => false,
            'error' => $dbError ?? 'Not connected. Fill DB_PASSWORD in .env and run bin/migrate.php',
        ],
        'ai' => [
            'provider' => $ai->provider(),
            'configured' => $ai->isConfigured(),
            'reachable' => $ai->ping(),
        ],
        'time' => gmdate('c'),
    ];
    $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

    return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
});

$app->get('/api/metrics', static function (Request $request, Response $response) use ($requireDb, $settings, $ai): Response {
    $db = $requireDb();
    $controller = new HealthController(new HealthService(
        $settings['db'],
        $ai,
        new MetricsRepository($db)
    ));

    return $controller->metrics($request, $response);
});

$app->get('/api/docs', static function (Request $request, Response $response): Response {
    $html = <<<'HTML'
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title>API Docs</title>
  <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
</head>
<body>
<div id="swagger-ui"></div>
<script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
<script>
  window.ui = SwaggerUIBundle({
    url: '../openapi.yaml',
    dom_id: '#swagger-ui'
  });
</script>
</body>
</html>
HTML;
    $response->getBody()->write($html);

    return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
});

$serveOpenApi = static function (Request $request, Response $response): Response {
    $yaml = file_get_contents(dirname(__DIR__) . '/openapi.yaml');
    $response->getBody()->write($yaml === false ? '' : $yaml);

    return $response->withHeader('Content-Type', 'application/yaml');
};

$app->get('/api/openapi.yaml', $serveOpenApi);
$app->get('/openapi.yaml', $serveOpenApi);

$app->run();
