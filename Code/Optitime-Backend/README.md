# OptiTime: the server

The API behind OptiTime: Laravel 13, PHP 8.3 or later, MySQL or MariaDB. It
has no pages of its own. How to set it up is in the
[project's README](../README.md#getting-it-running), and what each seeder and
migration does to a database is in
[docs/seeding-the-database.md](docs/seeding-the-database.md).

## Where things are

| Folder | What it holds |
|---|---|
| `routes/api.php` | Every address, with the permission it asks for |
| `app/Http/Controllers/Api/` | One folder for each part of the work: teaching, resources, exams, staff, and so on. A controller reads the request and gives the answer |
| `app/Services/` | What the work is: the rules, and what happens when something is saved |
| `app/Scheduling/` | The engines that build a timetable, and the rules they weigh |
| `app/Support/` | What several parts share: who may reach what, dates and hours, names, lists by pages, kept answers |
| `app/Authorization/` | The roles and permissions there are |
| `app/Console/` | The commands, and when each runs by itself |
| `database/` | Migrations, and the seeders of a whole sample university |
| `docs/` | The seeding guide, push notifications, and reports on the engines |

## How an answer stays fast

- A long list is read as plain rows, not models, and what many rows share (a
  department, a teacher) is sent once beside them.
- `remember` on a route keeps its finished answer until a table it was read
  from changes; `TableWatch::kept()` does the same for a figure.
- Every answer carries a mark of itself (`ETag`). Asked again, an unchanged
  one costs a `304` and nothing else.
- Lists that grow with the university come by pages (`ListPage`).

## While working

```bash
php artisan serve                # four processes, with PHP's compiled code kept in memory
php artisan schedule:work        # the timetable generator, reminders, backups
php artisan test                 # an in-memory database; nothing of yours is touched
vendor/bin/pint                  # the code's style
```
