# StockPilot

**Inventory and business operations management across web and Android.**

StockPilot is a multi-business inventory and operations platform built with a Laravel REST API and a Flutter client. It brings product catalogues, stock control, purchasing, sales, contacts, team access and operational reporting into one workspace.

| | |
|---|---|
| Web application | https://stockpilot-web-two.vercel.app |
| API health | https://stockpilot-api-mike.onrender.com/up |
| Source code | https://github.com/mikeisresilient/stockpilot |

> **Demo environment:** The live application is hosted on free-tier services for portfolio demonstration. The API may take time to wake after inactivity, and the hosting plan has resource limits. Do not use this deployment for critical business operations or sensitive production data.

## Download StockPilot for Android

**[Download StockPilot Android v1.0.0 (APK)](https://github.com/mikeisresilient/stockpilot/releases/latest/download/StockPilot-Android-v1.0.0.apk)**

Install the APK on an Android device to experience the application with the live StockPilot API. An internet connection is required.
## Product capabilities

- **Authentication and onboarding:** account registration, login, token-based API access, business creation and business selection.
- **Multi-business access:** users can belong to businesses with a business-specific role and active/suspended membership.
- **Team administration:** business invitations, staff membership management, role assignment and permission management.
- **Product catalogue:** products, SKUs, categories, prices, units and product status.
- **Inventory control:** stock locations, balances, movement history, stock receiving, adjustments, transfers and reorder thresholds.
- **Purchasing:** supplier-linked purchase orders, receipts and purchase payments.
- **Sales:** checkout, customer association, payment recording and sales history.
- **Contacts:** customer and supplier records.
- **Dashboard and reporting:** permission-aware business metrics, recent sales, low-stock counts, open purchases and report exports.
- **Settings:** view account, business and membership information. Editing profile and business settings is not currently exposed in the app.

## Technology

| Layer | Technologies |
|---|---|
| Backend | PHP 8.5, Laravel 13, Laravel Sanctum |
| Database | PostgreSQL |
| Mobile and web client | Flutter, Dart |
| Client state | Riverpod |
| Navigation | GoRouter |
| HTTP | Dio |
| Local credential storage | flutter_secure_storage |
| API hosting | Render (Docker, Apache, PHP) |
| Database hosting | Neon PostgreSQL |
| Web hosting | Vercel (static Flutter Web build) |

## Architecture

StockPilot uses an API-first, feature-oriented architecture.

```mermaid
flowchart TB
    subgraph Clients
        WEB[Flutter Web]
        AND[Flutter Android]
    end

    WEB -->|HTTPS JSON /api| API
    AND -->|HTTPS JSON /api| API

    subgraph Server["Laravel API on Render"]
        AUTH[Sanctum authentication]
        ROUTES[HTTP controllers]
        SERVICES[Business domain services]
        ACCESS[Business membership and permissions]
        ROUTES --> AUTH
        ROUTES --> SERVICES
        SERVICES --> ACCESS
    end

    SERVICES --> DB[(Neon PostgreSQL)]
    MIGRATOR[Migration connection] --> DB
```

### Backend organization

- **Controllers** handle HTTP input, validation and response formatting.
- **Business services** contain domain operations for inventory, products, purchasing, sales, reporting, customers, suppliers, team management and dashboard summaries.
- **Business membership and permissions** scope access to the selected business and the permissions granted to the member's role.
- **PostgreSQL** stores business, membership, catalogue, stock, purchase and sales records.

### Flutter organization

The client is organized by product feature. Features separate their application/state logic, data access, domain models and presentation screens where applicable. Shared infrastructure contains API configuration, Dio networking, providers and secure token storage.

```text
mobile/lib/
├── app/                 # App composition, routing, shell and theme
├── core/
│   ├── config/          # Compile-time API configuration
│   ├── network/         # Dio API client
│   ├── providers/       # Shared providers
│   └── storage/         # Token and selected-business storage
└── features/
    ├── auth/
    ├── dashboard/
    ├── products/
    ├── inventory/
    ├── purchases/
    ├── sales/
    ├── customers/
    ├── suppliers/
    ├── reports/
    ├── team/
    ├── settings/
    └── shared/
```

## Important engineering decisions

### Business-scoped authorization

A user does not gain access to a business simply by knowing its ID. Protected business operations verify an active membership and resolve the permission through the role assigned within that business. Roles and permissions are associated with the business, rather than treated as one global role for the entire account.

### Separate database credentials

The backend defines separate PostgreSQL connections for the application and migrations:

- `pgsql` is the runtime connection and uses a restricted application account.
- `pgsql_migrator` is used for schema migrations and has the additional schema privileges required to create and alter database objects.

This keeps routine application queries separate from schema-changing operations.

### Transactional stock operations

Purchase and sales operations use database transactions so related records are committed together. Stock-sensitive operations use locking and business-scoped lookups to reduce the chance of inconsistent inventory when concurrent requests affect the same records.

### Explicit API environment configuration

The Flutter client reads `API_BASE_URL` at build time. The same source can target a local API or a deployed API without editing Dart files:

```powershell
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api
```

## Run locally

### Prerequisites

- PHP 8.3 or later with PostgreSQL support enabled
- Composer
- PostgreSQL
- Flutter SDK compatible with Dart 3.14.4 or later
- Android toolchain for Android builds

### 1. Clone the project

```bash
git clone https://github.com/mikeisresilient/stockpilot.git
cd stockpilot
```

### 2. Configure the Laravel API

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Configure the PostgreSQL values in `.env`. The supplied example uses separate database users:

- `DB_USERNAME` and `DB_PASSWORD` for the application connection.
- `MIGRATOR_DB_USERNAME` and `MIGRATOR_DB_PASSWORD` for schema migrations.

Create the database and provision the two PostgreSQL roles with the appropriate privileges before continuing. The application role needs normal data access; the migration role needs the schema privileges required by Laravel migrations. Keep passwords in local environment variables and never commit `.env`.

Run migrations with the migration connection, then seed the permission catalogue:

```bash
php artisan migrate --database=pgsql_migrator
php artisan db:seed --database=pgsql --force
```

Start the API:

```bash
php artisan serve
```

The local API is available at `http://127.0.0.1:8000`; the API prefix is `/api`.

### 3. Run the Flutter client

Open another terminal:

```bash
cd mobile
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api
```

For an Android emulator, use the host machine's emulator-reachable address (commonly `10.0.2.2`) instead of `127.0.0.1`. For a physical device, use an API address reachable from that device.

## Tests and quality checks

Run backend tests:

```bash
cd backend
php artisan test
```

Run Flutter tests and static analysis:

```bash
cd mobile
flutter test
flutter analyze
```

The latest recorded development validation completed **345 backend tests** with **1,405 assertions**, and **64 Flutter tests** passed. Flutter static analysis also completed without issues at that validation point. Re-run the commands above against the current checkout before relying on those historical results.

## Build release artifacts

Always supply the API URL at build time so the released client points to the intended environment.

### Flutter Web

```powershell
cd mobile
$api = "https://stockpilot-api-mike.onrender.com/api"
flutter build web --release "--dart-define=API_BASE_URL=$api"
```

The static site output is written to `mobile/build/web`.

### Android APK and App Bundle

```powershell
cd mobile
$api = "https://stockpilot-api-mike.onrender.com/api"
flutter build apk --release "--dart-define=API_BASE_URL=$api"
flutter build appbundle --release "--dart-define=API_BASE_URL=$api"
```

Release signing must be configured locally. Keep the upload keystore and `key.properties` out of version control.

## Deployment overview

- **Laravel API:** Dockerized PHP/Apache service on Render.
- **Database:** Neon PostgreSQL, with distinct runtime and migration connection strings.
- **Flutter Web:** compiled static output deployed to Vercel.
- **CORS:** set `CORS_ALLOWED_ORIGINS` on the API service to the exact deployed web origin.

The deployment entrypoint runs database migrations, seeds the required permission catalogue and caches Laravel configuration before starting Apache. Production secrets (including `APP_KEY` and database URLs) belong in the hosting provider's environment configuration, not in source control.

## Current demo limitations

- The current hosting arrangement is intended for a portfolio demo, not a service with production uptime guarantees.
- Render's free web service may sleep after inactivity; the first request can be slower while it wakes.
- Outbound email delivery requires a real mail provider. The current Render blueprint configures the Laravel log mailer.
- The Settings screen is currently read-only for account, business and membership details.
- Profile and business update flows are not currently part of the exposed API.

## Repository layout

```text
stockpilot/
├── backend/             # Laravel REST API
├── mobile/              # Flutter web and Android client
├── render.yaml          # Render service blueprint
└── docs/
    └── PORTFOLIO_CASE_STUDY.md
```

## Project links

- Live web app: https://stockpilot-web-two.vercel.app
- API health endpoint: https://stockpilot-api-mike.onrender.com/up
- GitHub repository: https://github.com/mikeisresilient/stockpilot

---

Built as a full-stack product engineering project combining backend architecture, database design, Flutter application development, testing and cloud deployment.
