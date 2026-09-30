---

description: "Task list for private projects"
---

# Tasks: Private projects

**Input**: Design documents from `/specs/006-private-projects/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/private-project.md

**Tests**: обязательны; тесты истории пишутся до её реализации и сначала падают.

**Organization**: задачи сгруппированы по user story.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: можно выполнять параллельно (разные файлы, нет зависимости от незавершённых задач)
- **[Story]**: история из spec.md

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: решение и поправка принципа I записаны до кода — конституция меняется явным шагом, а не по факту реализации

- [X] T001 Взять номер ADR в get-id (`next_id`, type `ADR`, name `private-projects`) и написать `docs/adr/adr-NNN-private-projects.md`: приватность по создателю, отказ отдельным кодом, сужение идемпотентности; в `.specify/memory/constitution.md` добавить к принципу I ссылку на этот ADR, поднять версию и обновить Sync Impact Report

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: признак приватности и единственное правило видимости, на которые опираются все истории

- [X] T002 Миграция `database/migrations/2026_09_30_100000_add_is_private_to_projects_table.php`: `projects.is_private` boolean, `default false`; `down()` удаляет колонку
- [X] T003 [P] Unit-тест правила видимости в `tests/Feature/Models/ProjectVisibilityTest.php`: публичный виден всем и без пользователя; приватный — только создателю; scope и метод согласны
- [X] T004 `app/Models/Project.php`: `is_private` в `#[Fillable]`, в `$attributes` (false) и в `casts()`; scope `visibleTo(?User)` и метод `isVisibleTo(?User)` (research.md R1, R4)
- [X] T005 [P] `database/factories/ProjectFactory.php`: состояние `private()`

**Checkpoint**: правило видимости существует и покрыто тестом

---

## Phase 3: User Story 1 - Создатель делает проект приватным (Priority: P1) 🎯 MVP

**Goal**: создатель включает и выключает приватность в веб-консоли, видит пометку и подсказку

**Independent Test**: создатель включает приватность в форме создания и на странице проекта; другой администратор переключателя не видит, и его запрос отклоняется

### Tests for User Story 1

- [X] T006 [P] [US1] `tests/Feature/PrivateProject/PrivacyToggleTest.php`: создание приватным; включение и выключение создателем; запрос `is_private` от другого администратора — ошибка под `is_private`, значение не меняется; переключатель и подсказка есть на странице создателя и в форме создания, на чужой странице их нет; пометка `private` в списке и на странице; REST `POST`/`PATCH /api/v1/admin/projects` с `is_private` отвергают поле и `ProjectResource` его не отдаёт (FR-003, FR-004, FR-019, FR-020)
- [X] T007 [P] [US1] Дополнить `tests/Feature/Admin/RegistryChangeLogTest.php`: включение и выключение приватности пишут `is_private` «было → стало» (FR-017)

### Implementation for User Story 1

- [X] T008 [US1] `app/Policies/ProjectPolicy.php`: способность `setPrivacy(User, Project)` — только создатель
- [X] T009 [US1] `app/Http/Requests/Web/Admin/StoreProjectRequest.php` и `UpdateProjectRequest.php`: правило `is_private` — `sometimes`, boolean; в `UpdateProjectRequest` запрещено через `Rule::prohibitedIf`, если `setPrivacy` отказывает (research.md R5)
- [X] T010 [US1] `app/Actions/Registry/CreateProject.php`: принимать `is_private` из проверенных данных
- [X] T011 [P] [US1] Partial `resources/views/admin/partials/privacy-hint.blade.php` с текстом из FR-019 и стили подсказки и пометки в `resources/views/layouts/app.blade.php` (research.md R8)
- [X] T012 [US1] `resources/views/admin/projects/create.blade.php`: checkbox `is_private` с подсказкой
- [X] T013 [US1] `resources/views/admin/projects/show.blade.php`: форма-переключатель с подсказкой под `@can('setPrivacy', $project)`, пометка `private` в таблице реквизитов
- [X] T014 [US1] `resources/views/admin/projects/index.blade.php`: пометка `private` рядом с ключом

**Checkpoint**: признак ставится и виден создателю; доступ ещё не ограничен

---

## Phase 4: User Story 2 - Чужой администратор не видит приватный проект (Priority: P1)

**Goal**: чужого приватного проекта нет в списках, по ссылке и в журнале

**Independent Test**: администратор Б перебирает административные поверхности и не получает сведений о проекте администратора А

### Tests for User Story 2

- [X] T015 [P] [US2] `tests/Feature/PrivateProject/AdminVisibilityTest.php`: списки веб-консоли и `GET /api/v1/admin/projects` без чужого приватного; 404 на `GET`/`PATCH /admin/projects/{project}`, `PUT …/key-types`, `DELETE …/identifiers/{identifier}`, `PATCH`/`PUT` REST admin, и тело REST-ответа совпадает с ответом для несуществующего id; создатель получает 200; пользователь без роли — 403 (FR-005, FR-006, FR-007)
- [X] T016 [P] [US2] `tests/Feature/PrivateProject/ApiLogVisibilityTest.php`: запись получает `project_key` из пути admin, из `project_key`, `origin`, из аргументов MCP, из ключа за границей сохранённого payload и рядом с ключом-обманкой; журнал у чужого администратора без записей приватного проекта, у создателя — с ними; запись о запросе до регистрации скрыта, когда проект заведён приватным; после снятия приватности записи видны всем (FR-015)
- [X] T017 [P] [US2] `tests/Feature/PrivateProject/AttributeApiLogProjectsCommandTest.php`: команда проставляет `project_key` старым строкам и не трогает уже привязанные (после /review2 заменил тест процедуры в миграции)

### Implementation for User Story 2

- [X] T018 [US2] `app/Providers/AppServiceProvider.php`: `Route::bind('project', …)` через `Project::visibleTo()` текущего пользователя (research.md R2)
- [X] T019 [US2] `app/Http/Controllers/Web/Admin/ProjectController.php` и `app/Http/Controllers/Api/Admin/ProjectController.php`: списки через `visibleTo`
- [X] T020 [US2] `app/Logging/ApiLogAttribution.php`: `keyForRequest(Request)`, `keyForEntry(endpoint, payload)`, `attributeUnassigned()`; команда `app/Console/Commands/AttributeApiLogProjectsCommand.php` (research.md R6)
- [X] T021 [US2] Миграция `database/migrations/2026_09_30_100001_add_project_key_to_api_logs_table.php`: `api_logs.project_key` `utf8mb4_bin`, nullable, индекс — только DDL
- [X] T022 [US2] `app/Models/ApiLog.php`: `project_key` в `#[Fillable]`, scope `visibleTo()`; `app/Http/Middleware/LogApiRequest.php`: писать `project_key`
- [X] T023 [US2] `app/Queries/ApiLogQuery.php` принимает смотрящего и показывает строку без проекта или с видимым проектом; `app/Http/Controllers/Web/Admin/ApiLogController.php` передаёт пользователя
- [X] T024 [US2] Снято после /review2: действия справочника журнал не трогают — запись по ключу скрывается сама

**Checkpoint**: административные поверхности и журнал закрыты

---

## Phase 5: User Story 3 - Чужой токен получает отказ и останавливается (Priority: P1)

**Goal**: четыре операции токена отвечают `project_private` на REST и MCP

**Independent Test**: чужим токеном вызываются resolve, next, list и register по приватному проекту; каждый отвечает одним отказом и не меняет состояние

### Tests for User Story 3

- [X] T025 [P] [US3] `tests/Feature/PrivateProject/TokenRefusalTest.php`: REST resolve, next, list, register чужим токеном — 422 `project_private`, в теле нет имени, типов и номеров, счётчик и число проектов не меняются; отказ одинаков для действующего и погашенного проекта; создатель получает обычные ответы, включая повтор и повторную регистрацию; номер, выданный чужому токену до включения, на повторе даёт отказ, а после снятия приватности — прежний номер; `SequenceIssuer` без пользователя отказывает на приватном проекте; проект, зарегистрированный через `POST /api/v1/projects/register`, публичен, и поле `is_private` в теле отвергается (FR-004, FR-008…FR-014, FR-021)
- [X] T026 [P] [US3] `tests/Mcp/PrivateProjectTest.php`: четыре инструмента чужим токеном — `project_private: …`, текст совпадает с `error.message` REST; создатель получает результат (FR-011)
- [X] T027 [P] [US3] Дополнить `tests/Mcp/GetIdServerTest.php` и `tests/Feature/HelpPageTest.php`: instructions и блок `CLAUDE.md` называют `project_private` среди остановок (FR-018)

### Implementation for User Story 3

- [X] T028 [P] [US3] `app/Domain/Sequence/Exceptions/PrivateProject.php`: `DomainRejection`, код `project_private`, текст из contracts/private-project.md
- [X] T029 [US3] `app/Domain/Project/ProjectDirectory.php`: `find(ProjectKey, ?User): ?Project`, бросает `PrivateProject` (research.md R3)
- [X] T030 [US3] `app/Domain/Sequence/SequenceIssuer.php`: `issue()` и `list()` ищут проект через `ProjectDirectory` с читателем; `list()` получает аргумент `?User $reader`
- [X] T031 [US3] `app/Domain/Project/ProjectResolver.php`: `resolve(string $origin, ?User $reader)` через `ProjectDirectory`; `app/Actions/Registry/RegisterProject.php`: проверка существования и ответ на повтор — через него же, с `$actor`
- [X] T032 [US3] Передать пользователя из транспорта: `app/Http/Controllers/Api/SequenceController.php`, `ProjectResolveController.php`, `app/Mcp/Tools/ListIdentifiersTool.php`, `ResolveProjectTool.php`
- [X] T033 [US3] `app/Mcp/Servers/GetIdServer.php` (instructions) и `resources/views/help.blade.php` (блок `CLAUDE.md`): назвать `project_private` среди отказов, после которых ассистент останавливается

**Checkpoint**: приватный проект закрыт на всех поверхностях

---

## Phase 6: User Story 4 - Приватность снимается без создателя (Priority: P2)

**Goal**: оператор снимает приватность командой

**Independent Test**: создатель деактивирован; команда делает проект публичным, и он виден другому администратору

### Tests for User Story 4

- [X] T034 [P] [US4] `tests/Feature/PrivateProject/MakeProjectPublicCommandTest.php`: команда снимает приватность по ключу и по origin, пишет след изменений от имени названного администратора, код 0 и для уже публичного; неизвестный проект или администратор — код 1 и ничего не меняется (FR-016, FR-017)

### Implementation for User Story 4

- [X] T035 [US4] `app/Console/Commands/MakeProjectPublicCommand.php`: `project:make-public {key} {admin}` через `UpdateProject` (research.md R7)

**Checkpoint**: все истории работают

---

## Phase 7: Polish & Cross-Cutting Concerns

- [X] T036 [P] `CLAUDE.md`: §Выдача номера, §Доступ, §Журнал — то, чего из кода не видно
- [X] T037 [P] `specs/001-incremental-id-registry/contracts/rest-api.yaml` и `mcp-tools.md`: код `project_private` в перечне отказов
- [X] T038 `make test` — все четыре suite; `vendor/bin/pint --test --dirty`
- [ ] T039 Пройти `specs/006-private-projects/quickstart.md` на локальном стенде — ручной проход не выполнен: вход в консоль идёт через Google OAuth; сценарии шагов 1–7 покрыты тестами `tests/Feature/PrivateProject/`, вид подсказки в браузере не проверен
- [X] T040 Закрыть пакет: отметки в `specs/006-private-projects/tasks.md`, `Status` в `spec.md`

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: без зависимостей
- **Foundational (Phase 2)**: блокирует все истории
- **User Stories (Phase 3–6)**: после Phase 2; US2 и US3 независимы друг от друга; US4 использует `UpdateProject` из US1/US2
- **Polish (Phase 7)**: после всех историй

### User Story Dependencies

- **US1**: только Phase 2
- **US2**: Phase 2; T024 правит те же действия, что T010, — после US1
- **US3**: Phase 2
- **US4**: US1 (поле принимает `UpdateProject`) и T024

### Within Each User Story

- тесты истории пишутся первыми и падают
- модель и домен → действия → транспорт → представление

### Parallel Opportunities

- T003 и T005 — параллельно с T004 по файлам
- тесты одной истории (`[P]`) — параллельно друг с другом
- US2 и US3 — параллельно после Phase 2
- T036 и T037 — параллельно

## Parallel Example: User Story 3

```text
T025 tests/Feature/PrivateProject/TokenRefusalTest.php
T026 tests/Mcp/PrivateProjectTest.php
T027 tests/Mcp/GetIdServerTest.php, tests/Feature/HelpPageTest.php
T028 app/Domain/Sequence/Exceptions/PrivateProject.php
```

## Implementation Strategy

### MVP First

US1 сама по себе ставит только пометку. Минимальный полезный срез — US1 + US2 + US3: без любой из них
приватность закрывает проект не полностью, поэтому до production они доходят вместе.

### Incremental Delivery

1. Phase 1–2 → правило видимости
2. US1 → признак и интерфейс
3. US2 + US3 → проект закрыт
4. US4 → снятие оператором
5. Polish → ADR, контракты, `make test`
