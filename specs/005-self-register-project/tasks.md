---

description: "Task list for Self-registration of a project from the assistant"
---

# Tasks: Self-registration of a project from the assistant

**Input**: Design documents from `/specs/005-self-register-project/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/

**Tests**: включены — конституция требует feature-тест на успех и отказ у каждого endpoint, SC-003 и SC-004 проверяются тестами, гонка — только параллельным тестом (принцип V).

**Organization**: Tasks are grouped by user story to enable independent implementation and testing of each story.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: Which user story this task belongs to (e.g., US1, US2, US3)
- Include exact file paths in descriptions

## Path Conventions

Laravel-монолит в корне репозитория: `app/`, `routes/`, `resources/`, `tests/` (plan.md §Project Structure).

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Базовая линия и решение, которое код исполняет: принцип III меняется до кода и отдельным commit (constitution §Governance; analyze C1)

- [X] T001 Прогнать `make test` на ветке `005-self-register-project` до изменений и записать результат как базовую линию (все четыре suite)
- [X] T002 Взять номер ADR в get-id (`next_id`, тип `ADR`, тема `open-project-self-registration`), написать `docs/adr/adr-NNN-open-project-self-registration.md` (Context → Decision → Consequences: регистрация открыта любому токену, принятый риск форка, повтор не перекрывает администратора, ошибочную регистрацию гасит администратор) и добавить в `docs/adr/adr-002-mcp-surface-boundary.md` строку `Superseded by`; отдельный commit
- [X] T003 Поправка принципа III в `.specify/memory/constitution.md`: новое имя и ссылки на `CLAUDE.md` §Нормализация и новый ADR, версия 3.0.0, Sync Impact Report, Last Amended 2026-09-26; отдельный commit, который называет принцип III и причину (зависит от T002)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Правила, доступ, объекты ответа и след, на которые опираются все истории

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T004 [P] В `app/Actions/Registry/RegistryChangeLog.php` переименовать параметр `$admin` в `$actor` во всех методах (ключи `admin_id`, `admin_email` записи не менять) и откладывать запись в `write()` через `DB::afterCommit()` (research.md R5); тест «откаченная транзакция не оставляет записи следа» в `tests/Feature/Admin/RegistryChangeLogTest.php`
- [X] T005 [P] В `app/Actions/Registry/CreateProject.php` переименовать `$admin` в `$actor`
- [X] T006 [P] Добавить `ProjectKeyTypeRules::seeded()` в `app/Http/Validation/ProjectKeyTypeRules.php`: `types` — `required|list|min:1`, `types.*` и `types.*.code` — как в `set()`, `types.*.seed_sequence` — `required|integer|min:0|max:4294967295`; `set()` и `seeded()` собрать из общего набора правил элемента (research.md R3)
- [X] T007 Добавить `ProjectRules::register()` в `app/Http/Validation/ProjectRules.php`: `origin` — `required|string|max:2048` (без `UnregisteredOrigin`), `name` — `nullable|string|max:255`, `description` — `nullable|string`, плюс `ProjectKeyTypeRules::seeded()` (зависит от T006)
- [X] T008 [P] Добавить способность `register(User $user): bool` → `true` в `app/Policies/ProjectPolicy.php` с однострочным WHY-комментарием со ссылкой на ADR из T002 (research.md R2)
- [X] T009 [P] Создать `app/Domain/Project/ProjectRegistration.php`: `final readonly`, `ProjectResolution $resolution`, `bool $isNew`
- [X] T010 Создать `app/Http/Requests/Api/RegisterProjectRequest.php` extends `ClosedBodyRequest`: `authorize()` через `can('register', Project::class)`, `rules()` = `ProjectRules::register()`, аксессор `types(): list<array{code: string, seed_sequence: int}>` (зависит от T007, T008)
- [X] T011 Создать `app/Http/Resources/RegisteredProjectResource.php` extends `ProjectResolutionResource`: тело родителя по `resolution` плюс `is_new`; `withResponse()` ставит 201 при `isNew` и 200 иначе (зависит от T009)

**Checkpoint**: Foundation ready - user story implementation can now begin

---

## Phase 3: User Story 1 - Ассистент регистрирует новый репозиторий и сразу получает номер (Priority: P1) 🎯 MVP

**Goal**: Токен без роли администратора регистрирует origin через REST и MCP с одинаковым результатом

**Independent Test**: токен обычного пользователя регистрирует незарегистрированный origin, затем выдача `ADR` возвращает 1

### Tests for User Story 1 ⚠️

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T012 [P] [US1] `tests/Feature/ProjectRegisterTest.php`: обычный пользователь регистрирует новый origin — 201, тело по `contracts/register-project.yaml`, `is_new: true`, ключ из origin, имя по умолчанию — последний сегмент ключа, автор — пользователь, пары включены, следующая выдача `ADR` = 1; отказы с 422 и без записи в базу — неизвестное поле, пустой `types`, повтор кода, неизвестный тип, выведенный из обращения тип, неразбираемый origin (`origin_unparsable`); без токена — 401; обращение попадает в журнал API и расходует лимит `getid` токена (FR-013)
- [X] T013 [P] [US1] `tests/Mcp/RegisterProjectToolTest.php` (регистрация через `register_project`, аннотации, schema) и кейсы `register_project` в `tests/Mcp/ParityWithRestTest.php`: успех, повтор, доменный отказ и отказ валидации совпадают с `POST api/v1/projects/register`

### Implementation for User Story 1

- [X] T014 [US1] Создать `app/Actions/Registry/RegisterProject.php`: `__invoke(User $actor, string $origin, ?string $name, ?string $description, array $types): ProjectRegistration`; ключ через `ProjectKey::fromOrigin`; найден проект — `ProjectRegistration(resolve, false)` без записи; иначе `DB::transaction` { `CreateProject`, `RegistryChangeLog::keyTypesSet()` вокруг `EnabledKeyTypes::replace()` }; `UniqueConstraintViolationException` ловится вне транзакции → повтор; `RetiredKeyType` → `ValidationException` под `types.{i}.code`; результат — `ProjectResolver::resolve($key)` (research.md R4, R6, R7, R8)
- [X] T015 [US1] Создать `app/Http/Controllers/Api/ProjectRegisterController.php` (invokable, `RegisterProjectRequest`, `#[CurrentUser]`, отвечает `RegisteredProjectResource`) и маршрут `Route::post('projects/register', …)` в группе `api/v1` вне `admin` в `routes/api.php`
- [X] T016 [US1] Создать `app/Mcp/Tools/RegisterProjectTool.php` extends `RegistryTool` (`#[Name('register_project')]`, `#[IsIdempotent]`, description и schema дословно из `contracts/mcp-register-project.md`, `validate()` через `RegisterProjectRequest`, `result()` через `RegisteredProjectResource`, `refused()` на `DomainRejection`) и добавить его в `$tools` в `app/Mcp/Servers/GetIdServer.php`

**Checkpoint**: User Story 1 работает через обе поверхности

---

## Phase 4: User Story 2 - Существующий репозиторий продолжает свою нумерацию (Priority: P1)

**Goal**: Переданный последний занятый номер задаёт следующую выдачу

**Independent Test**: регистрация с seed 12 и 4, затем выдача — 13 и 5

### Tests for User Story 2 ⚠️

- [X] T017 [P] [US2] В `tests/Feature/ProjectRegisterTest.php`: seed 12 (`ADR`) и 4 (`spec`) → `next_number` 13 и 5 в ответе, выдача `ADR` = 13; отсутствие `seed_sequence` у любого элемента → 422 с ошибкой `types.N.seed_sequence`, проект не заведён; отрицательный seed → 422
- [X] T018 [P] [US2] В `tests/Mcp/RegisterProjectToolTest.php`: описание `register_project` называет `ADR` и `spec`, `seed_sequence + 1`, ветки «локальных и origin» и безопасный повтор (FR-014)

### Implementation for User Story 2

Реализация покрыта T006, T014 и T016: последний занятый номер пишется в пару как есть, смысл `nextSequence()` не меняется (FR-005).

**Checkpoint**: User Stories 1 и 2 работают

---

## Phase 5: User Story 3 - Повтор безопасен и не перекрывает решения администратора (Priority: P2)

**Goal**: Повтор возвращает текущее состояние, гонка одного origin даёт один проект

**Independent Test**: повтор с другими номерами на погашенном проекте с выключенной парой — 200, `is_new: false`, состояние до и после совпадает

### Tests for User Story 3 ⚠️

- [X] T019 [P] [US3] В `tests/Feature/ProjectRegisterTest.php`: повтор HTTPS-формой того же репозитория с другими `types`, `name`, `description` → 200, `is_new: false`, ни одно значение проекта и пар не изменилось; то же для погашенного проекта (`active: false`, hint `project_inactive`) и выключенной пары; повтор не пишет след
- [X] T020 [P] [US3] В `tests/Feature/Admin/RegistryChangeLogTest.php`: регистрация пишет `create` и `set_key_types` от имени обычного пользователя с прежними именами полей; `RegisterProject` с типом, погашенным в обход валидации, бросает `ValidationException` под `types.0.code`, не оставляет ни проекта, ни записи следа

### Implementation for User Story 3

- [X] T021 [US3] Создать скрытую команду `app/Console/Commands/RegisterProjectCommand.php` (`getid:register {origin} {--type=*} {--at=}`, `--type=CODE:SEED`, `WaitsForStartMark`, вывод JSON `project_key`, `is_new`, `waited_ms`) по образцу `IssueIdentifier` (research.md R9)
- [X] T022 [US3] `tests/Concurrency/ConcurrentRegisterTest.php`: десять процессов `getid:register` одного origin через `IssueRace::race()` — один проект, ровно один `is_new: true`, по одной паре на тип (зависит от T021)

**Checkpoint**: Все истории работают

---

## Phase 6: Polish & Cross-Cutting Concerns

**Purpose**: Тексты для ассистента и остальные документы решения (FR-015, FR-016)

- [X] T023 [P] Текст `UnknownProject` в `app/Domain/Sequence/Exceptions/UnknownProject.php` по research.md R10; обновить тесты, которые проверяют прежний текст (`grep -rn "Попросите администратора завести" tests`)
- [X] T024 [P] Instructions в `app/Mcp/Servers/GetIdServer.php`: шаг регистрации после `resolve_project` с `registered: false`; `type_not_enabled` по-прежнему администратор; обновить `tests/Mcp/GetIdServerTest.php`
- [X] T025 [P] Блок для `CLAUDE.md` потребителя в `resources/views/help.blade.php`: `project_not_registered` → `register_project` с seed по правилу FR-014; обновить `tests/Feature/HelpPageTest.php`
- [X] T026 `CLAUDE.md` репозитория: §REST и MCP (четыре tool; регистрация — единственная операция справочника в MCP), §Доступ (регистрация — любой токен, `ProjectPolicy::register`), §Document numbers (`project_not_registered` → `register_project`)
- [X] T027 Влить контракты: `contracts/register-project.yaml` в `specs/001-incremental-id-registry/contracts/rest-api.yaml` (схема ответа `resolveProject` → `components/schemas/ProjectResolution`, пример `hint`), `contracts/mcp-register-project.md` в `specs/001-incremental-id-registry/contracts/mcp-tools.md`; переписать FR-010, FR-012, FR-024 в `specs/001-incremental-id-registry/spec.md` со ссылкой на spec 005
- [X] T028 `make test` — все четыре suite зелёные; ручные шаги `quickstart.md` на локальном стеке — `make test` 2026-09-26: 546 passed (база T001 — 511), `pint --test` и `phpstan` чисты; ручные шаги quickstart не выполнялись — те же HTTP-пути проходят `tests/Feature/ProjectRegisterTest.php`
- [X] T029 Закрыть пакет: отметить выполненные задачи в `specs/005-self-register-project/tasks.md`, расхождения с планом записать в `research.md`

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: T002 → T003; оба до кода — код исполняет уже принятое решение
- **Foundational (Phase 2)**: после Setup, блокирует все истории
- **User Stories (Phase 3–5)**: после Foundational; US2 и US3 опираются на `RegisterProject` из US1 (T014)
- **Polish (Phase 6)**: T023–T025 независимы; T028 после всего кода; T029 последней

### Within Each User Story

- Тесты пишутся первыми и падают до реализации
- T014 → T015, T016

### Parallel Opportunities

- T004, T005, T006, T008, T009 — разные файлы
- T012 и T013; T017 и T018; T019 и T020
- T023, T024, T025

---

## Parallel Example: User Story 1

```bash
Task: "tests/Feature/ProjectRegisterTest.php — регистрация и отказы (T012)"
Task: "tests/Mcp/RegisterProjectToolTest.php и паритет (T013)"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Phase 1 → Phase 2 → Phase 3
2. Проверить US1 независимо: `make test` по `tests/Feature/ProjectRegisterTest.php` и `tests/Mcp`

### Incremental Delivery

US1 → US2 → US3 → Polish; поставка одна — тексты и документы обязаны выйти вместе с кодом (FR-015, FR-016).

---

## Notes

- [P] tasks = different files, no dependencies
- Commit after each logical group
- Схема хранения не меняется; если реализация потребует миграции — только новая (production-данные с 2026-09-23)
