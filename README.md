https://izhboldin.ru/test_job/public/
99% кода написано cursorAi. Только в пятницу вечером увидел тестовое задание. Ну и писать руками в 2026 когда есть курсор.....
PHP т.к. на хостинге beget это оптимальный результат. 
Запрос обрабатывается долго.... php однопотоковый. Оптимизировать это наверное можно с помощью Rabbit MQ. FRONT руками не трогал 

Mysql 
сервер    andyizvs.beget.tech
логин/бд  andyizvs_job
Пароль    8*AdHP9fP3y0


# Developer Landing API

Backend-API и лендинг разработчика: форма обратной связи, AI-анализ сообщений, email-уведомления, логирование и метрики в MySQL.

Базовый URL на хостинге: `https://izhboldin.ru/test_job/public`

---

## 1. Как запустить проект

### Требования

- PHP **8.1+** (рекомендуется 8.2) с расширениями `pdo_mysql`, `curl`, `mbstring`
- MySQL / MariaDB
- Composer (в репозитории есть `composer.phar`)
- Apache с `mod_rewrite` (DocumentRoot → `public/`)

### Установка зависимостей

```bash
cd /path/to/test_job
/usr/local/bin/php8.2 composer.phar install
```

### Переменные окружения

```bash
cp .env.example .env
```

Заполните `.env`:

| Переменная | Назначение |
|------------|------------|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Подключение к MySQL |
| `AI_PROVIDER` | `local` (по умолчанию) / `openai` / `cursor` |
| `OPENAI_API_KEY` | Нужен при `AI_PROVIDER=openai` |
| `CURSOR_API_KEY`, `CURSOR_API_BASE` | Нужны при `AI_PROVIDER=cursor` |
| `AI_TIMEOUT` | Таймаут AI (для Cursor часто 60–120 с) |
| `OPENAI_MODEL` | Модель OpenAI (по умолчанию `gpt-4o-mini`) |
| `SMTP_*`, `MAIL_FROM`, `MAIL_TO` | Почта (опционально; форма работает и без SMTP) |
| `RATE_LIMIT_MAX`, `RATE_LIMIT_WINDOW` | Лимит запросов с IP (по умолчанию 5 / 3600 с) |
| `CORS_ORIGINS` | Разрешённые Origin (`*` или список через запятую) |
| `APP_URL`, `APP_DEBUG` | Базовый URL и режим отладки |

Без `DB_PASSWORD` лендинг открывается, а `/api/contact` и `/api/metrics` вернут `503`.

### Миграция схемы

```bash
/usr/local/bin/php8.2 bin/migrate.php
```

или:

```bash
mysql -h localhost -u "$DB_USER" -p"$DB_PASSWORD" andyizvs_job < database/schema.sql
```

### Запуск

Укажите DocumentRoot на каталог `public/` (или откройте `/test_job/public/` на shared hosting).

Проверка:

```bash
curl -sS "https://izhboldin.ru/test_job/public/api/health"
```

Готовые примеры curl — в [`curl.md`](curl.md).

---

## 2. Стек технологий

### Backend

| Компонент | Технология |
|-----------|------------|
| Язык | PHP 8.1+ |
| Фреймворк | Slim 4 (`slim/slim`, `slim/psr7`) |
| HTTP-клиент | Guzzle |
| Конфиг | `vlucas/phpdotenv` |
| Почта | PHPMailer |
| БД | MySQL (PDO) |
| Документация API | OpenAPI 3 + Swagger UI |

### Frontend

Статический лендинг в `public/` (`index.html`, CSS/JS).

### AI

| Провайдер | Инструмент | Когда использовать |
|-----------|------------|--------------------|
| `local` | Локальный keyword-классификатор | Бесплатно, по умолчанию |
| `openai` | Chat Completions (`gpt-4o-mini`) | Дешёвый облачный анализ |
| `cursor` | Cursor Cloud Agents API (`/v1/agents`) | Opt-in, дороже и медленнее |

---

## 3. Архитектура

### Структура проекта

```
test_job/
├── bin/migrate.php          # Применение schema.sql
├── config/settings.php      # Конфиг из .env
├── database/schema.sql      # Таблицы MySQL
├── openapi.yaml             # Спецификация API
├── public/                  # Web root
│   ├── index.php            # Точка входа Slim
│   ├── index.html           # Лендинг
│   └── assets/              # CSS / JS
└── src/
    ├── Controllers/         # HTTP-слой
    ├── Services/            # Бизнес-логика (Contact, AI, Mail, Health)
    ├── Repositories/        # PDO / MySQL
    ├── Validators/          # Валидация входных данных
    ├── Middleware/          # CORS, RequestLog, ErrorHandler
    ├── DTO/                 # ContactRequest
    ├── Exceptions/          # HttpException, Validation, RateLimit
    └── Infrastructure/      # Database
```

### Паттерны

- **Layered architecture**: Controllers → Services → Repositories
- **DTO** для входных данных формы (`ContactRequest`)
- **Repository** для изоляции SQL
- **Middleware** для CORS, логирования запросов и единой обработки ошибок
- **Strategy / match** по `AI_PROVIDER` в `AiAnalysisService`
- **Fail-soft**: сбой AI или почты не блокирует сохранение контакта

### Почему такой стек

- **Slim 4** — лёгкий PSR-7 фреймворк без лишнего overhead для небольшого API
- **MySQL** — надёжное хранение контактов, логов, rate limit и агрегатов метрик
- **AI с тремя режимами** — можно работать бесплатно (`local`), дёшево (`openai`) или через Cursor Agents по заданию
- **PHPMailer + SMTP** — стандарт для shared hosting (Beget и аналоги)

Поток запроса:

```
Request → Cors / RequestLog / ErrorHandler
       → Controllers
       → Services (Contact, AI, Mail, Health)
       → Repositories (PDO / MySQL)
```

---

## 4. Реализация API

| Метод | Путь | Описание |
|-------|------|----------|
| `GET` | `/` | Лендинг |
| `POST` | `/api/contact` | Форма обратной связи + AI-анализ |
| `GET` | `/api/health` | Статус БД и AI |
| `GET` | `/api/metrics` | Агрегаты из MySQL |
| `GET` | `/api/docs` | Swagger UI |
| `GET` | `/api/openapi.yaml` | OpenAPI-спека |

Интерактивная документация: [`/api/docs`](https://izhboldin.ru/test_job/public/api/docs).

### `POST /api/contact`

**Запрос:**

```bash
curl -sS -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Иван Петров",
    "phone": "+7(951)1234567",
    "email": "ivan@example.com",
    "comment": "Хотим обсудить backend-проект на PHP"
  }'
```

**Ответ `200`:**

```json
{
  "message": "Contact request accepted",
  "id": 1,
  "ai": {
    "sentiment": "positive",
    "category": "collaboration",
    "suggestedReply": "Здравствуйте, Иван Петров! ..."
  },
  "aiAvailable": true,
  "emailSent": true
}
```

`aiAvailable: false` — сработал fallback (удалённый AI недоступен / не распарсился ответ).

### `GET /api/health`

```json
{
  "status": "ok",
  "database": { "ok": true },
  "ai": {
    "provider": "local",
    "configured": true,
    "reachable": true
  },
  "time": "2026-07-18T00:00:00+00:00"
}
```

При недоступной БД — `503` и `"status": "degraded"`.

### `GET /api/metrics`

```json
{
  "contactsTotal": 10,
  "aiFallbackCount": 2,
  "emailFailedCount": 1,
  "byCategory": { "collaboration": 4, "question": 3, "other": 3 },
  "bySentiment": { "positive": 5, "neutral": 4, "negative": 1 },
  "requestsToday": 42,
  "errorsToday": 0
}
```

### Валидация (`ContactValidator`)

| Поле | Правила |
|------|---------|
| `name` | обязательно, 2–120 символов |
| `phone` | формат `+7(XXX)XXXXXXX` |
| `email` | валидный email, ≤ 190 символов |
| `comment` | обязательно, 5–5000 символов |

Ошибка валидации — `422`:

```json
{
  "error": "validation_error",
  "message": "Validation failed",
  "details": {
    "phone": "Введите телефон в формате +7(951)1234567."
  }
}
```

### Обработка ошибок

Единый `ErrorHandler` возвращает JSON:

| HTTP | `error` | Когда |
|------|---------|--------|
| `422` | `validation_error` | Невалидные поля |
| `429` | `rate_limit_exceeded` | Превышен лимит с IP |
| `404` | `not_found` | Неизвестный маршрут |
| `503` | `database_unavailable` | Нет подключения к БД |
| `500` | `internal_error` | Непредвиденная ошибка (пишется в `error_logs`) |

При `APP_DEBUG=true` в ответ `500` добавляется блок `debug`.

---

## 5. AI-интеграция

### Инструменты и назначение

Анализ комментария формы: **sentiment**, **category**, **suggestedReply**.

Категории: `job_offer` | `collaboration` | `question` | `spam` | `other`  
Sentiment: `positive` | `neutral` | `negative`

1. **`local`** — keyword-классификатор на PHP (бесплатно, всегда доступен).
2. **`openai`** — один запрос к Chat Completions, ответ только JSON.
3. **`cursor`** — создание Cloud Agent → poll run → разбор JSON из `result`.

### Fallback

Цепочка отказоустойчивости:

1. При исключении удалённого провайдера → переход на **`analyzeLocal`**.
2. При ошибке HTTP / пустом ключе / невалидном JSON → **`fallback()`**:
   - `sentiment: neutral`, `category: other`
   - стандартный вежливый `suggestedReply`
   - `available: false`
3. Контакт и письмо (если SMTP настроен) сохраняются/отправляются **независимо** от AI.
4. Причины fallback пишутся в `error_logs` с уровнем `warning`.

### Промпты (runtime)

**OpenAI** (`AiAnalysisService::analyzeOpenAi`):

```
System: You are a cheap lightweight classifier. Reply with JSON only.

User: Analyze this contact form message. Return ONLY JSON:
{"sentiment":"positive|neutral|negative","category":"job_offer|collaboration|question|spam|other","suggestedReply":"short polite Russian reply"}
Name: {name}
Comment: {comment}
```

**Cursor Agents** (`createCursorAgent`):

```
Return ONLY valid JSON (no markdown):
{"sentiment":"positive|neutral|negative","category":"job_offer|collaboration|question|spam|other","suggestedReply":"short polite reply in Russian"}
Name: {name}
Comment: {comment}
```

Модель Cursor выбирается из `GET /v1/models` (предпочтение: `composer-2.5`, иначе `default`).

---

## 6. Что сделано с помощью AI

Проект разрабатывался в **Cursor** (чат-агент + правки кода). AI использовался как основной помощник по реализации, а не только как runtime-провайдер анализа формы.

### Что генерировалось / собиралось с AI

- Каркас Slim 4: маршруты, middleware, DI «вручную» в `public/index.php`
- Слой Services / Repositories / Validators / Exceptions
- `AiAnalysisService` (local + OpenAI + Cursor Agents, poll, parse JSON)
- Схема MySQL, миграция, метрики
- OpenAPI + Swagger UI, примеры в `curl.md`
- Статический лендинг и JS отправки формы
- README и конфиг `.env.example`

### Типичные промпты при разработке

Примеры формулировок задач агенту:

- «Собери PHP Slim 4 API для формы контакта с валидацией, rate limit и MySQL»
- «Добавь AI-анализ сообщения: sentiment, category, suggestedReply; fallback если API недоступен»
- «Интегрируй Cursor Cloud Agents API как один из AI_PROVIDER»
- «Сделай health/metrics эндпоинты и OpenAPI-спеку»
- «Почини формат телефона и CORS / basePath на shared hosting»

### Что правилось вручную / по итерациям

- Формат телефона строго `+7(XXX)XXXXXXX` (и фронт, и валидатор)
- `basePath` Slim под подкаталог `/test_job/public`
- Таймауты и выбор модели Cursor (`composer-2.5` / `default`) после реальных ответов API
- Поведение при отсутствии БД (лендинг жив, API → `503`)
- Детали SMTP под Beget и флаги `emailSent` / `aiAvailable` в ответе
- Уточнение OpenAPI и набора curl-примеров под фактические коды ответов

---

## 7. Хранение данных

Всё персистентное хранение — в MySQL (`DB_NAME`, по умолчанию `andyizvs_job`). Схема: [`database/schema.sql`](database/schema.sql).

### Логи

| Таблица | Что хранит | Кто пишет |
|---------|------------|-----------|
| `request_logs` | method, path, ip, status_code, duration_ms | `RequestLogMiddleware` |
| `error_logs` | level, message, context (JSON) | `ErrorHandler`, AI fallback, сбои почты |

Если MySQL ещё не подключён, для error-логов используется временный SQLite in-memory (только на время процесса).

### Rate limiting

- Таблица `rate_limits`: `ip` (PK), `window_start`, `hits`
- Логика в `RateLimitRepository::hitOrFail` — транзакция + `SELECT … FOR UPDATE`
- Лимит: `RATE_LIMIT_MAX` запросов за `RATE_LIMIT_WINDOW` секунд на IP
- По умолчанию: **5 запросов / час**
- Превышение → HTTP `429` (`rate_limit_exceeded`)
- Счётчик сбрасывается при истечении окна

### Статистика

Отдельной «таблицы статистики» нет — метрики считаются на лету в `MetricsRepository` из:

- `contacts` — всего, по category/sentiment, доля AI-fallback и неуспешной почты
- `request_logs` — `requestsToday`
- `error_logs` — `errorsToday`

Эндпоинт: `GET /api/metrics`.

Контакты с результатами AI сохраняются в `contacts` (`sentiment`, `category`, `suggested_reply`, `ai_available`, `email_sent`, `ip`).

---

## Полезные ссылки

- OpenAPI: [`openapi.yaml`](openapi.yaml)
- Примеры curl: [`curl.md`](curl.md)
- Swagger UI: `/api/docs`
- Health: `/api/health`
)
