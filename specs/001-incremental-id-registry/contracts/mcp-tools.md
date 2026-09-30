# MCP Contract: get-id

**Date**: 2026-09-20 | **Plan**: [plan.md](./plan.md) | **REST-аналог**: [rest-api.yaml](./rest-api.yaml)

Сервер регистрируется как обычный маршрут Laravel и авторизуется тем же токеном, что REST:

```php
// routes/api.php
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', GetIdServer::class)->middleware(['auth:sanctum', 'throttle:getid']);
```

`getid` — именованный limiter, общий с REST и ключуемый по идентификатору токена, а не
пользователя: порог FR-020a считается на токен, и два независимых лимита по 60 на двух группах
дали бы 120.

Подключение на стороне клиента:

```bash
claude mcp add --scope user --transport http get-id https://id.x3mal.com/mcp \
  --header "Authorization: Bearer <token>"
```

`--scope user` — сервер виден во всех проектах клиента, а не только в текущем (умолчание
`local`). Сессия, уже запущенная в момент подключения, сервер сама не подхватывает —
`/reload-plugins` или перезапуск сессии.

Инструментов четыре, и они отображаются на REST один к одному. Домен общий: tool вызывает тот же
`SequenceIssuer` или `RegisterProject`, что и контроллер, поэтому FR-024 («результат через MCP
совпадает с результатом через REST») выполняется по построению, а не проверкой равенства двух
реализаций.

## Сквозное ограничение: сервер не видит локальный git

MCP-сервер удалённый. У него нет доступа ни к рабочей копии, ни к `.git`, ни к конфигурации
клиента. Адрес origin читает **клиент** командой `git remote get-url origin` и передаёт строкой.

Это сказано в `description` каждого инструмента, который принимает `origin` или `project_key`
(FR-023). Без этого ассистент начинает угадывать ключ проекта по имени каталога — и угадывает
правдоподобно и неверно.

## resolve_project

**Описание для модели**: «Derive the get-id project key from a git repository's origin URL and
find out whether the project is registered. Call this first, before requesting a number. Get the
URL on your side: `git remote get-url origin` — the server has no access to your repository.»

**Входная схема**:

```php
public function schema(JsonSchema $schema): array
{
    return [
        'origin' => $schema->string()
            ->description('The output of `git remote get-url origin`, as is. SSH and HTTPS forms are accepted.')
            ->required(),
    ];
}
```

**Выход** (`Response::structured`: тот же JSON текстом плюс `structuredContent`; `Response::json` в `laravel/mcp` 1.0 помечен `@internal`):

```json
{
  "project_key": "gitlab.cas.ai/team/backend",
  "registered": true,
  "active": true,
  "name": "Backend",
  "types": [
    { "code": "ADR", "name": "Architecture Decision Record", "next_number": 13 },
    { "code": "spec", "name": "Specification", "next_number": 4 }
  ],
  "hint": null
}
```

Незарегистрированный проект — не ошибка инструмента, а штатный ответ: `registered: false`, пустой
`types` и `hint`, который называет `register_project` (spec 005). `Response::error` возвращается только когда адрес вообще не
разбирается как адрес репозитория.

**REST-аналог**: `GET /v1/projects/resolve`.

## register_project

Добавлен spec 005. Описание для модели, схема и выход —
[specs/005-self-register-project/contracts/mcp-register-project.md](../../005-self-register-project/contracts/mcp-register-project.md).

**REST-аналог**: `POST /v1/projects/register`.

## next_id

**Описание для модели**: «Get the next free number for a document in a get-id project.
Idempotent: a repeated call with the same name returns the same number and `is_new: false`, so it
is safe to retry after a failure. Take `project_key` from the `resolve_project` answer, do not
build it yourself. The service issues only the number, the answer has no document name: the
repository builds the name. The number is zero-padded to three digits: 43 →
`docs/adr/adr-043-<slug>.md`, `specs/043-<slug>/`; a number of 1000 or more is written in full.
For Spec Kit pass the number explicitly (`create-new-feature.sh --number 43`) and stop if the
created directory does not start with that three-digit number.»

Правило трёх цифр — конвенция репозиториев команды, сервис его не применяет
([spec 004](../../004-index-only-numbers/spec.md), FR-004). Шаг 3 instructions сервера повторяет его.

**Входная схема**:

```php
public function schema(JsonSchema $schema): array
{
    return [
        'project_key' => $schema->string()
            ->description('The project key from resolve_project. Do not guess it from the directory name.')
            ->required(),
        'type' => $schema->string()
            ->description('Code of a key type enabled in the project: ADR, spec, etc. The list is in the resolve_project answer.')
            ->required(),
        'name' => $schema->string()
            ->description('The document name, for example add-oauth-auth. Case and the kind of separator do not matter.')
            ->required(),
    ];
}
```

**Выход**:

```json
{
  "project_key": "gitlab.cas.ai/team/backend",
  "type": "ADR",
  "name": "add-oauth-auth",
  "sequence_number": 12,
  "is_new": true,
  "created_at": "2026-09-20T14:30:00Z"
}
```

`Response::error` — когда проект не зарегистрирован, выведен из обращения или тип в нём не
включён либо погашен. Текст начинается с кода причины из REST-контракта, затем называет
нормализованный ключ и следующий шаг:

```text
project_not_registered: Project "gitlab.cas.ai/team/sandbox" is not registered. Register it: the register_project MCP tool or POST /api/v1/projects/register.
```

Код в начале — ради FR-024: причина отказа та же, что `error.code` в REST, и клиент, который
разбирает ответ программно, опирается на неё, а не на формулировку. Остальной текст адресован
модели и через неё человеку, поэтому он говорит, что делать, а не только что произошло.

Чужой приватный проект — отказ `project_private` у всех четырёх инструментов
([spec 006](../../006-private-projects/contracts/private-project.md)).

Аргументы проверяет FormRequest REST-аналога, поэтому аргумент вне схемы (`additionalProperties:
false` в `rest-api.yaml`) — `Response::error` с тем же текстом, что `message` ответа 422 у REST.

**REST-аналог**: `POST /v1/sequence/next`.

## list_identifiers

**Описание для модели**: «List the numbers already issued in a project for a key type, newest
first. Use it to check whether a document with this name was created before.»

**Входная схема**:

```php
public function schema(JsonSchema $schema): array
{
    return [
        'project_key' => $schema->string()
            ->description('The project key from resolve_project.')
            ->required(),
        'type' => $schema->string()
            ->description('Key type code.')
            ->required(),
    ];
}
```

**Выход**:

```json
{
  "project_key": "gitlab.cas.ai/team/backend",
  "type": "ADR",
  "items": [
    { "sequence_number": 2, "name": "add-docker-support", "created_at": "2026-09-19T14:30:00Z" },
    { "sequence_number": 1, "name": "init-project", "created_at": "2026-09-18T10:00:00Z" }
  ]
}
```

**REST-аналог**: `GET /v1/sequence/list`.

## Что в MCP-поверхности намеренно отсутствует

Операции справочника, кроме регистрации проекта, — заведение типа, включение типа и смена seed в
зарегистрированном проекте, гашение, снятие номера — через MCP не публикуются: они остаются решением
администратора, который работает через веб-интерфейс или REST
([ADR-005](../../../docs/adr/adr-005-open-project-self-registration.md), заменил ADR-002).

## Тестирование

- Каждый tool проверяется тестом `laravel/mcp` на схему и на успешный вызов.
- Для каждой пары «tool ↔ endpoint» — тест, сверяющий результаты на одних и тех же входных данных
  (FR-024).
- Отдельный тест: вызов без заголовка авторизации отвергается на уровне маршрута, до инструмента.
