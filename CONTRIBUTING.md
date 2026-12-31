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
```

### Database setup for new modules

Fresh installs can import `db.sql` directly. Existing installations should run the migration and seed data for the academic modules:

```bash
mysql -u root -p school_crm < database/migrations/20270101_academic_crm_modules.sql
mysql -u root -p school_crm < database/seeds/insert_common_classes.sql
```

The migration is idempotent (safe to re-run). Configure the connection with environment variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `BASE_URL`, `APP_DEBUG`) instead of editing credentials into `includes/config.php`.

`db.sql` intentionally contains no user accounts. Bootstrap the first administrator with:

```bash
php scripts/create_admin.php admin admin@example.org 'ChooseAStrongPassword'
```

Never commit real credentials or a pre-hashed production admin password.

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
