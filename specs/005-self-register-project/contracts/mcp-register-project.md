# MCP tool `register_project`

Фрагмент `specs/001-incremental-id-registry/contracts/mcp-tools.md`; на реализации вливается туда,
и «инструментов три» становится «четыре» (FR-016). REST-пара — [register-project.yaml](register-project.yaml).

- Аннотации: `IsIdempotent`; не `IsReadOnly`.
- Аргументы — тело `POST /api/v1/projects/register`, валидируются его FormRequest.
- Результат — `structuredContent` того же состава, что тело ответа REST.
- Отказ — `{code}: {message}` как у остальных tool; ошибка валидации — текст ошибки валидации.

## Description

```text
Register the current repository's project in get-id and enable document types in it. Call it when resolve_project answered registered: false. origin is the output of `git remote get-url origin`, as is. Pass types with ADR and spec; seed_sequence of each is the last number already taken: the maximum over `docs/adr/adr-NNN-*` (for ADR) and `specs/NNN-*` (for spec) in ALL branches, local and origin — `git fetch`, then `git ls-tree -r --name-only` for every branch from `git for-each-ref --format='%(refname)' refs/heads refs/remotes/origin` — not only in the current one; 0 if there are no documents. The next issued number will be seed_sequence + 1. Repeating is safe: a registered project is returned as is with `is_new: false`, the types and numbers sent are ignored — only an administrator can change them.
```

## Schema

| Аргумент | Тип | Обязателен | Описание |
|---|---|---|---|
| `origin` | string | да | The output of `git remote get-url origin`, as is. SSH and HTTPS forms are accepted. |
| `types` | array of `{code: string, seed_sequence: integer ≥ 0}` | да, не пуст | Types to enable in the project, each with the last number taken. Not empty. |
| `name` | string | нет | Project name; defaults to the last segment of the key. |
| `description` | string | нет | Project description. |
