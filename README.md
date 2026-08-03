# Nuqoosh CRM Professional V2 — Laravel API

Laravel 12 multi-company CRM API with Sanctum authentication and Spatie role/permission authorization.

## Main modules

- Authentication and session revocation
- Company selection and settings
- Company-scoped clients
- Versioned document templates
- PDF document generation and approval
- User hierarchy and account deactivation
- Tasks, analytics, global search and audit trail

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

The general seeder prints a generated demo password. Set `CRM_SEED_PASSWORD` before seeding only when a fixed local demo password is required.

## Existing production database

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan optimize:clear
```

Never run the general demo seeder on an existing production database.

## Tests

```bash
php artisan test
```

The security feature suite covers active-company selection, unauthorized company switching, cross-company client isolation and inactive-user login rejection.
