# Database-backed demonstration data

`scripts/demo_data.php` generates fictional, interconnected records for a local
or otherwise isolated School CRM installation. It is CLI-only and accepts
connections only when `DEMO_DB_NAME` is exactly `school_crm_demo`. Do not point
it at a production database.

## Set up an isolated database

Create a separate MySQL/MariaDB database and import the repository schema. For
a new database, `db.sql` contains the application tables and standard academic
structure:

```sql
CREATE DATABASE school_crm_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
```

```sh
mysql -h localhost -u YOUR_DEMO_DB_USER -p school_crm_demo < db.sql
```

For an existing, older School CRM demo database, apply the migrations in
`database/migrations/` first. The seed command requires the core academic and
CRM tables to be present and will report any missing tables before writing
records.

Set connection details in the shell or your local secret manager; do not put
database credentials in the repository:

```sh
export DEMO_DB_NAME=school_crm_demo
export DEMO_DB_CONFIRM_ISOLATED=YES
export DEMO_DB_HOST=localhost
export DEMO_DB_PORT=3306
export DEMO_DB_USER=YOUR_DEMO_DB_USER
# Set DEMO_DB_PASSWORD using your environment's secret manager.
```

## Generate, verify, and reset

Run commands from the repository root:

```sh
php scripts/demo_data.php --seed
php scripts/demo_data.php --verify
php scripts/demo_data.php --reset
```

`--seed` replaces the previous generated set in a transaction before inserting
the new one. It generates at least 36 students distributed evenly across the
configured classes (and their existing sections), a parent/guardian linked to
each pair of students, a qualified sample teacher for each configured subject,
class-subject assignments where none exist, active enrollments, three terms of
midterm/final marks, recent weekday attendance, fee structures and partial
payments, and sample announcements, events, messages, notifications, surveys,
survey responses, feedback, support tickets/replies, knowledge-base articles,
and audit/system-log entries. Generated report cards, averages, grades,
attendance summaries, strengths and class rankings are checked with the
application's existing `reportCardBuild()` and `schoolGrade()` logic before
the transaction commits.

Generated accounts have randomly generated password hashes; the script never
sets or prints a demo password. An administrator can use the normal account
recovery/reset process in the isolated demo installation if portal login is
needed. Use your normal administrator account to review the records.

`--reset` removes records identified by the generator's reserved demo account
email domain, marker fields, and generated relationships. It does not truncate
tables or remove configured classes, subjects, academic years, roles, or
pre-existing records. Re-running `--seed` is safe.

## Schema coverage

The generator uses the repository's existing MySQL tables. Report cards are
computed from exam results rather than stored separately. The current schema
has fee structures and payments (from which balances are calculated), but no
invoice entity or timetable table; this seed therefore does not invent either
table or add data outside the schema. Calendar events populate the existing
events/calendar feature.

The seed runs only against the dedicated database name above, but this is not a
replacement for backups or normal database access controls.
