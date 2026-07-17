# 1. Health
curl -sS -i "https://izhboldin.ru/test_job/public/api/health"

# 2. Metrics
curl -sS -i "https://izhboldin.ru/test_job/public/api/metrics"

# 3. OpenAPI spec
curl -sS -i "https://izhboldin.ru/test_job/public/api/openapi.yaml"

# 4. Swagger UI (docs)
curl -sS -i "https://izhboldin.ru/test_job/public/api/docs"

# 5. Contact — валидный запрос (ожидание 200)
curl -sS -i -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -H "Origin: https://izhboldin.ru" \
  -d '{
    "name": "Иван Петров",
    "phone": "+7(951)1234567",
    "email": "ivan@example.com",
    "comment": "Хотим обсудить backend-проект на PHP"
  }'

# 6. Contact — неверный телефон (ожидание 422)
curl -sS -i -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Иван",
    "phone": "+7 900 111-22-33",
    "email": "ivan@example.com",
    "comment": "Тестовый комментарий"
  }'

# 7. Contact — пустое тело / отсутствуют поля (ожидание 422)
curl -sS -i -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -d '{}'

# 8. Contact — короткое имя и комментарий (ожидание 422)
curl -sS -i -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "А",
    "phone": "+7(999)0001122",
    "email": "a@b.co",
    "comment": "ok"
  }'

# 9. Contact — невалидный email (ожидание 422)
curl -sS -i -X POST "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Мария",
    "phone": "+7(912)3456789",
    "email": "not-an-email",
    "comment": "Нужна консультация по API"
  }'

# 10. CORS preflight OPTIONS
curl -sS -i -X OPTIONS "https://izhboldin.ru/test_job/public/api/contact" \
  -H "Origin: https://izhboldin.ru" \
  -H "Access-Control-Request-Method: POST" \
  -H "Access-Control-Request-Headers: Content-Type"