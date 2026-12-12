# Seeding the OptiTime database

How to fill a database with everything OptiTime needs before anybody can sign
in. Follow part A in order; the rest is reference.

**Passwords are never typed into a seeder file.** `CoordinatorAccountSeeder.php`
and its two siblings only say *which* account to make and where to read its
settings from. The settings themselves live in one file: `optitime-backend/.env`.

---

# A. The steps, in order

Open a terminal in `optitime-backend/` and work down this list.

## Step 1 — Open `.env`

The file is `optitime-backend/.env`. If it is not there yet, copy
`.env.example` to `.env` and run `php artisan key:generate`.

## Step 2 — Check which database you are about to write to

Find these lines near the top. On this machine they already read:

```dotenv
APP_ENV=local
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=optitime
DB_USERNAME=root
DB_PASSWORD=
```

`DB_DATABASE` is the database that is about to be written to. Read this line
every time, because nothing will ask you to confirm.

The database has to exist first — Laravel creates tables, not databases:

```sql
CREATE DATABASE optitime CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

## Step 3 — Type the three account passwords into `.env`

**This is where the passwords go.** Your `.env` has none of these lines yet, so
add all nine at the bottom of the file:

```dotenv
ADMIN_EMAIL=admin@optitime.local
ADMIN_NAME="System Administrator"
ADMIN_PASSWORD=choose-a-long-one-here

COORDINATOR_EMAIL=coordinator@optitime.local
COORDINATOR_NAME="Schedule and Resource Coordinator"
COORDINATOR_PASSWORD=choose-a-long-one-here

MANAGEMENT_EMAIL=management@optitime.local
MANAGEMENT_NAME="Senior Management"
MANAGEMENT_PASSWORD=choose-a-long-one-here
```

Rules for those three password lines:

- **At least 12 characters.** A shorter one stops the seeder with an error
  naming the line to fix.
- **No quotes needed** unless the password contains a space or a `#`, in which
  case wrap it: `ADMIN_PASSWORD="my pass word"`.
- **Leave a password line blank** (`ADMIN_PASSWORD=`) and a 20-character one is
  generated for you and printed on screen **once**, when the seeder runs. Copy
  it before you close the terminal; it cannot be shown again.

Save the file.

## Step 4 — Run the two commands, in this order

```bash
php artisan migrate
php artisan db:seed
```

`migrate` builds the tables. `db:seed` fills in the configuration and creates
the three accounts. The order matters: seeding an unmigrated database fails
with `Base table or view not found`.

You will see each seeder report as it finishes, ending with the three accounts:

```
Administrator created and protected.
  email:    admin@optitime.local
  password: the value of ADMIN_PASSWORD
```

If you left a password blank, that last line shows the generated password
instead, with a warning that it is shown once. **Copy it now.**

## Step 5 — Sign in

Open the app and sign in as `admin@optitime.local` with the password from step
3. The sidebar should show the system screens, and Scheduling rules should open
with the teaching day filled in rather than blank.

---

## If the database already has data

Do **not** re-run `migrate`-from-scratch commands. Running the two commands
above again is safe:

- `php artisan migrate` applies only the migrations that have not run yet.
- `php artisan db:seed` matches roles and permissions by code and updates them
  in place; an account whose e-mail already exists is left alone, **password and
  all** — so changing `ADMIN_PASSWORD` in `.env` and re-seeding does *not*
  change the password of an account that already exists. Change it from the
  account's own settings screen instead.

Check what is waiting before you run anything:

```bash
php artisan migrate:status | findstr /i pending      # Windows
php artisan migrate:status | grep -i pending          # macOS / Linux
```

A release that adds a permission also needs everyone holding the affected role
to **sign out and in again** — permissions are read into the session at sign-in.

---

## If you want to start over (destroys everything)

```bash
php artisan migrate:fresh --seed
```

`migrate:fresh` **drops every table** and rebuilds them, then seeds. There is no
confirmation prompt while `APP_ENV=local`. Take a backup first from
System → Backups if the data matters.

---

# B. Reference

## What `php artisan db:seed` puts in

It runs `DatabaseSeeder`, which calls these in order. You do not run them
individually; this is what the one command does.

| Order | Seeder | What it puts in |
|---|---|---|
| 1 | `RbacSeeder` | Every permission code, and the 16 roles with the grants each one holds |
| 2 | `ScheduleSettingsSeeder` | The single scheduling-settings row: teaching day, study days, breaks, hard and soft rules |
| 3 | `AcademicStructureSeeder` | The starting faculties, their departments, and the specialisations |
| 4 | `AdminAccountSeeder` | The administrator — protected, so it cannot be deleted, switched off or moved to another role |
| 5 | `CoordinatorAccountSeeder` | The coordinator, who builds and publishes timetables |
| 6 | `ManagementAccountSeeder` | Senior management, read-only across the institution |

Three accounts because the work is split three ways: an administrator creates
accounts but cannot build a timetable, a coordinator builds one but cannot
create accounts, and management reads what either produced without touching it.

## Sample data, for a development machine only

None of this is seeded by default, and all of it refuses to run unless
`APP_ENV` is `local` or `testing`, because every account it creates shares the
password `password`.

A faculty's worth of invented people and courses:

```bash
php artisan db:seed --class=DemoDataSeeder
```

A fuller world — buildings, rooms with equipment, a course catalogue, teaching
staff with availability, and a student body — in one command. It calls
`DatabaseSeeder` first, so it also does everything in part A step 4:

```bash
php artisan db:seed --class=SampleUniversitySeeder
```

To rebuild a development database from nothing:

```bash
php artisan migrate:fresh --seed --seeder=Database\\Seeders\\SampleUniversitySeeder
```

The pieces can be run alone too, in this order if you run more than one:
`CampusSeeder`, `CourseCatalogueSeeder`, `TeachingStaffSeeder`,
`StudentBodySeeder`. `TestingSeeder` is for the automated tests; there is no
reason to run it by hand.

Unlike the configuration seeders, these are **not** safe to run twice — a second
run makes a second set of invented people. Reset with `migrate:fresh` instead.

## Checking it worked

```bash
php artisan tinker --execute="echo App\Models\User::count().' users, '.App\Models\Role::count().' roles';"
```

A configured installation with no sample data has 3 users and 16 roles.

## When it goes wrong

| What you see | What it means |
|---|---|
| `SQLSTATE[42S02]: Base table or view not found` | A migration has not been run. `php artisan migrate`. |
| `SQLSTATE[HY000] [1049] Unknown database` | The database in `DB_DATABASE` does not exist yet. Create it (step 2). |
| `ADMIN_PASSWORD is shorter than 12 characters` | Lengthen that line in `.env`, or blank it and let one be generated. |
| `Administrator admin@optitime.local already exists; left as it is.` | Normal on a re-run. Nothing about that account was touched, including its password. |
| The password printed is not the one you set | The account already existed, so it was left alone. Change it from the account's settings screen. |
| `DemoDataSeeder … Refusing to run in production` | Working as intended — those accounts share one published password. |
| Scheduling rules is blank or 404s | No `schedule_settings` row. `php artisan db:seed --class=ScheduleSettingsSeeder`. |
| A role cannot open a screen it should | Re-run `php artisan db:seed`, then sign out and in again. |
| `Class "Database\Seeders\X" not found` | `composer dump-autoload`, then try again. |
| `.env` changes seem to be ignored | `php artisan config:clear`. |

## What never to run on a live database

- `migrate:fresh` or `migrate:reset` — both drop every table.
- `DemoDataSeeder`, `SampleUniversitySeeder`, `TestingSeeder`, or any of the
  sample pieces — they publish a shared password and mix invented people into
  real records.
- Anything at all while `DB_DATABASE` still points at production and you meant
  to fill a scratch copy. Read step 2 first, every time.
