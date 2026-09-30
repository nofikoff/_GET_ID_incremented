# Quickstart: Private projects

Проверка на локальном стенде (`make up`, `make migrate`). Нужны два администратора — А и Б — и по
токену у каждого.

## Автоматическая

```sh
make test
```

Все четыре suite зелёные. Сценарии функции — `tests/Feature/PrivateProject/`, `tests/Mcp/`.

## Ручная

1. А открывает `/admin/projects/create`. Рядом с checkbox `Private` есть подсказка; наведение или
   фокус раскрывает текст. А заводит проект приватным.
2. В списке `/admin/projects` у А проект помечен `private`. У Б проекта в списке нет.
3. Б открывает страницу проекта по прямой ссылке — 404.
4. Токеном Б:

   ```sh
   curl -s -H "Authorization: Bearer $TOKEN_B" \
     "http://localhost:8080/api/v1/projects/resolve?origin=git@github.com:acme/secret.git"
   ```

   Ответ 422 с `error.code = project_private`. То же для `sequence/next`, `sequence/list`,
   `projects/register` — форма ответа в [contracts/private-project.md](contracts/private-project.md).
5. Токеном А те же запросы работают как для публичного проекта.
6. `/admin/logs` у Б не содержит записей шагов 4–5; у А содержит.
7. `docker compose exec app php artisan project:make-public github.com/acme/secret b@cas.ai` —
   проект появляется у Б в списке, записи журнала — тоже.
