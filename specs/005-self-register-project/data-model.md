# Data Model: Self-registration of a project from the assistant

Хранение не меняется (research.md §Схема хранения). Ниже — что регистрация пишет в уже существующие
таблицы и какие объекты появляются в коде.

## Записи, которые создаёт регистрация

| Таблица | Поля | Значение |
|---|---|---|
| `projects` | `key` | `ProjectKey::fromOrigin(origin)`, уникален (`utf8mb4_bin`) |
| | `repo_url` | `origin` как прислан, после trim |
| | `name` | `name` или последний сегмент ключа |
| | `description` | `description` или `null` |
| | `is_active` | `true` |
| | `created_by` | вызвавший пользователь |
| `project_key_type` | на каждый элемент `types` | `seed_sequence` из запроса, `last_sequence = 0`, `is_enabled = true` |

Повтор (FR-008) не пишет ни в одну таблицу.

## Инварианты

- Проект и его пары появляются в одной транзакции (FR-004); отказ любой пары откатывает проект.
- Следующий номер пары — `max(seed_sequence, last_sequence) + 1` (`ProjectKeyType::nextSequence()`),
  то есть `seed + 1` сразу после регистрации (FR-005).
- Один ключ — один проект: гонку держит уникальный индекс `projects.key` (FR-009).

## Объекты кода

- **`ProjectRegistration`** (`app/Domain/Project/`) — `resolution: ProjectResolution`, `isNew: bool`.
- **`RegisterProject`** (`app/Actions/Registry/`) — `__invoke(User $actor, string $origin, ?string $name,
  ?string $description, list<array{code: string, seed_sequence: int}> $types): ProjectRegistration`.

## След изменений

Новая регистрация пишет две записи `registry change`, обе после commit (research.md R5):
`operation: create` на проект и `operation: set_key_types` с парами. Поля `admin_id` и `admin_email`
несут вызвавшего пользователя, имена полей прежние (FR-012). Повтор следа не пишет.
