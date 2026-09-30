# Implementation Plan: Self-registration of a project from the assistant

**Branch**: `005-self-register-project` | **Date**: 2026-09-26 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/005-self-register-project/spec.md`

## Summary

Любой пользователь с токеном регистрирует проект по origin и включает в нём типы с обязательным
последним занятым номером — через REST `POST /api/v1/projects/register` и MCP-tool `register_project`
поверх одного действия `RegisterProject`. Повтор возвращает проект без изменений, гонку одного origin
решает уникальный индекс `projects.key`, след пишется после commit. ADR-002 заменяется новым ADR,
принцип III конституции переопределяется. Решения — [research.md](research.md).

## Technical Context

**Language/Version**: PHP 8.3+ (платформа закреплена в `composer.json`)

**Primary Dependencies**: laravel/framework v13.33.0, laravel/mcp v1.0.0, laravel/sanctum

**Storage**: MySQL 8; схема не меняется

**Testing**: Pest в контейнере `app` (`make test`), suite Unit, Feature, Mcp, Concurrency

**Target Platform**: Linux-сервер, production `id.x3mal.com`

**Project Type**: web-service (REST + MCP поверх HTTP в одном приложении)

**Performance Goals**: не задаются — регистрация единична на репозиторий

**Constraints**: общий лимит `getid` на токен; production-данные с 2026-09-23 — только новые миграции

**Scale/Scope**: одна операция на двух транспортах, правка текстов и документов решения

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Принцип | До дизайна | После дизайна |
|---|---|---|
| I. Идемпотентность выдачи | не затронут | не затронут; повтор регистрации идемпотентен по ключу (R4) |
| II. Номер не переиспользуется | не затронут | seed ≥ 0 для новой пары, счётчик выдачи не трогается |
| III. Реестр закрытый | **нарушается по решению автора** | переопределяется в той же поставке: новый ADR заменяет ADR-002, версия 3.0.0 (R11) |
| IV. Framework-native | — | Policy (R2), FormRequest + `ClosedBodyRequest` (R3), `DB::afterCommit` (R5), `ValidationException` из действия (R6) |
| V. Гонка доказывается параллельным тестом | — | `getid:register` + `IssueRace::race()` (R9) |
| VI. Один слой на два транспорта | — | `RegisterProject` + FormRequest/JsonResource endpoint в tool (R1) |
| VII. Тесты в Docker | — | готовность — зелёный `make test` |

Гейт пройден: единственное отклонение (III) — само содержание пакета и оформляется поправкой
конституции, а не исключением.

## Project Structure

### Documentation (this feature)

```text
specs/005-self-register-project/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── register-project.yaml
│   └── mcp-register-project.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Actions/Registry/
│   ├── RegisterProject.php            # new
│   ├── CreateProject.php              # $admin → $actor
│   └── RegistryChangeLog.php          # $admin → $actor, write() after commit
├── Console/Commands/RegisterProjectCommand.php   # new, hidden getid:register
├── Domain/
│   ├── Project/ProjectRegistration.php            # new
│   └── Sequence/Exceptions/UnknownProject.php     # message
├── Http/
│   ├── Controllers/Api/ProjectRegisterController.php   # new
│   ├── Requests/Api/RegisterProjectRequest.php          # new
│   ├── Resources/RegisteredProjectResource.php          # new
│   └── Validation/{ProjectRules,ProjectKeyTypeRules}.php # register(), seeded()
├── Mcp/
│   ├── Servers/GetIdServer.php         # tool + instructions
│   └── Tools/RegisterProjectTool.php   # new
└── Policies/ProjectPolicy.php          # register()
routes/api.php                          # POST api/v1/projects/register
resources/views/help.blade.php          # consumer CLAUDE.md block
tests/
├── Feature/ProjectRegisterTest.php     # new
├── Mcp/RegisterProjectToolTest.php     # new; parity in Mcp/ParityWithRestTest.php
└── Concurrency/ConcurrentRegisterTest.php  # new
docs/adr/adr-NNN-open-project-self-registration.md   # new; adr-002 superseded
.specify/memory/constitution.md; CLAUDE.md; specs/001-incremental-id-registry/{spec.md,contracts/}
```

**Structure Decision**: существующий Laravel-монолит; новые классы встают рядом с аналогами
(`CreateProject`, `ProjectResolveController`, `ResolveProjectTool`, `getid:issue`).

## Complexity Tracking

| Violation | Why Needed | Simpler Alternative Rejected Because |
|---|---|---|
| Принцип III «Реестр закрытый» | автор выбрал открытую регистрацию (`/brainstorming` 2026-09-26) | tool только для администратора и заявка с одобрением отвергнуты автором — spec.md §Assumptions |
