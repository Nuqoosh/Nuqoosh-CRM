# Nuqoosh CRM Professional V3 — Backend

Laravel 12 enterprise API with Sanctum, Spatie Permission, multi-company isolation and assignment-scoped authorization.

## V3 modules

- Dynamic RBAC and custom roles
- Projects and project teams
- Scoped Tasks with comments and attachments
- Protected Contracts module
- Meetings
- Follow-Ups
- Customer Requests
- Notifications
- Audit logging

## Upgrade

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan optimize:clear
php artisan permission:cache-reset
php artisan config:cache
php artisan view:cache
```

Never run `migrate:fresh` on production.
