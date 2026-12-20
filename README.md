# Queue Management System

A small queue system for one service center with one counter. Customers take a ticket and watch their place in line. Staff log in and call people one at a time.

Built with a Laravel 13 API (Sanctum for staff login), a React + Vite frontend, and PostgreSQL.

## Running it locally

You'll need PHP 8.4, Composer, Node 20+ and PostgreSQL.

**1. Create the database**

```sql
CREATE DATABASE queue_management;
```

**2. Backend**

```powershell
cd backend
copy .env.example .env
composer install
php artisan key:generate
```

Open `.env` and set `DB_PASSWORD` (and the other `DB_*` values if yours differ). Then:

```powershell
php artisan migrate --seed
php artisan serve
```

The API runs at http://127.0.0.1:8000/api. To wipe everything and start over, run:

```powershell
php artisan migrate:fresh --seed
```

**3. Frontend**

```powershell
cd frontend
npm install
npm run dev
```

The app opens at http://localhost:5173. `frontend/.env` is already in the repo and contains `VITE_API_URL=http://127.0.0.1:8000/api`; edit it if your backend runs on another host or port. If the file is missing, the app falls back to `http://127.0.0.1:8000/api`.

## Staff login

- Email: `staff@example.com`
- Password: `password`

This account comes from the seeder.

## Pages

- `/` customer page: enter a name, get a ticket
- `/staff/login` staff login
- `/staff` staff dashboard (needs login)

Both the customer page and the dashboard refresh themselves every 4 seconds.

## How the queue works

- The ticket number is the database id, so numbers are generated in order by the database sequence. They are not reset each day.
- "Call next" always picks the waiting ticket with the lowest number.
- Only one ticket can be serving at a time. If someone is already being served, calling next returns 409. If nobody is waiting, it returns 422.
- A serving ticket can be completed or skipped. Both leave the queue for good.
- Any other status change (for example completing a waiting ticket, or touching a finished one) is rejected with 422.
- The "people ahead" count is the number of waiting or serving tickets with a lower number than yours. It is 0 once your own ticket is being served or done.

The one-serving rule is also enforced in the database with a partial unique index on `status` where `status = 'serving'`. "Call next", complete and skip each run in a transaction with a row lock, so two staff clicking at the same time can't leave the queue in a bad state.

## Assumptions

- One center, one counter, one kind of staff user.
- Skip means a no-show for the customer being served right now. I didn't allow skipping people who are still waiting.
- Staff can't create accounts from the UI. The single account comes from the seeder.

## Not done / known limitations

- Updates use polling, not WebSockets. I didn't attempt the WebSocket bonus.
- The login token is stored in `localStorage`. That's fine for this exercise, but an httpOnly cookie would be safer in production.
- No rate limiting on login.
- Ticket numbers keep counting up and are never reset.

## API

Staff endpoints need `Authorization: Bearer <token>` from `/api/login`.

| Method | Endpoint | Auth | What it does |
|---|---|---|---|
| POST | `/api/tickets` | no | Create a ticket from `customer_name` |
| GET | `/api/tickets/{id}` | no | Ticket status and how many are ahead |
| POST | `/api/login` | no | Returns a token |
| POST | `/api/logout` | yes | Revokes the current token |
| GET | `/api/staff/tickets` | yes | Tickets grouped by status |
| POST | `/api/staff/tickets/call-next` | yes | Serve the next waiting ticket |
| POST | `/api/staff/tickets/{id}/complete` | yes | Complete the serving ticket |
| POST | `/api/staff/tickets/{id}/skip` | yes | Skip the serving ticket |

Errors: 401 no/invalid token, 404 not found, 405 wrong HTTP method, 409 someone is already being served, 422 validation error, invalid status change or empty queue.

## Tests

```powershell
cd backend
php artisan test
```

The tests use Laravel's in-memory SQLite configuration (`backend/phpunit.xml`), so no separate test database needs to be created. They cover ticket numbering and the ahead count, validation, login/logout, FIFO call-next, one-serving enforcement, complete/skip transitions, the grouped staff listing, 404 handling and the database constraint. For the frontend, `npm run lint` and `npm run build` both pass.

## Layout

```text
backend/   Laravel API (routes/api.php, app/Enums/TicketStatus.php, tests/Feature)
frontend/  React app (src/api.js, src/pages, src/components/ProtectedRoute.jsx)
```
