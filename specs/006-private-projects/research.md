# Research: Private projects

## R1. Где живёт правило видимости

**Decision**: scope `Project::visibleTo(?User)` и метод `Project::isVisibleTo(?User)`. Без пользователя
видны только публичные проекты.

**Rationale**: правило одно на три потребителя (привязка маршрутов, доменный поиск, журнал), и
разойтись оно может только там, где его повторили.

**Alternatives considered**: global scope на модели — отвергнут: он прячет проект и от служебных
команд, от привязки старых строк журнала и от `UnregisteredOrigin`, которому нужно видеть занятый ключ.

## R2. Административные маршруты отвечают 404

**Decision**: `Route::bind('project', …)` в `AppServiceProvider`: проект ищется через `visibleTo`
текущего пользователя, иначе `ModelNotFoundException`. Привязка одна на веб-консоль и REST admin,
вложенная `projects.identifiers` остаётся `scoped()`.

**Rationale**: закрыт параметр, а не маршрут — новый маршрут с `{project}` закрыт сам. 404 для API уже
приводится к фиксированному тексту в `RenderApiErrors`, так что ответ неотличим от несуществующего id.
`EnsureAdministrator` стоит в priority list раньше `SubstituteBindings`, поэтому 403 по-прежнему
приходит до поиска (FR-007).

**Alternatives considered**: `Response::denyAsNotFound()` в `ProjectPolicy` плюс `can:` на каждом
маршруте — отвергнуто: маршрут без `can:` открыт, и этого не видно, пока не случится.

## R3. Поверхности токена

**Decision**: `App\Domain\Project\ProjectDirectory::find(ProjectKey, ?User): ?Project` возвращает
проект, `null` для незарегистрированного и бросает `PrivateProject` для чужого приватного.
`PrivateProject` — `DomainRejection` с кодом `project_private`; REST отвечает 422, MCP —
`project_private: {message}`, как остальные отказы домена. Каталог зовут `SequenceIssuer::issue()` и
`::list()`, `ProjectResolver::resolve()`, `RegisterProject`; читатель приходит аргументом.

**Rationale**: принцип VI — транспорт своей проверки не держит. Один отказ на четыре операции даёт
паритет REST и MCP по построению (FR-011).

**Alternatives considered**:
- 404 или 403 на REST — отвергнуто: остальные отказы домена идут 422 с `error.code`, и клиент ветвится
  по коду; отдельный статус сломал бы паритет с MCP.
- `resolve_project` отвечает `registered: false` — отвергнуто в spec: ведёт в петлю регистрации.

## R4. Читатель не задан

**Decision**: `null` вместо пользователя видит только публичные проекты. Так работают `getid:issue` и
набор `Concurrency`.

**Rationale**: безопасное умолчание; служебной команде, которой нужен приватный проект, читатель
передаётся явно.

## R5. Переключатель только в веб-консоли

**Decision**: правило `is_private` добавляют `Web\Admin\StoreProjectRequest` и `UpdateProjectRequest`
поверх общих `ProjectRules`; в `UpdateProjectRequest` поле запрещено через `Rule::prohibitedIf`, если
`ProjectPolicy::setPrivacy` отказывает. REST не меняется: `ClosedBodyRequest` отвергает поле как
неизвестное, `ProjectResource` его не отдаёт.

**Rationale**: `ProjectRules` общие для REST и консоли (spec 002, R1); поле, которого нет в REST, в них
не место.

## R6. Журнал обращений

**Decision**: колонка `api_logs.project_key` (`utf8mb4_bin`, nullable, индекс) — нормализованный ключ,
который назвал запрос. `App\Logging\ApiLogAttribution` выводит его в `LogApiRequest::terminate()` из
привязанной модели `{project}` или из **полного** ввода запроса, до обрезки payload: все поля
`project_key` / `origin` / `repo_url` сразу, REST и JSON-RPC `params.arguments`. Из нескольких ключей
выигрывает приватный проект, затем зарегистрированный. Строки, написанные до колонки, заполняет
идемпотентная команда `api-log:attribute-projects` на deploy. `ApiLog::visibleTo()` скрывает строку,
если существует проект с её ключом, невидимый смотрящему.

**Rationale**: ключ, а не id, закрывает запросы, сделанные до регистрации проекта, без повторной
привязки — проект, зарегистрированный приватным, скрывает их сам. Поэтому включение приватности не
трогает журнал вовсе.

**Alternatives considered** (первый вариант отвергнут по итогам /review2 2026-09-30):
- `api_logs.project_id` с разбором сохранённого payload и повторной привязкой при включении
  приватности — отвергнут: payload обрезан до 4096 байт, первое найденное поле проигрывало обманке,
  привязка сканировала весь журнал в HTTP-запросе, а миграция вызывала прикладной код.
- Фильтр по JSON в запросе журнала — отвергнут: origin хранится как прислан, нормализация в ключ
  возможна только в PHP.
- Не показывать payload чужих записей — отвергнуто: путь и факт обращения остаются видны.

## R7. Снятие приватности оператором

**Decision**: `project:make-public {key} {admin}` — ключ или origin проекта и email администратора, от
чьего имени пишется след изменений. Команда идёт через `UpdateProject`.

**Rationale**: `RegistryChangeLog` требует автора (FR-017); анонимная запись в следе бесполезна.

## R8. Интерфейс

**Decision**: в форме создания — checkbox; на странице проекта — форма-переключатель, которую видит
только создатель; рядом с обоими — подсказка на CSS (`:hover`, `:focus-within`), текст в partial
`admin/partials/privacy-hint`. В списке и на странице — пометка `private`.

**Rationale**: хост не раздаёт сборку Vite (комментарий в `layouts/app.blade.php`), поэтому стили
inline и без JavaScript. Атрибут `title` отвергнут: не открывается с клавиатуры и на touch-экране.

## R9. След изменений и `is_private`

**Decision**: `is_private` входит в `#[Fillable]` модели, поэтому `RegistryChangeLog::created()` и
`::updated()` записывают его без отдельной ветки.

**Rationale**: REST не может прислать поле — его нет в `ProjectRules`, а действия получают только
проверенные данные.
