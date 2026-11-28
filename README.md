# Baytak | بيتك

Baytak is a rental marketplace for Jordan, built as a full-stack graduation project. It connects seekers with property owners and manages verified listings, rental requests, payments and communication inside the platform.

## Business model

- **Seeker:** browses verified listings, searches, requests bookings, pays, chats and reviews completed stays.
- **Owner:** submits identity and property ownership documents, manages listings and prices, responds to bookings and receives payouts.
- **Admin:** reviews verifications, manages accounts and listings, monitors transactions, moderation and platform settings.

The default commission is 5% of the booking amount after owner-funded discounts, deducted from the owner's proceeds. The owner has 24 hours to respond, and the seeker has 30 minutes to pay after approval. Payouts become due 24 hours after check-in by default. Payments, refunds and payouts are simulated; no real money is transferred.

## Stack and architecture

PHP 8.3, Laravel 12, MariaDB (MySQL driver), Laravel Sanctum, Laravel Socialite, Gmail SMTP and local Ollama (`qwen3.5:4b`). The project is a single Laravel application (Traditional Monolith) using MVC and services for business logic.

```text
routes/             HTTP endpoints, grouped by feature
app/Http/           Controllers, validation, middleware and JSON resources
app/Services/       Business rules and multi-step operations
app/Models/         Eloquent models, relationships and reusable queries
app/Support/        Shared response, password and money helpers
app/Jobs/           Background jobs
app/Console/        Admin creation and scheduled tasks
config/             Application settings
database/          Migrations, factories and seeders
resources/          Blade, JavaScript and CSS for the frontend
tests/             Automated feature tests
```

A typical request follows `Route -> Middleware -> Controller -> Service (when needed) -> Model -> JSON response`. Simple operations can use Eloquent directly in a controller. Services are useful when rules, transactions or multiple models are involved.

## Local setup (Windows / PowerShell)

For an existing working installation, keep your `.env`, `APP_KEY`, `OTP_HASH_KEY` and database. The setup below is for a new local copy only.

1. Start MariaDB in XAMPP and create `baytak_db`.
2. In the project directory, run `composer install`, then `Copy-Item .env.example .env` if `.env` does not exist.
3. Set the local database credentials in `.env`. Run `php artisan key:generate` for a new installation. Generate an OTP key with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` and paste it into `OTP_HASH_KEY`.
4. Run `php artisan migrate` and `php artisan db:seed`. The catalog seeder creates the 12 governorates and base amenities without overwriting existing entries.
5. Run `php artisan baytak:create-admin` to create a verified admin when needed. Admin sign-in still requires an email OTP.

For email, use the existing SMTP configuration or set `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=465`, your Gmail address as `MAIL_USERNAME` and `MAIL_FROM_ADDRESS`, and a Google App Password as `MAIL_PASSWORD`. The sample `array` mailer does not deliver real email.

For Google OAuth, configure a Web application in Google Cloud and fill `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` locally. Use `http://127.0.0.1:8000` as the local origin and `http://127.0.0.1:8000/auth/google/callback` as the authorized redirect URI. Keep the same host throughout the browser session.

Do not commit `.env`, `.env.testing`, credentials or real user documents.

## Run the project

Start these commands in separate terminals:

```powershell
php artisan serve
php artisan queue:work database
php artisan schedule:work
```

Start Ollama locally if it is not already running. Install the model once with `ollama pull qwen3.5:4b` if needed. Check that Ollama is listening at `http://127.0.0.1:11434`.

Open `http://127.0.0.1:8000` for the backend landing page, or `/up` for the Laravel health check. Queue workers handle queued email and property publication jobs; the scheduler processes booking deadlines, payouts and pending search-alert email. After changing environment settings, clear the configuration cache and restart long-running processes if needed.

For Blade/frontend development, use `npm install` and `npm run dev` in another terminal when needed. Vite, Axios and Tailwind are retained for the next phase.

## API integration

The main API prefix is `/api/v1`. Send `Accept: application/json`. Protected API requests require `Authorization: Bearer <access_token>`.

| Feature | Representative endpoints |
| --- | --- |
| Authentication | `POST /auth/register`, `/auth/verify-email`, `/auth/login`, `/auth/logout` |
| Current user | `GET /user` |
| Catalog | `GET /locations`, `/amenities`, `/properties`, `/properties/{property}` |
| Owner listings | `POST /owner/properties`, `POST /owner/properties/{property}/submit` |
| Booking | `POST /bookings`, `POST /owner/bookings/{booking}/decision`, `POST /bookings/{booking}/pay` |
| Community | `GET /favorites`, `POST /bookings/{booking}/review` |
| Search | `POST /properties/match`, `POST /ai/search`, `GET /saved-searches` |
| Chat | `GET /conversations`, `POST /conversations/{conversation}/messages` |
| Notifications | `GET /notifications` |
| Dashboards | `GET /owner/dashboard`, `GET /admin/dashboard` |

The paths in this table are relative to `/api/v1`. Use `php artisan route:list --path=api/v1 -v` to see the complete list and middleware. The standard successful JSON response has `success`, `message` and `data`. Errors use `success`, `message` and `errors`. Login returns an access token and user data.

### Google sign-in (browser session)

Google routes are under `/auth/google`, **not** `/api/v1`. Navigate the browser to `GET /auth/google/redirect`; the callback verifies the Google identity and redirects to `GET /auth/google/session`. Keep the session cookie. Use same-origin POST requests with Laravel's CSRF protection (for example, Axios with the `XSRF-TOKEN` cookie and `X-XSRF-TOKEN` header).

- New account: `POST /auth/google/register` with `role` (`seeker` or `owner`), then `POST /auth/google/verify` with the email OTP (`code`).
- Already linked account: `POST /auth/google/login`.
- Existing password account: `POST /auth/google/link` with the existing Baytak password.

Google identity is read from the server session, not supplied by the client. A successful completion issues a Sanctum token; matching email alone does not link accounts. Google sign-in is not available to admins. The browser identity session expires after 10 minutes.

## Tests

Use the separate MariaDB test database `baytak_test_db` and the database account `baytak_test@127.0.0.1`, with privileges restricted to that database. Configure `.env.testing` with its credentials and a testing application key. `phpunit.xml` forces the test database, driver and username. Tests use an array mailer, synchronous queue and array session/cache.

```powershell
php artisan config:clear
php artisan test
```

The feature tests cover authentication, authorization, Google registration and linking, property visibility, booking and payments, reviews, moderation, matching and dashboards. They mock external AI and Google responses where appropriate. Never run `migrate:fresh` against the development database.

## Current scope

The backend is implemented for local development and frontend integration. Phone number storage is implemented; SMS verification and OCR are not. Identity and ownership documents are reviewed manually by the admin. Chat uses HTTP requests/polling rather than WebSockets. The full frontend and final end-to-end demo are separate next steps.
