# Research: Self-registration of a project from the assistant

Решения плана и то, что они закрывают. Выбор доступа, обязательного последнего занятого номера и
поведения на повторе сделан автором на `/brainstorming` — отвергнутые там варианты записаны в
[spec.md](spec.md) §Assumptions и здесь не повторяются.

## R1. Одна операция на два транспорта

**Decision**: REST `POST /api/v1/projects/register` в группе `api/v1` вне `admin` и MCP-tool
`register_project` поверх одного действия `App\Actions\Registry\RegisterProject`. Tool валидирует
аргументы через `RegisterProjectRequest` (`RegistryTool::validate`) и отвечает его JsonResource.

**Rationale**: так устроены три существующих tool (принцип VI); FR-001 выполняется по построению.
Действие живёт в `app/Actions/Registry/` рядом с `CreateProject`, потому что оно меняет справочник и
пишет след — это слой действий, а не домен выдачи.

**Alternatives considered**: вызвать из tool `CreateProject` и `EnabledKeyTypes` напрямую — две копии
порядка шагов и обработки гонки.

## R2. Доступ — способность Policy, а не пустой `authorize()`

**Decision**: `ProjectPolicy::register(User $user): bool` возвращает `true`;
`RegisterProjectRequest::authorize()` спрашивает её, как `StoreProjectRequest` спрашивает `create`.

**Rationale**: решение «регистрирует любой» становится видно рядом с административным `create` и
меняется в одном месте. Деактивированного пользователя отсекает провайдер `active-users` раньше.

## R3. Правила входа

**Decision**: `ProjectRules::register()` — `origin` (`required|string|max:2048`), `name`
(`nullable|string|max:255`), `description` (`nullable|string`) плюс `ProjectKeyTypeRules::seeded()`:
`types` — `required|list|min:1`, `types.*.code` — как в `set()`, `types.*.seed_sequence` —
`required|integer|min:0|max:4294967295`. `set()` и `seeded()` собираются из одного набора, чтобы
правило кода не разошлось.

**Rationale**: `UnregisteredOrigin` здесь не подходит — повтор обязан вернуть проект, а не отказ
(FR-008). Неразбираемый origin отвергает `ProjectKey::fromOrigin` доменным отказом
`origin_unparsable`, как у `resolve_project`.

## R4. Повтор и гонка

**Decision**: действие ищет проект по ключу; нашёл — возвращает его с `is_new: false`, ничего не
трогая. Не нашёл — одна транзакция: `CreateProject`, затем `RegistryChangeLog::keyTypesSet()` вокруг
`EnabledKeyTypes::replace()`. `UniqueConstraintViolationException` ловится **вне** транзакции (она
уже откатана), проект перечитывается, ответ — `is_new: false`.

**Rationale**: в MySQL вставка проигравшего ждёт незакоммиченный уникальный ключ победителя и после
его commit получает duplicate key — то же, что research R8 пакета 002 для административного
создания, только ответ — повтор, а не 422. Вложенная транзакция `replace()` становится savepoint, и
отказ в ней откатывает и проект (FR-004).

## R5. След пишется после commit

**Decision**: `RegistryChangeLog::write()` откладывает запись через `DB::afterCommit()`.

**Rationale**: `CreateProject` пишет след сразу после `save()`. Если затем `replace()` бросит
`RetiredKeyType` (тип погашен между валидацией и записью), транзакция откатится, а в логе останется
создание проекта, которого нет. Вне транзакции `afterCommit` исполняет callback сразу, поэтому
существующие вызовы не меняются. Тестовый менеджер транзакций не считает обёртку `RefreshDatabase`
(`vendor/laravel/framework/src/Illuminate/Foundation/Testing/DatabaseTransactionsManager.php:37`),
проверено 2026-09-26 на laravel/framework v13.33.0.

## R6. Тип, погашенный после валидации

**Decision**: `RegisterProject` переводит `RetiredKeyType` в `ValidationException` под ключом
`types.{i}.code` с тем же текстом, что у `EnableableKeyType`.

**Rationale**: действие общее для двух транспортов; REST отдаёт 422, `laravel/mcp` превращает
`ValidationException` в ошибку tool (`Server/Methods/Concerns/InteractsWithResponses.php:103`).
`SeedBelowIssued` для нового проекта невозможен: счётчик 0, seed ≥ 0.

## R7. Ответ

**Decision**: `ProjectRegistration` (результат определения проекта + `isNew`) и
`RegisteredProjectResource extends ProjectResolutionResource`, добавляющий `is_new` и ставящий 201
или 200 в `withResponse()`. Состояние после регистрации отдаёт `ProjectResolver::resolve()` по ключу
(ключ — допустимый вход, FR-008a).

## R8. Имя по умолчанию

**Decision**: последний сегмент ключа (`github.com/nofikoff/_get_id_incremented` →
`_get_id_incremented`), вычисляется в действии.

## R9. Тест гонки

**Decision**: скрытая команда `getid:register {origin} {--type=*} {--at=}` (`--type=ADR:0`) по образцу
`getid:issue`; `IssueRace::race()` уже принимает любую команду. Проверка: N процессов — один проект,
ровно один `is_new: true`, пары включены один раз.

## R10. Тексты для ассистента

**Decision**: `UnknownProject` — «Проект «…» не зарегистрирован. Зарегистрируйте его:
MCP-инструмент register_project или POST /api/v1/projects/register.» Подсказка `resolve_project`
берёт этот текст сама (`ProjectResolver:26`). `TypeNotEnabled` не меняется. Instructions
`GetIdServer`, справка `help.blade.php` и §Document numbers в `CLAUDE.md` репозитория переписываются
под регистрацию.

## R11. Документы решения

**Decision**: новый ADR, номер из get-id (тип `ADR`, тема `open-project-self-registration`),
заменяет ADR-002; в ADR-002 — строка `Superseded by`. Принцип III конституции переопределён
несовместимо — версия 3.0.0 с Sync Impact Report.

## Схема хранения

Миграции не нужны: `projects.created_by`, `project_key_type.seed_sequence` и `is_enabled` уже есть.

## Расхождения с планом, найденные в реализации (2026-09-26)

- `RegistryTool::validate()` исправлен в двух местах. Раньше он резал строки только на верхнем уровне
  и создавал FormRequest без пользователя: вложенный `types.*.code` с пробелами и `authorize()` через
  MCP ответили бы иначе, чем через HTTP. Теперь обрезка рекурсивная, пользователь MCP-запроса
  подставляется, провалидированный FormRequest возвращается, и tool берёт вход из его аксессоров
  (`origin()`, `name()`, `description()`, `types()`).
- `getid:register` принимает id пользователя первым аргументом: действию нужен автор.
- ADR — [ADR-005](../../docs/adr/adr-005-open-project-self-registration.md); он заменяет ADR-002
  целиком и переносит границу «остальное — только администратор».
- Тест гонки проверен мутацией: без перехвата `UniqueConstraintViolationException` проигравшие
  процессы падают на duplicate key, то есть тест проходит через ветку гонки, а не только через
  предварительную проверку.
- Прежний текст отказа проверяли и тесты вне списка T023: `DomainErrorRenderingTest`,
  `ProjectResolveTest`, `RejectionTest`. Они переведены на `register_project`.
