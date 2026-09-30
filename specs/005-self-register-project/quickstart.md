# Quickstart: Self-registration of a project from the assistant

Проверка end-to-end на локальном стеке (`make up`, `make migrate`). Контракт —
[contracts/register-project.yaml](contracts/register-project.yaml).

## Автотесты

```bash
make test        # все четыре suite; готовность — только зелёный прогон
make test-race   # отдельно гонка регистрации одного origin
```

## Вручную, токеном обычного пользователя

Токен — на `/tokens` под учётной записью без роли администратора.

```bash
TOKEN=...; H=(-H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json')

# 1. Регистрация существующего репозитория: ADR до 12, spec до 4 → 201, is_new: true, next_number 13 и 5
curl -s "${H[@]}" localhost:${APP_PORT:-8080}/api/v1/projects/register \
  -d '{"origin":"git@gitlab.cas.ai:team/sandbox.git","types":[{"code":"ADR","seed_sequence":12},{"code":"spec","seed_sequence":4}]}'

# 2. Повтор HTTPS-формой с другими номерами → 200, is_new: false, next_number по-прежнему 13 и 5
curl -s "${H[@]}" localhost:${APP_PORT:-8080}/api/v1/projects/register \
  -d '{"origin":"https://gitlab.cas.ai/team/sandbox.git","types":[{"code":"ADR","seed_sequence":0}]}'

# 3. Выдача → sequence_number 13
curl -s "${H[@]}" localhost:${APP_PORT:-8080}/api/v1/sequence/next \
  -d '{"project_key":"gitlab.cas.ai/team/sandbox","type":"ADR","name":"first-decision"}'

# 4. Без seed_sequence → 422 с ошибкой types.0.seed_sequence, проект не заведён
curl -s "${H[@]}" localhost:${APP_PORT:-8080}/api/v1/projects/register \
  -d '{"origin":"git@gitlab.cas.ai:team/other.git","types":[{"code":"ADR"}]}'
```

Из ассистента — те же шаги через `register_project`, затем `next_id`. В логе приложения после шага 1 —
две записи `registry change` (`create`, `set_key_types`) с id пользователя; после шага 2 — ни одной.
