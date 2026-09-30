# Implementation Plan: Private projects

**Branch**: `006-private-projects` | **Date**: 2026-09-30 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/006-private-projects/spec.md`

## Summary

Проект получает признак `is_private`. Правило «проект публичен или пользователь — его создатель»
живёт в одном scope модели и применяется в трёх местах: привязка `{project}` административных
маршрутов (404), доменный поиск проекта для поверхностей токена (отказ `project_private`), выборка
журнала обращений. Переключатель есть только в веб-консоли и только у создателя. Решения и
отвергнутые варианты — [research.md](research.md).

## Technical Context

**Language/Version**: PHP 8.3 (платформа закреплена в `composer.json`)

**Primary Dependencies**: Laravel 13, `laravel/sanctum`, `laravel/mcp`

**Storage**: MySQL 8 / MariaDB; две новые миграции, исходные не правятся

**Testing**: Pest в контейнере `app`, `make test`, четыре suite

**Target Platform**: LAMP-хост, production `id.x3mal.com`

**Project Type**: web-service (REST + MCP + веб-консоль на Blade)

**Performance Goals**: один дополнительный запрос на обращение к API — определение проекта записи
журнала в `terminate()`, после ответа

**Constraints**: в production-базе есть данные: старые строки журнала получают проект в миграции;
`identifiers` не затрагивается

**Scale/Scope**: десятки проектов, журнал в пределах `getid.api_log_retention_days`

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Принцип | Вердикт | Основание |
|---|---|---|
| I. Идемпотентность выдачи | **сужается** | FR-014: повтор чужим токеном в приватном проекте отвечает `project_private`. Номер не создаётся второй раз и не отнимается — гарантия «один номер на тему» цела. Поправка конституции и ADR входят в задачи. |
| II. Номер не переиспользуется | pass | `identifiers` не читается иначе и не пишется (FR-013) |
| III. Реестр пополняется явным действием | pass | регистрация по-прежнему явная; чужой приватный проект по факту обращения не меняется (FR-009) |
| IV. Framework-native | pass | scope модели, `Route::bind`, Policy, FormRequest с `Rule::prohibitedIf`, миграция |
| V. Параллельный тест | pass | выдача и блокировка не меняются; проверка видимости стоит до них |
| VI. Один слой домена | pass | проверку держит `ProjectDirectory`, REST и MCP передают читателя и своей проверки не имеют |
| VII. Тесты в Docker | pass | готовность — зелёный `make test` |

Повторная проверка после Phase 1: состав вердиктов не изменился.

## Project Structure

### Documentation (this feature)

```text
specs/006-private-projects/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   └── private-project.md
├── checklists/
└── tasks.md             # /speckit-tasks
```

### Source Code (repository root)

```text
app/
├── Actions/Registry/        # CreateProject, UpdateProject: is_private + привязка старых строк журнала
├── Console/Commands/        # MakeProjectPublicCommand (новый)
├── Domain/Project/          # ProjectDirectory (новый), ProjectResolver
├── Domain/Sequence/         # SequenceIssuer; Exceptions/PrivateProject (новый)
├── Http/
│   ├── Controllers/         # Api/*, Web/Admin/{Project,ApiLog}Controller
│   ├── Middleware/          # LogApiRequest
│   └── Requests/Web/Admin/  # Store/UpdateProjectRequest
├── Logging/                 # ApiLogAttribution (новый)
├── Mcp/                     # Tools/*, Servers/GetIdServer
├── Models/                  # Project, ApiLog
├── Policies/                # ProjectPolicy::setPrivacy
├── Providers/               # AppServiceProvider: Route::bind('project')
└── Queries/                 # ApiLogQuery
database/migrations/         # projects.is_private; api_logs.project_key (старые строки — api-log:attribute-projects)
resources/views/             # admin/projects/*, layouts/app, help
tests/                       # Feature, Mcp, Unit
docs/adr/                    # ADR о приватности
```

**Structure Decision**: существующая раскладка Laravel; новых каталогов один — `app/Logging/`.
