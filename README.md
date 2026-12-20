# Queue Management System

A single-center, single-counter queue management system.

- **Backend:** Laravel 13 JSON API + Laravel Sanctum (token auth) — `backend/`
- **Frontend:** React 19 + Vite SPA (React Router) — `frontend/`
- **Database:** PostgreSQL 18

Customers take a ticket and watch their position. Staff log in to call the next
customer, mark them completed, or skip them. UIs refresh automatically every 4s.

## Requirements

- PHP 8.4+, Composer 2
- PostgreSQL 18 (13+ should work)
- Node.js 20+, npm

## Setup

### 1. Database

```sql
CREATE DATABASE queue_management;
```

### 2. Backend

```powershell
cd backend
copy .env.example .env
composer install
php artisan key:generate
# Edit .env and set DB_PASSWORD (and other DB_* values if needed)
php artisan migrate --seed
php artisan serve
```

API runs at `http://127.0.0.1:8000/api`.

Fresh reset (drops all data and re-seeds the staff account):

```powershell
php artisan migrate:fresh --seed
```

Seeded staff account:

- Email: `staff@example.com`
- Password: `password`

### 3. Frontend

```powershell
cd frontend
npm install
npm run dev
```

Vite serves at `http://localhost:5173`. `frontend/.env` already contains:

```dotenv
VITE_API_URL=http://127.0.0.1:8000/api
```

Change it if the backend runs on another host/port.

## URLs

| Page | URL |
|---|---|
| Customer ticket page | `/` |
| Staff login | `/staff/login` |
| Staff dashboard (protected) | `/staff` |

## API

All responses are JSON. Authenticated endpoints expect `Authorization: Bearer <token>`.
Validation errors return `422` with `message` + `errors`.

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| POST | `/api/tickets` | No | Create ticket `{ "customer_name": "..." }` → `201` |
| GET | `/api/tickets/{ticket}` | No | Ticket details + `ahead` count → `200` / `404` |
| POST | `/api/login` | No | `{ "email", "password" }` → token |
| POST | `/api/logout` | Yes | Revoke current token |
| GET | `/api/staff/tickets` | Yes | Tickets grouped by `waiting`, `serving`, `completed`, `skipped` |
| POST | `/api/staff/tickets/call-next` | Yes | Move next waiting ticket (FIFO) to `serving` |
| POST | `/api/staff/tickets/{ticket}/complete` | Yes | Mark serving ticket `completed` |
| POST | `/api/staff/tickets/{ticket}/skip` | Yes | Mark serving ticket `skipped` |

Error codes:

- `401` — missing/invalid token
- `404` — ticket or route not found
- `405` — HTTP method not allowed
- `409` — cannot call next because a ticket is already being served
- `422` — validation error / invalid status transition / empty queue

## Queue Rules & Assumptions

1. **Ticket numbers** are automatic and sequential (DB auto-increment `id`,
   displayed as `#16`). They are never reused or reset daily.
2. **One center, one counter, one staff role** — no multi-center, multi-counter,
   or role management.
3. **State machine:**
   - `waiting → serving` (only via Call Next)
   - `serving → completed` (Complete)
   - `serving → skipped` (Skip)
   - `completed` and `skipped` are terminal.
   Any other transition returns `422`.
4. **FIFO:** Call Next always serves the waiting ticket with the lowest id.
5. **Only one ticket is `serving` at a time.** Call Next returns `409` while
   someone is being served, and `422` when nobody is waiting.
6. **Complete/Skip apply only to the currently serving ticket.** Skip is used
   for a no-show of the customer currently being served; waiting tickets cannot
   be skipped or completed directly.
7. **Customers ahead** = number of `waiting` or `serving` tickets with a lower
   id than yours. It is `0` while yours is serving or after it is finished.
   Completed/skipped tickets leave the waiting queue and are not counted.
8. **Live updates** use polling every 4 seconds on both pages (within the
   required 3–5 second window). WebSockets were optional and are **not**
   implemented.
9. **Auth:** Sanctum personal access tokens; the token is kept in
   `localStorage` and a `401` redirects staff back to the login page.

### Concurrency / data integrity

- Status values, transition guards, and length limits are enforced both in the
  app (`TicketStatus` enum + validation) and in PostgreSQL (check constraints,
  `varchar(100)`).
- `callNext()` runs in a transaction and locks the selected waiting row with
  `FOR UPDATE`.
- A PostgreSQL partial unique index
  `tickets_one_serving ON tickets(status) WHERE status = 'serving'` guarantees
  at the database level that two tickets can never be `serving` simultaneously,
  even under concurrent requests; a unique violation is returned as `409`.
- Complete/Skip also run in a transaction with a row lock, so concurrent clicks
  cannot produce an invalid/overwritten transition.

## Database schema (`tickets`)

| Column | Type | Notes |
|---|---|---|
| `id` | `bigint` identity PK | Also the ticket number |
| `customer_name` | `varchar(100)` | Required, trimmed, 1–100 chars |
| `status` | `varchar(255)` | Default `waiting`; check constraint for the 4 statuses |
| `created_at` / `updated_at` | timestamps | |

Indexes: primary key `(id)`, `(status, id)` for queue queries, partial unique
`(status) WHERE status = 'serving'`.

## Tests

```powershell
cd backend
php artisan test
```

Feature tests cover: sequential numbering and `ahead` calculation, input
validation (including non-string values), name trimming, auth-required staff
endpoints, login/logout token flow, FIFO call-next, single-serving enforcement,
complete/skip rules, terminal-state blocking, grouped staff listing, 404 for
unknown/invalid ticket ids, and the DB unique index against two serving tickets.

Lint/build the frontend:

```powershell
cd frontend
npm run lint
npm run build
```

## Project structure

```text
backend/
  app/Enums/TicketStatus.php          # statuses + transition guard
  app/Http/Controllers/Api/           # TicketController, AuthController, StaffTicketController
  app/Http/Requests/                  # StoreTicketRequest, LoginRequest
  app/Models/Ticket.php, User.php
  database/migrations/                # users, tickets (constraints + indexes)
  database/seeders/                   # StaffUserSeeder
  routes/api.php                      # API routes
  tests/Feature/QueueRulesTest.php    # queue rule tests
frontend/
  src/api.js                          # fetch wrapper + token storage
  src/components/ProtectedRoute.jsx   # /staff guard
  src/pages/CustomerPage.jsx          # customer ticket + polling
  src/pages/StaffLoginPage.jsx        # staff login
  src/pages/StaffDashboardPage.jsx    # grouped board + actions + polling
  src/App.jsx, src/index.css
```

## Not Implemented (out of scope)

Multiple centers/counters, staff roles/permissions, notifications, analytics
dashboards, WebSockets, rate limiting, and deployment configuration.
