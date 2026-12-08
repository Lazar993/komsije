# Upravnik Zgrade

Production-ready SaaS foundation for residential building management built with Laravel 13, PHP 8.4, Sanctum, Filament v4, queues, notifications, and a building-scoped multi-tenant domain model.

## What is implemented

- Building-based multi-tenancy using `building_id` context from `X-Building-Id` or request payload.
- Role-scoped memberships per building with `admin` and `tenant`, plus global `is_super_admin` support.
- Web portal language selection with Serbian as the default and English as an alternate persisted preference.
- Core domain entities: buildings, apartments, users, memberships, apartment occupancy, tickets, ticket comments, ticket status history, announcements, and announcement reads.
- API-first architecture with controllers, form requests, services, repositories, policies, events, listeners, and API resources.
- Filament admin panel for buildings, apartments, tickets, announcements, and users.
- Database and email notifications for ticket and announcement workflows.
- Queue-ready listeners and notifications for Redis-backed async execution.

## Architecture

### Domain model

- `buildings`: tenant root and future billing anchor.
- `apartments`: belong to buildings and include marketplace-ready flags.
- `building_user`: scoped membership table with per-building role.
- `companies` and `company_user`: optional business foundation with one company membership per user; membership status is independent of account status.
- `apartment_user`: apartment occupancy mapping for tenants.
- `tickets`: maintenance workflow with comments, attachments, status history, assignment, and priority.
- `announcements`: building-wide communications with read tracking.

Company ownership is nullable and does not itself grant building access. Managing a company-owned building requires a building manager assignment and an active membership in its active owning company; tenant and independent-building access remain separate. Application authorization denies hard and bulk deletion of companies and memberships, including for super admins. At the database level, deleting a company removes its memberships and unlinks its buildings, but preserves users and buildings.

Active platform super admins can manage companies in the existing admin panel. They can add existing eligible users and associate standalone, non-archived buildings only after all assigned managers have active memberships in that company. Company suspension preserves memberships, assignments and building subscription status; company-level operations and building association are audited. No transfers, detachments or permanent removals are provided.

Temporary membership suspension blocks company-building management without removing assignments; reactivation may restore access to those assignments. Permanent departure or transfer to another company must revoke the relevant manager assignments and synchronize building-scoped Spatie roles while preserving tenant roles and historical records. These mutation workflows are deferred to Phases 5 and 6; do not treat suspension alone as a permanent departure or transfer. Company billing is not yet implemented.

### Securing existing ticket attachments

Before deploying the authorization changes, block public HTTP access to `/storage/tickets/` at every web server, proxy, CDN, and object storage endpoint, and pause ticket attachment writes. Back up the database and both storage disks. Deploy the application, then run `php artisan tickets:secure-attachments` to copy and verify recorded public attachments on the private `local` disk. Missing or mismatched files abort verification; resolve errors and rerun until the command succeeds. Verify the public URL block and authorized private downloads, then run `php artisan tickets:secure-attachments --remove-public` to remove verified public copies. Audit unreferenced files, other replicas, backups and CDN caches separately; the command handles only recorded attachments on the configured disks. Keep the public URL block in place and resume writes only after verification. The command is rerunnable, but does not restore deleted public copies on rollback. A rollback to a version that expects public files requires a tested restoration from backups and must not reopen public access to protected attachments.

### Application layers

- `app/Repositories`: persistence abstraction for domain queries.
- `app/Services`: orchestration and business rules.
- `app/Events` + `app/Listeners`: side effects separated from write flows.
- `app/Http/Requests`: input validation.
- `app/Http/Resources`: consistent mobile-friendly responses.
- `app/Policies`: building-aware authorization.
- `app/Support/Tenancy/TenantContext`: resolved building context for each request.

### Admin panel

Filament resources are generated and then customized so admin writes use the same services and authorization rules as the API. Property managers only see their assigned buildings. Super admins see everything.

### Polls

- Informational polls contain one or more questions, each with at least two options. Residents select one answer per question and submit all answers together, once per poll.
- Enable **Decision-making poll** to require either a simple majority (strictly more than 50%) or a two-thirds majority (at least 2/3). The denominator is all currently active users with the tenant role in that building, including those who have not voted. Managers are not eligible voters.
- A decision question succeeds when an option reaches the required majority. The whole decision poll succeeds only when every question succeeds. Informational polls have no success/failure status.
- While voting is open, only turnout is shown, such as `6/15 residents voted`. Results and decision outcomes appear after the deadline or after the manager closes the poll by disabling **Active**.
- Questions, options, building, majority rules, and anonymity are locked after the first vote. Anonymous polls never expose voter identities.
- After voting closes, building managers and super admins can use **Download PDF** from the poll list or details. The localized A4 report includes the title, description, building, turnout, majority threshold, all question results, selected majority answers, and final outcome. Informational reports do not declare a decision, and no report lists voter identities.
- Run `php artisan migrate` when upgrading. Existing polls become single-question informational polls, preserving option and vote IDs.

## API surface

### Auth

- `POST /api/auth/login`
- `GET /api/auth/me`
- `POST /api/auth/logout`

### Buildings

- `GET /api/buildings`
- `POST /api/buildings`
- `GET /api/buildings/{building}`
- `PUT /api/buildings/{building}`

### Building-scoped endpoints

Supply `building_id` in the request or `X-Building-Id` in the headers.

- `GET /api/apartments`
- `POST /api/apartments`
- `GET /api/apartments/{apartment}`
- `PUT /api/apartments/{apartment}`
- `GET /api/tickets`
- `POST /api/tickets`
- `GET /api/tickets/{ticket}`
- `PUT /api/tickets/{ticket}`
- `POST /api/tickets/{ticket}/comments`
- `GET /api/announcements`
- `POST /api/announcements`
- `GET /api/announcements/{announcement}`
- `PUT /api/announcements/{announcement}`
- `POST /api/announcements/{announcement}/read`

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Recommended production configuration:

- Queue connection: `redis`
- Cache/session: Redis
- Database: MySQL 8 or PostgreSQL
- Mailer: SMTP or API provider
- File storage: S3-compatible storage for ticket attachments

## Demo accounts

After `php artisan migrate --seed`:

- Super Admin: `admin@upravnik.test` / `password`
- Manager: `manager@upravnik.test` / `password`
- Tenant: `tenant@upravnik.test` / `password`

Admin panel:

- `/admin`

## Future-ready extension points

- Apartments already include marketplace-related fields for listing enablement and external references.
- Buildings include a billing customer reference to support future Stripe subscription flows.
- Notifications are already event-driven and queueable, which keeps mobile push support additive rather than invasive.
- The API is decoupled from the admin UI, so mobile apps can consume the same domain services without refactoring.

## Tests

Run the test suite with:

```bash
php artisan test
```
