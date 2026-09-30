# Contract: private project

Дополняет `specs/001-incremental-id-registry/contracts/rest-api.yaml` и `mcp-tools.md`; на реализации
код `project_private` вносится в оба.

## Отказ `project_private`

Операции: `GET /api/v1/projects/resolve`, `POST /api/v1/projects/register`,
`POST /api/v1/sequence/next`, `GET /api/v1/sequence/list` и инструменты `resolve_project`,
`register_project`, `next_id`, `list_identifiers` — когда проект приватен и токен принадлежит не его
создателю.

REST, HTTP 422:

```json
{
  "message": "Project \"github.com/acme/secret\" is private: only its owner can use it. Stop and ask the project owner; do not register the project and do not number the document yourself.",
  "error": { "code": "project_private", "project_key": "github.com/acme/secret" }
}
```

MCP, `isError: true`:

```text
project_private: Project "github.com/acme/secret" is private: only its owner can use it. Stop and ask the project owner; do not register the project and do not number the document yourself.
```

В отказе нет имени проекта, типов, номеров и сведений о создателе. Состояние не меняется.

Проверка видимости идёт сразу после разбора origin и раньше остальных проверок, поэтому чужой токен
не различает приватный проект действующий и погашенный.

## Административные маршруты

Для чужого приватного проекта — 404, тот же ответ, что для несуществующего id:

| Поверхность | Маршруты |
|---|---|
| REST admin | `PATCH /api/v1/admin/projects/{project}`, `PUT /api/v1/admin/projects/{project}/key-types` |
| Веб-консоль | `GET /admin/projects/{project}`, `PATCH /admin/projects/{project}`, `PUT /admin/projects/{project}/key-types`, `DELETE /admin/projects/{project}/identifiers/{identifier}` |

`GET /api/v1/admin/projects` и `GET /admin/projects` чужих приватных проектов не содержат.
`GET /admin/logs` не содержит записей о них.

REST не принимает и не возвращает `is_private`: поле в теле — ошибка неизвестного поля, как для любого
другого.

## Веб-консоль

| Форма | Поле | Правило |
|---|---|---|
| `POST /admin/projects` | `is_private` | `sometimes`, boolean |
| `PATCH /admin/projects/{project}` | `is_private` | `sometimes`, boolean; запрещено, если пользователь не создатель — ошибка под полем `is_private` |

## Служебная команда

```text
project:make-public {key : project key or repository origin} {admin : email of the administrator the change is traced to}
```

Код возврата 0 — проект публичен (в том числе если уже был публичным); 1 — проект или администратор не
найдены.
