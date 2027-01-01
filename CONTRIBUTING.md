# Contributing to School-CRM

We welcome contributions to the School-CRM project! Please follow the guidelines below to ensure a smooth contribution process.

## How to Contribute

1. **Fork the Repository**: Start by forking the repository to your GitHub account.

2. **Create a Branch**: Create a new branch for your feature or bug fix:
   ```bash
   git checkout -b feature/your-feature-name
   ```

3. **Make Changes**: Implement your changes in the new branch.

4. **Submit for Approval**: Before submitting a pull request, please contact the project owner for approval. You can do this by opening an issue or contacting the owner directly.

5. **Create a Pull Request**: Once approved, create a pull request with a detailed description of your changes.

6. **Code Review**: Your pull request will be reviewed by the maintainers. Please address any feedback promptly.

## Local Development & Checks

Before opening a pull request, run the same checks as CI from the repository root:

```bash
# 1. PHP syntax across all source files
find . -name "*.php" -not -path "./vendor/*" -print0 | xargs -0 -n1 php -l

# 2. JavaScript syntax (demo and assets)
node --check demo/app.js
find assets style backend -name "*.js" -not -path "*/node_modules/*" -print0 | xargs -0 -n1 node --check

# 3. Static preview sanity (demo must stay in sync with PHP modules)
test -s demo/index.html
test -s demo/app.js
test -s demo/styles.css

# 4. Installer/update helpers and release script
php tests/setup_engine_test.php
php tests/update_engine_test.php
php tests/report_card_test.php
php tests/demo_data_test.php
bash -n scripts/package_release.sh
```

To exercise the full sample-data loader against a configured database (it seeds twice and verifies counts, relationships, report cards and idempotency without deleting records):

```bash
php tests/demo_data_db_test.php
```

### Database setup for new modules

The simplest way to set up a database locally is the shared installer. It writes `.env`, imports `db.sql` on an empty database, applies the academic migration and seed, creates the administrator and locks the web installer:

```bash
php scripts/setup.php
```

You can also configure manually: copy [.env.example](.env.example) to `.env`, fill in `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `BASE_URL` (optional) and `APP_DEBUG=0`, then import `db.sql` and create the admin:

```bash
cp .env.example .env
mysql -u root -p school_crm < db.sql
php scripts/create_admin.php admin admin@example.org 'ChooseAStrongPassword'
```

Existing installations apply the idempotent migration + seed with:

```bash
php scripts/setup.php --upgrade-only
```

Environment variables set by the server override `.env`; never edit production credentials into tracked files. `db.sql` intentionally contains no user accounts.

Never commit `.env`, `.install.lock`, real credentials or a pre-hashed production admin password. `includes/build-info.txt` and `includes/build-manifest.txt` are generated locally and by release bundles; do not commit them either.

### Automatic updates and report cards

- **Migrations must stay idempotent.** The one-click updater runs every SQL file in `database/migrations/` (then the seed) on each update. Use `CREATE TABLE IF NOT EXISTS`, conditional `ALTER` statements and `INSERT IGNORE`; ship new schema changes as a new migration file rather than editing `db.sql` only.
- **Version tracking uses Git commits, not manual version bumps.** `scripts/package_release.sh` embeds the commit metadata in `includes/build-info.txt` and the installed file list in `includes/build-manifest.txt`. The updater compares the installed commit with the latest commit on `UPDATE_BRANCH` (default `develop`) and uses the manifest to remove files deleted from the repository.
- **Preserve runtime paths.** When changing the update exclusions, keep `.env`, `.install.lock`, `uploads/`, `backups/`, `logs/`, `vendor` runtime data and generated build metadata out of file replacement/deletion.
- **Admin-only update actions.** Update checks are cached (`UPDATE_CHECK_INTERVAL`, default 30 minutes) and update POSTs require an admin session plus CSRF token. Do not expose update endpoints to non-admin roles.
- **Report card module.** `includes/report_card_helpers.php` aggregates marks/progress/attendance analysis and `includes/report_card_view.php` renders the shared view; `admin/report_card.php` is the admin page and `user/report_card.php` handles teacher/student/parent access. Keep access scoping intact (teachers: assigned classes; parents: linked children; students: self).
- **Sample-data loader.** `includes/demo_data_engine.php` builds the core school (60 students across Grade 1–12, 12 teachers, 34 parents, all subjects/terms, attendance, fees) and `includes/demo_crm_engine.php` adds CRM content. `scripts/seed_demo_data.php` is the CLI and `admin/sample_data.php` is the admin page. Keep it **idempotent and demo-environment-only**: require the explicit `DEMO_DATA_ENABLED=1` gate and exact demo database match, never overwrite existing records, use the reserved `@school-crm.example.test` domain, and track only newly inserted rows in the cleanup manifest. Account passwords must come from `DEMO_DATA_PASSWORD`; never print or hardcode one. Update both demo-data tests when the dataset changes.
- **Demo parity.** When adding a module, mirror it in `demo/app.js` and update the CI label checks.

### Installer and hosting changes

The hosting flow has three parts that must stay in sync:

- `install.php` — one-time web installer (requires an empty database and locks itself with `.install.lock`).
- `scripts/setup.php` — CLI installer/upgrader (`--no-interaction`, `--force`, `--upgrade-only`).
- `includes/setup_engine.php` — shared requirements, SQL import, admin creation and `.env` writing logic.

When changing setup or hosting behaviour:

1. Keep both web and CLI flows using the shared engine.
2. Preserve the lock check (`schoolSetupIsLocked`) so `install.php` cannot be re-run on a live site.
3. Keep `.htaccess` blocking `includes/`, `database/`, `scripts/`, `vendor/`, `config/`, `backups/`, `logs/`, `.env*` and `.install.lock`.
4. Keep `scripts/package_release.sh` excluding development/demo files while retaining `vendor/`, database files, docs and installer files.
5. Update [DEPLOYMENT.md](DEPLOYMENT.md), [README.md](README.md) and the hosted demo description when hosting steps change.
6. Add or update checks in `tests/setup_engine_test.php` and `tests/update_engine_test.php`, and run them locally.

### Keeping the GitHub Pages demo in sync

`demo/` is a dependency-free static simulator of the PHP application. When you add or change a module:

1. Mirror the user-visible workflow in `demo/app.js` (and add it to the role-aware navigation).
2. Update `demo/index.html` only for shell/branding changes.
3. Verify the demo in a browser (or headless Chrome) with no console errors.

The Pages workflow (`deploy-pages.yml`) publishes `demo/*` and `Screenshots` on every push to `develop`.

### Static analysis

DeepSource runs PHP and JavaScript analysis on `develop` and fails on new Bug risk, Anti-pattern and Security findings. The static browser simulator under `demo/` is excluded in `.deepsource.toml` because it is a self-contained preview; keep production PHP and `assets/js` clean instead. For genuine false positives, use a `// skipcq: <RULE-CODE>` comment with a short reason rather than disabling the analyzer.

### Reporting bugs and features

Please open an issue with steps to reproduce, the expected result, and the role/account type affected (Admin, Teacher, Student or Parent). For security issues, follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

## Code of Conduct

By contributing, you agree to abide by our [Code of Conduct](CODE_OF_CONDUCT.md).

## Contributor License Agreement

By submitting a contribution, you certify that:
- The contribution is your original work.
- You have the right to submit it under the project's license.

## Contact

For questions or support, please contact the project owner at [gizawadugna@gmail.com](mailto:gizawadugna@gmail.com).
