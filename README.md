# Nuqoosh CRM Professional V2 — Backend API

[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![API Auth](https://img.shields.io/badge/Auth-Laravel%20Sanctum-111827)](https://laravel.com/docs/sanctum)
[![Authorization](https://img.shields.io/badge/RBAC-Spatie%20Permission-2563EB)](https://spatie.be/docs/laravel-permission)
[![Version](https://img.shields.io/badge/Release-2.0.0-16A34A)](#release-information)

Backend API for **Nuqoosh CRM Professional V2**, a multi-company customer, document, task and workflow management platform.

The application is designed around strict company-level data isolation, granular role-based permissions, versioned document templates, PDF generation, task assignment, analytics, global search and audit logging.

## Repository

- **Backend:** `https://github.com/Nuqoosh/Nuqoosh-CRM`
- **Frontend:** `https://github.com/Adnan-nuqoosh/CRM_front_end-`
- **Default API URL during local development:** `http://127.0.0.1:8000`
- **Default frontend URL during local development:** `http://localhost:3000`

## Core Features

### Authentication and security

- Laravel Sanctum bearer-token authentication
- Rate-limited login endpoint
- Inactive-user login protection
- Current-session logout and logout from all devices
- Company membership validation before workspace access
- Backend-enforced company isolation
- Granular role and permission checks
- User hierarchy protection for administrative actions

### Multi-company workspaces

- Users may belong to one or more companies
- Active-company selection and switching
- Company-specific clients, templates, documents, analytics and audit logs
- Company profile, address, currency, timezone and document-prefix settings
- Company activation and deactivation support

### Client management

- Company-scoped client listing and details
- Create and update clients
- Archive and restore clients
- Search, filtering and pagination support
- Protection against cross-company record access

### Document templates

- Template categories and subcategories
- Create, view and update templates
- Duplicate, archive and restore templates
- Immutable template-version snapshots
- Dynamic placeholders for company, client, contract and amount data

### Documents and PDF generation

- Generate documents from saved templates
- Collision-safe contract numbering
- Company and client data replacement
- PDF generation and secure download
- Approval workflow
- Archive and restore support
- Created-by and company ownership tracking

### Tasks and productivity

- Create and assign tasks
- Own-task and company-task scopes
- Pending, in-progress and completed statuses
- Due dates and completion timestamps
- Assignment history through `assigned_by`, `assigned_to` and company ownership

### Analytics, search and auditing

- Role-protected dashboard analytics
- Global search across CRM records
- Activity and audit trail
- Action, actor, company, IP address and changed-value tracking where supported

## Technology Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 12 |
| Language | PHP 8.2+ |
| Authentication | Laravel Sanctum 4.x |
| Authorization | Spatie Laravel Permission 6.x |
| PDF generation | Barryvdh Laravel DomPDF 3.x |
| Word document support | PHPWord 1.x |
| Database | MySQL / MariaDB |
| Testing | PHPUnit 11.x / Laravel Feature Tests |
| Queue | Laravel database queue |

## Requirements

- PHP **8.2 or newer**
- Composer **2.x**
- MySQL or MariaDB
- Required PHP extensions commonly used by Laravel: OpenSSL, PDO, Mbstring, Tokenizer, XML, Ctype, JSON, BCMath, Fileinfo and GD
- Node.js is not required to run this API independently; the separate Next.js frontend requires Node.js 20+

## Local Installation

### 1. Clone the repository

```bash
git clone https://github.com/Nuqoosh/Nuqoosh-CRM.git
cd Nuqoosh-CRM
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Create the environment file

On Windows CMD:

```bat
copy .env.example .env
```

On Linux/macOS:

```bash
cp .env.example .env
```

### 4. Generate the application key

```bash
php artisan key:generate
```

### 5. Create a database

Example database name:

```text
nuqoosh_crm_v2
```

Update `.env`:

```env
APP_NAME="Nuqoosh CRM Professional"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://localhost:3000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nuqoosh_crm_v2
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
FILESYSTEM_DISK=public

# Optional fixed password for local demo users.
# When blank, the seeder generates and prints a strong password.
CRM_SEED_PASSWORD=Nuqoosh@Local2026
```

### 6. Run migrations and local demo seeders

For a new local database:

```bash
php artisan migrate:fresh --seed
```

> `migrate:fresh` deletes all tables. Use it only for a fresh local or disposable database.

### 7. Create the public storage link

```bash
php artisan storage:link
```

### 8. Clear caches and start the API

```bash
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Test the API:

```text
GET http://127.0.0.1:8000/api/test
```

Expected message:

```text
CRM Professional V2 API is working.
```

## Seeded Demo Accounts

All seeded users receive the password set in `CRM_SEED_PASSWORD`. When that variable is empty, the seeder generates a password and prints it in the terminal.

| Role | Email |
|---|---|
| Super Admin | `admin@example.com` |
| Company Admin | `vmc@example.com` |
| HR Manager | `hr@example.com` |
| Office Manager | `office@example.com` |
| Employee | `employee@example.com` |

Demo data also includes three companies, sample clients and document templates.

## Roles and Access Model

| Role | Intended access |
|---|---|
| `super-admin` | Platform-wide access, company creation and privileged administrative operations |
| `admin` | Full operational management within assigned companies |
| `hr-manager` | HR-oriented users, documents, approvals, department analytics and tasks |
| `office-manager` | Client, document, template and operational task management |
| `employee` | Own documents, assigned templates and own tasks |

Permissions are stored individually, including:

```text
companies.view
companies.switch
companies.create
companies.manage.settings
clients.view
clients.create
clients.edit
clients.archive
clients.restore
documents.view
documents.generate
documents.download
documents.approve
documents.archive
templates.view
templates.create
templates.edit
templates.duplicate
users.view
users.create
users.edit
users.deactivate
roles.assign
tasks.view.own
tasks.view.all
tasks.create
tasks.update.status
analytics.view
audit-logs.view
```

The permission list is intentionally granular. Record ownership and company scope are additionally enforced inside controllers and middleware; hiding a frontend button is not treated as authorization.

## API Overview

### Public endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/api/test` | API health and version check |
| `POST` | `/api/login` | Authenticate and issue a Sanctum token |

### Authenticated endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/api/me` | Current user, roles, permissions and companies |
| `POST` | `/api/logout` | Revoke current token |
| `POST` | `/api/logout-all` | Revoke all user tokens |
| `GET` | `/api/companies` | List accessible companies |
| `POST` | `/api/companies/select` | Select active company |
| `GET` | `/api/users` | List permitted users |
| `GET` | `/api/tasks` | List own or company tasks |

### Active-company endpoints

These routes require a valid active company and pass through the `company.access` middleware.

| Module | Main endpoints |
|---|---|
| Search | `/api/search` |
| Analytics | `/api/analytics` |
| Audit trail | `/api/activities` |
| Clients | `/api/clients` |
| Templates | `/api/document-templates` |
| Template versions | `/api/document-templates/{id}/versions` |
| Documents | `/api/documents` |
| PDF download | `/api/documents/download/{id}` |

Run the following command for the authoritative route list:

```bash
php artisan route:list --path=api
```

## Authentication Example

### Login request

```http
POST /api/login
Content-Type: application/json
```

```json
{
  "email": "admin@example.com",
  "password": "Nuqoosh@Local2026",
  "device_name": "crm-web"
}
```

Use the returned token on protected requests:

```http
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

## Standard API Response

Core Professional V2 endpoints use the following response envelope:

```json
{
  "status": true,
  "code": 200,
  "message": "Request completed successfully.",
  "data": {},
  "errors": null,
  "meta": {}
}
```

Validation and authorization errors return an appropriate HTTP status code and error details.

## Dynamic Template Placeholders

Templates may use placeholders such as:

```text
{{client_name}}
{{client_email}}
{{client_phone}}
{{client_address}}
{{company_name}}
{{company_email}}
{{company_phone}}
{{company_address}}
{{contract_number}}
{{contract_date}}
{{delivery_date}}
{{amount}}
{{currency}}
```

Available replacements should remain synchronized between the template editor and the document-generation service.

## Testing

Run the full test suite:

```bash
php artisan test
```

Run only the Professional V2 security suite:

```bash
php artisan test --filter=ProfessionalCrmSecurityTest
```

The included security feature tests cover critical cases such as:

- Active-company selection
- Unauthorized company switching
- Cross-company client isolation
- Inactive-user login rejection

Before production deployment, also test the complete frontend-to-backend workflow, PDF rendering, role matrix and database backup restoration.

## Updating an Existing Production Installation

Always back up the database and uploaded files before deployment.

```bash
php artisan down
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan up
```

Important production rules:

- Do **not** replace the existing `.env`
- Do **not** run `php artisan key:generate` on an existing live installation
- Do **not** run the general `DatabaseSeeder` on an existing production database
- Keep `APP_DEBUG=false`
- Keep the Laravel document root pointed to the `public` directory
- Confirm write permissions for `storage` and `bootstrap/cache`

## Recommended Production Environment

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
FRONTEND_URL=https://crm.example.com
LOG_LEVEL=warning
QUEUE_CONNECTION=database
CACHE_STORE=file
```

For larger installations, Redis may replace file/database caching and queues after configuration and testing.

## Project Structure

```text
app/
├── Http/
│   ├── Controllers/Api/
│   └── Middleware/
├── Models/
├── Services/
└── Support/

database/
├── migrations/
└── seeders/

resources/views/pdf/
routes/api.php
tests/Feature/
```

Notable V2 components:

```text
app/Http/Middleware/CheckCompanyAccess.php
app/Services/ActivityLogger.php
app/Support/ApiResponse.php
app/Models/DocumentTemplateVersion.php
tests/Feature/ProfessionalCrmSecurityTest.php
```

## Development Commands

```bash
# Clear all cached configuration
php artisan optimize:clear

# Show API routes
php artisan route:list --path=api

# Reset Spatie permission cache
php artisan permission:cache-reset

# Run queued jobs
php artisan queue:work

# Run code formatting
./vendor/bin/pint

# Run tests
php artisan test
```

## Security Checklist

Before each production release, verify:

- `.env` is not tracked by Git
- Production debug mode is disabled
- No default or shared passwords remain
- Database and uploaded-file backups exist
- Company A cannot access Company B records by changing an ID
- User roles and permissions match the approved matrix
- Login rate limiting is operational
- Inactive users cannot sign in
- Uploaded files and generated documents are not publicly exposed without authorization
- Dependencies have no unresolved critical vulnerabilities

## Release Information

### Professional V2 — `2.0.0`

Major improvements include:

- Fixed company-selection flow
- Granular role and permission matrix
- Stronger company-level record isolation
- Complete client lifecycle
- Template duplication, archive, restore and version history
- Document approval and safer contract numbering
- Global search and audit trail
- User activation lifecycle and session revocation
- Production-safe demo password handling
- Security-focused feature tests

The repository contains a rollback tag created before the V2 upgrade:

```text
backup-before-professional-v2-2026-08-03
```

To inspect the previous release without changing the current branch:

```bash
git show backup-before-professional-v2-2026-08-03:README.md
```

---

**Nuqoosh CRM Professional V2**  
Backend maintained for Nuqoosh's multi-company document and workflow operations.
