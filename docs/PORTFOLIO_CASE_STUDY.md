# StockPilot — Portfolio Case Study

> A multi-business inventory and operations platform with a Laravel API and a Flutter client for web and Android.

**Project type:** Full-stack product engineering  
**Role:** Product architecture, backend engineering, Flutter development, testing and deployment  
**Build period:** December 2026  
**Status:** Deployed portfolio demo

- **Live web app:** https://stockpilot-web-two.vercel.app
- **API:** https://stockpilot-api-mike.onrender.com
- **Source:** https://github.com/mikeisresilient/stockpilot

> **Demo note:** The current deployment uses free-tier hosting and is intended for demonstration. It does not have a production uptime guarantee. Use test data rather than sensitive business records.

## Overview

StockPilot is an inventory and business operations application designed to give a business one place to manage its catalogue, stock, suppliers, customers, purchases, sales, team access and operational reports.

I built the product as a separated client/API system: Laravel owns business rules and persistence, while Flutter provides a shared experience across browser and Android. The application supports multiple businesses per user, with access scoped by each business's membership and permissions.

## The problem being addressed

Small businesses can end up tracking products, stock changes, supplier orders and sales across separate spreadsheets or disconnected tools. That makes it harder to maintain a reliable view of stock and understand how purchasing and sales affect day-to-day operations.

StockPilot brings these workflows together. The goal is not just to store product records, but to keep catalogue, purchasing, stock movements and sales connected through consistent business rules.

## Product scope

### Business and access management

- Account registration and authentication.
- Business creation and business selection.
- Business-specific memberships and active/suspended member status.
- Default roles and permission assignments.
- Staff invitations, role changes and membership administration.

### Inventory and catalogue

- Product and category management.
- Stock locations and a default Main Store for each new business.
- Stock balances and movement history.
- Stock receipts, adjustments and transfers.
- Reorder levels and low-stock visibility.

### Purchasing, sales and contacts

- Supplier and customer records.
- Purchase orders with line items.
- Purchase receiving and payment recording.
- Sales checkout and payment recording.
- Business dashboard metrics and operational reports.
- CSV report exports.

### Client experience

The Flutter app provides onboarding, login, business setup and selection, then exposes the core business modules through a shared application shell. Web and Android use the same API contracts and compile-time API URL configuration.

## Architecture

```mermaid
flowchart TB
    subgraph Client["Flutter client"]
        WEB[Web]
        AND[Android]
        STATE[Riverpod state and feature modules]
        HTTP[Dio API client]
        WEB --> STATE
        AND --> STATE
        STATE --> HTTP
    end

    HTTP -->|HTTPS JSON /api| API

    subgraph Backend["Laravel API"]
        AUTH[Sanctum authentication]
        CONTROLLERS[Controllers and validation]
        SERVICES[Business domain services]
        POLICY[Membership and permission checks]
        AUTH --> CONTROLLERS
        CONTROLLERS --> SERVICES
        SERVICES --> POLICY
    end

    SERVICES --> PG[(Neon PostgreSQL)]
    MIG[Dedicated migration connection] --> PG
```

### Backend design

The Laravel backend keeps HTTP controllers focused on request validation and response formatting. Business operations are implemented in dedicated services, including inventory, product, purchase, sales, supplier, customer, membership, role, dashboard and reporting services.

Business records are scoped to a business. For protected operations, the backend checks that the actor has an active membership and resolves the permission attached to that member's role for the same business. This is important in a multi-business application: a user's access in one workspace must not automatically grant access in another.

### Flutter design

The client uses a feature-first structure. Features are separated into application/state, data, domain and presentation layers where the feature requires them. Shared infrastructure contains routing, app composition, API networking and secure storage.

- Riverpod coordinates application state and feature providers.
- GoRouter handles onboarding, authentication redirects and app navigation.
- Dio provides the HTTP client and attaches the stored bearer token to protected requests.
- flutter_secure_storage stores the authentication token and selected business identifier.

## Engineering decisions

### 1. Separate application and migration database roles

The backend defines two PostgreSQL connections. The runtime application account is restricted to normal data access, while the migration connection has the extra privileges required to change the schema.

This reduces the privileges available to routine application requests and makes schema changes an explicit deployment operation.

### 2. Keep business authorization in the domain boundary

Membership and permission checks are tied to the requested business. Staff role changes are also constrained: a member cannot grant a role with permissions they do not possess, and ordinary staff management cannot modify the Owner membership.

### 3. Treat stock changes as transactional operations

Purchases, receipts, sales and stock movements affect related records. The services use database transactions and row-level locking around critical operations so related state changes succeed or roll back together.

### 4. Preserve numeric precision

Money calculations are normalized to minor units (cents) before arithmetic, while fractional quantities are normalized to thousandths. This avoids relying on floating-point arithmetic for financial totals and stock quantities.

### 5. Reuse one Flutter client across platforms

The API URL is supplied through the `API_BASE_URL` compile-time define. This keeps the client source the same between local development and deployed environments, while the build selects the correct API endpoint.

## Deployment

| Component | Hosting | Purpose |
|---|---|---|
| Flutter Web | Vercel | Static web client |
| Laravel API | Render | Dockerized PHP/Apache API |
| PostgreSQL | Neon | Hosted relational database |

The API deployment uses separate runtime and migration database connection strings. The container entrypoint runs migrations, seeds the permission catalogue and caches Laravel configuration before Apache starts. The web origin is explicitly allowed by the API's CORS configuration.

### Production validation

The deployed web app was tested through the real API, including registration, login, workspace creation, dashboard, product and inventory workflows, suppliers, purchases, sales and reports. The production APK was installed on a physical Android device and login, dashboard and inventory were confirmed against the live API.

## Testing and quality

| Area | Result |
|---|---:|
| Laravel backend | 345 tests passed |
| Backend assertions | 1,405 |
| Flutter client | 64 tests passed |
| Flutter static analysis | Passed without reported issues |

These are the recorded results from the development validation run; re-run the current repository's test commands before using them as a fresh release certification.

## Deployment issue resolved

During first production workspace creation, the API returned a server error even though the web app, authentication and CORS preflight were working.

The investigation traced the failure to missing permission records in the hosted database. The schema migration created the permissions table, but the deployment entrypoint did not run the permission seeder. The role provisioner therefore had no permission catalogue from which to build the default business roles.

I updated the startup sequence to run the idempotent Laravel database seeder after migrations and before configuration caching. After redeployment, workspace creation succeeded and the full business workflow was tested again.

This was a useful deployment lesson: a healthy database schema does not guarantee that required reference data has been initialized.

## Outcome

StockPilot is deployed as a working web application and an Android release build. The project demonstrates end-to-end product engineering across:

- API and domain service design.
- Multi-business data and authorization boundaries.
- PostgreSQL schema and database role management.
- Transactional inventory, purchasing and sales workflows.
- Flutter application architecture and secure client authentication.
- Automated testing and static analysis.
- Docker-based API deployment and static web hosting.

No real-world revenue, time-saving or customer adoption figures are claimed; the project is a portfolio demonstration rather than a measured commercial rollout.

## Current limitations and next steps

- The Settings screen currently displays account, business and membership information but does not expose profile or business editing.
- Outbound email delivery needs a production mail provider; the current Render blueprint uses Laravel's log mailer.
- The current free-tier deployment is suitable for demos, not workloads that require uptime guarantees, predictable latency or production support.
- Further production hardening would include managed backups, monitoring and alerting, a paid hosting tier, and a configured transactional email provider.

## Screenshots to add

Add real screenshots from the deployed application before publishing this case study on a portfolio site:

1. Dashboard overview.
2. Product catalogue and inventory balances.
3. Purchase order and receiving flow.
4. Sales checkout and sales history.
5. Reports screen.
6. Android application on a physical device.

Do not use screenshots containing real customer data, email addresses, authentication tokens or other private information.
