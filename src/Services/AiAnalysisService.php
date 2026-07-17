<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ErrorLogRepository;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

/**
 * Cheap-by-default AI analysis.
 * - local  — free keyword classifier (default)
 * - openai — gpt-4o-mini chat completions
 * - cursor — Cloud Agents (expensive, opt-in)
 */
final class AiAnalysisService
{
    private const FALLBACK_REPLY = 'Спасибо за обращение! Я получил ваше сообщение и отвечу в ближайшее время.';

    public function __construct(
        private readonly Client $http,
        private readonly string $provider,
        private readonly string $cursorApiKey,
        private readonly string $cursorBaseUrl,
        private readonly string $openaiApiKey,
        private readonly string $openaiBaseUrl,
        private readonly string $openaiModel,
        private readonly int $timeoutSeconds,
        private readonly ErrorLogRepository $errorLogs
    ) {
    }

    /**
     * @return array{
     *   sentiment: string,
     *   category: string,
     *   suggestedReply: string,
     *   available: bool
     * }
     */
    public function analyze(string $name, string $comment): array
    {
        try {
            return match ($this->provider) {
                'openai' => $this->analyzeOpenAi($name, $comment),
                'cursor' => $this->analyzeCursor($name, $comment),
                default => $this->analyzeLocal($name, $comment),
            };
        } catch (Throwable $e) {
            $this->errorLogs->log('warning', 'AI exception, using local: ' . $e->getMessage(), [
                'class' => $e::class,
                'provider' => $this->provider,
            ]);

            return $this->analyzeLocal($name, $comment);
        }
    }

    public function ping(): bool
    {
        return match ($this->provider) {
            'openai' => $this->openaiApiKey !== '' && $this->pingOpenAi(),
            'cursor' => $this->cursorApiKey !== '' && $this->pingCursor(),
            default => true,
        };
    }

    public function isConfigured(): bool
    {
        return match ($this->provider) {
            'openai' => $this->openaiApiKey !== '',
            'cursor' => $this->cursorApiKey !== '',
            default => true,
        };
    }

    public function provider(): string
    {
        return $this->provider;
    }

    /**
     * @return array{sentiment:string,category:string,suggestedReply:string,available:bool}
     */
    private function analyzeLocal(string $name, string $comment): array
    {
        $text = mb_strtolower($name . ' ' . $comment);

        $sentiment = 'neutral';
        $positive = ['спасибо', 'отлично', 'класс', 'круто', 'интерес', 'хочу', 'рад', 'супер', 'пожалуйста'];
        $negative = ['плохо', 'ужас', 'обман', 'жалоб', 'ненавиж', 'кошмар', 'развод', 'негатив'];
        foreach ($positive as $w) {
            if (str_contains($text, $w)) {
                $sentiment = 'positive';
                break;
            }
        }
        foreach ($negative as $w) {
            if (str_contains($text, $w)) {
                $sentiment = 'negative';
                break;
            }
        }

        $category = 'other';
        $map = [
            'job_offer' => ['вакан', 'работ', 'оффер', 'job', 'hire', 'найм', 'зарплат', 'позици'],
            'collaboration' => ['сотрудн', 'партнер', 'партнёр', 'совмест', 'коллаб', 'проект'],
            'question' => ['вопрос', 'как ', 'можно ли', 'подскаж', 'интересует', '?'],
            'spam' => ['кредит', 'казино', 'viagra', 'crypto', 'заработок без'],
        ];
        foreach ($map as $cat => $words) {
            foreach ($words as $w) {
                if (str_contains($text, $w)) {
                    $category = $cat;
                    break 2;
                }
            }
        }

        $safeName = trim($name) !== '' ? trim($name) : 'друг';
        $replies = [
            'job_offer' => "Здравствуйте, {$safeName}! Спасибо за предложение — изучу детали и отвечу в ближайшее время.",
            'collaboration' => "Здравствуйте, {$safeName}! Интересно обсудить сотрудничество. Напишу вам в ответ.",
            'question' => "Здравствуйте, {$safeName}! Спасибо за вопрос — разберу и отвечу отдельно.",
            'spam' => 'Сообщение получено.',
            'other' => "Здравствуйте, {$safeName}! Спасибо за обращение — отвечу в ближайшее время.",
        ];

        return [
            'sentiment' => $sentiment,
            'category' => $category,
            'suggestedReply' => $replies[$category] ?? self::FALLBACK_REPLY,
            'available' => true,
        ];
    }

    /**
     * @return array{sentiment:string,category:string,suggestedReply:string,available:bool}
     */
    private function analyzeOpenAi(string $name, string $comment): array
    {
        if ($this->openaiApiKey === '') {
            return $this->fallback('missing_openai_key');
        }

        $prompt = 'Analyze this contact form message. Return ONLY JSON: '
            . '{"sentiment":"positive|neutral|negative","category":"job_offer|collaboration|question|spam|other","suggestedReply":"short polite Russian reply"}'
            . "\nName: {$name}\nComment: {$comment}";

        $response = $this->http->post(rtrim($this->openaiBaseUrl, '/') . '/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->openaiApiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => [
                'model' => $this->openaiModel,
                'temperature' => 0.2,
                'max_tokens' => 200,
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a cheap lightweight classifier. Reply with JSON only.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ],
            'timeout' => $this->timeoutSeconds,
            'http_errors' => false,
        ]);

        $body = (string) $response->getBody();
        if ($response->getStatusCode() >= 400) {
            return $this->fallback('openai_http_error', ['status' => $response->getStatusCode(), 'body' => $body]);
        }

        $data = json_decode($body, true);
        $text = (string) ($data['choices'][0]['message']['content'] ?? '');
        $parsed = $this->parseJsonResult($text);
        if ($parsed === null) {
            return $this->fallback('unparseable_result', ['result' => $text]);
        }

        return $parsed + ['available' => true];
    }

    /**
     * @return array{sentiment:string,category:string,suggestedReply:string,available:bool}
     */
    private function analyzeCursor(string $name, string $comment): array
    {
        if ($this->cursorApiKey === '') {
            return $this->fallback('missing_cursor_key');
        }

        $created = $this->createCursorAgent($name, $comment);
        $agentId = (string) ($created['agent']['id'] ?? '');
        $runId = (string) ($created['run']['id'] ?? $created['agent']['latestRunId'] ?? '');

        if ($agentId === '' || $runId === '') {
            return $this->fallback('invalid_create_response', ['response' => $created]);
        }

        $resultText = $this->pollRunResult($agentId, $runId);
        $parsed = $this->parseJsonResult($resultText);
        if ($parsed === null) {
            return $this->fallback('unparseable_result', ['result' => $resultText]);
        }

        return $parsed + ['available' => true];
    }

    private function pingOpenAi(): bool
    {
        try {
            $response = $this->http->get(rtrim($this->openaiBaseUrl, '/') . '/models', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->openaiApiKey,
                    'Accept' => 'application/json',
                ],
                'http_errors' => false,
                'timeout' => 8,
            ]);

            return $response->getStatusCode() < 500;
        } catch (GuzzleException) {
            return false;
        }
    }

    private function pingCursor(): bool
    {
        try {
            $response = $this->http->get($this->cursorBaseUrl . '/v1/me', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->cursorApiKey,
                    'Accept' => 'application/json',
                ],
                'http_errors' => false,
                'timeout' => 8,
            ]);

            return $response->getStatusCode() === 200;
        } catch (GuzzleException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function createCursorAgent(string $name, string $comment): array
    {
        $prompt = <<<PROMPT
Return ONLY valid JSON (no markdown):
{"sentiment":"positive|neutral|negative","category":"job_offer|collaboration|question|spam|other","suggestedReply":"short polite reply in Russian"}
Name: {$name}
Comment: {$comment}
PROMPT;

        $availableModels = $this->listCursorModelIds();
        $modelPayload = $this->resolveCursorModel($availableModels);
        $createTimeout = max(30, $this->timeoutSeconds);

        $response = $this->http->post($this->cursorBaseUrl . '/v1/agents', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->cursorApiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => [
                'prompt' => ['text' => $prompt],
                'name' => 'contact-ai-analyze',
                'model' => $modelPayload,
            ],
            'connect_timeout' => 10,
            'timeout' => $createTimeout,
            'http_errors' => false,
        ]);

        $body = (string) $response->getBody();
        $data = json_decode($body, true);

        if ($response->getStatusCode() >= 400 || !is_array($data)) {
            throw new \RuntimeException('Cursor create agent failed: HTTP ' . $response->getStatusCode() . ' ' . $body);
        }

        return $data;
    }

    /**
     * Pick a model ID that this account actually exposes via GET /v1/models.
     * Prefer Composer 2.5 (id only — no unverified params); fall back to Auto.
     *
     * @param list<string> $availableModels
     * @return array{id: string}
     */
    private function resolveCursorModel(array $availableModels): array
    {
        $preferred = ['composer-2.5', 'default'];
        $modelId = 'default';

        if ($availableModels !== []) {
            foreach ($preferred as $candidate) {
                if (in_array($candidate, $availableModels, true)) {
                    $modelId = $candidate;
                    break;
                }
            }
        }

        return ['id' => $modelId];
    }

    /** @return list<string> */
    private function listCursorModelIds(): array
    {
        try {
            $response = $this->http->get($this->cursorBaseUrl . '/v1/models', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->cursorApiKey,
                    'Accept' => 'application/json',
                ],
                'timeout' => 8,
                'http_errors' => false,
            ]);
            $body = (string) $response->getBody();
            $data = json_decode($body, true);

            if (!is_array($data)) {
                return [];
            }

            $rows = $data['items'] ?? $data['models'] ?? (array_is_list($data) ? $data : []);
            if (!is_array($rows)) {
                return [];
            }

            $ids = [];
            foreach ($rows as $m) {
                if (is_string($m)) {
                    $ids[] = $m;
                } elseif (is_array($m) && isset($m['id']) && is_string($m['id'])) {
                    $ids[] = $m['id'];
                }
            }

            return $ids;
        } catch (Throwable) {
            return [];
        }
    }

    private function pollRunResult(string $agentId, string $runId): string
    {
        $deadline = microtime(true) + $this->timeoutSeconds;
        $url = sprintf('%s/v1/agents/%s/runs/%s', $this->cursorBaseUrl, rawurlencode($agentId), rawurlencode($runId));

        while (microtime(true) < $deadline) {
            $response = $this->http->get($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->cursorApiKey,
                    'Accept' => 'application/json',
                ],
                'timeout' => 8,
                'http_errors' => false,
            ]);

            $data = json_decode((string) $response->getBody(), true);
            if (!is_array($data)) {
                usleep(800000);
                continue;
            }

            $status = strtoupper((string) ($data['status'] ?? ''));
            if (in_array($status, ['FINISHED', 'COMPLETED', 'SUCCESS'], true)) {
                return (string) ($data['result'] ?? '');
            }
            if (in_array($status, ['ERROR', 'CANCELLED', 'EXPIRED', 'FAILED'], true)) {
                throw new \RuntimeException('Cursor run ended with status ' . $status);
            }

            usleep(1000000);
        }

        throw new \RuntimeException('Cursor AI timeout after ' . $this->timeoutSeconds . 's');
    }

    /**
     * @return array{sentiment:string,category:string,suggestedReply:string}|null
     */
    private function parseJsonResult(string $text): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        if (preg_match('/\{.*\}/s', $text, $m) === 1) {
            $text = $m[0];
        }

        $data = json_decode($text, true);
        if (!is_array($data)) {
            return null;
        }

        $sentiment = strtolower((string) ($data['sentiment'] ?? 'neutral'));
        $category = strtolower((string) ($data['category'] ?? 'other'));
        $reply = trim((string) ($data['suggestedReply'] ?? $data['suggested_reply'] ?? ''));

        $allowedSentiment = ['positive', 'neutral', 'negative'];
        $allowedCategory = ['job_offer', 'collaboration', 'question', 'spam', 'other'];

        if (!in_array($sentiment, $allowedSentiment, true)) {
            $sentiment = 'neutral';
        }
        if (!in_array($category, $allowedCategory, true)) {
            $category = 'other';
        }
        if ($reply === '') {
            $reply = self::FALLBACK_REPLY;
        }

        return [
            'sentiment' => $sentiment,
            'category' => $category,
            'suggestedReply' => $reply,
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array{sentiment:string,category:string,suggestedReply:string,available:bool}
     */
    private function fallback(string $reason, array $context = []): array
    {
        $this->errorLogs->log('warning', 'AI fallback: ' . $reason, $context);

        return [
            'sentiment' => 'neutral',
            'category' => 'other',
            'suggestedReply' => self::FALLBACK_REPLY,
            'available' => false,
        ];
    }
}
