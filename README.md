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

- New account: `POST /auth/google/register` with `role` (`seeker` or `owner`) and `phone`. Verified Gmail or Google Workspace accounts receive a token immediately; other Google-associated emails receive an OTP and must call `POST /auth/google/verify` with `code`. The session response includes `requires_otp`.
- Already linked account: `POST /auth/google/login`.
- Existing password account: `POST /auth/google/link` with the existing Baytak password.

Google identity is read from the server session, not supplied by the client. A successful completion issues a Sanctum token; matching email alone does not link accounts. Google sign-in is not available to admins. The browser identity session expires after 10 minutes.

### Real-time chat

Install the frontend dependencies with `npm install`. Set `BROADCAST_CONNECTION=reverb` and generate `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` locally (never commit the secret). Use the Reverb settings in `.env.example`. Start `php artisan reverb:start --host=127.0.0.1 --port=8080` in a separate terminal and run Vite when integrating the frontend.

The chat REST endpoints are unchanged. After a conversation is created, a message passes moderation, a reaction changes, or a conversation opens/closes, `ConversationUpdated` broadcasts to the two participants' private inbox channels after the database commit. The event contains only the conversation ID, not message text. The frontend uses the existing authorized API to refresh the affected conversation and inbox on an event or reconnection, rather than polling continuously. A failed broadcast does not undo the saved message. Blocked and failed messages do not emit an event.

The browser helper `connectChat(accessToken, userId, onUpdate)` in `resources/js/echo.js` authorizes its private inbox via `/api/v1/broadcasting/auth` using the Sanctum token. The callback receives the conversation ID (or `null` after subscription/reconnection). Disconnect the returned Echo instance at logout. This helper is ready for the Makan interface integration; it does not create the chat UI.

## Tests

Use the separate MariaDB test database `baytak_test_db` and the database account `baytak_test@127.0.0.1`, with privileges restricted to that database. Configure `.env.testing` with its credentials and a testing application key. `phpunit.xml` forces the test database, driver and username. Tests use an array mailer, synchronous queue and array session/cache.

```powershell
php artisan config:clear
php artisan test
```

The feature tests cover authentication, authorization, Google registration and linking, property visibility, booking and payments, reviews, moderation, matching and dashboards. They mock external AI and Google responses where appropriate. Never run `migrate:fresh` against the development database.

## Current scope

The backend is implemented for local development and frontend integration. Phone number storage is implemented; SMS verification and OCR are not. Identity and ownership documents are reviewed manually by the admin. Chat uses the REST API for commands and data, with Reverb and Echo for real-time update events. The full frontend and final end-to-end demo are separate next steps.

### Account experience

Choose a seeker or owner account before registration (`/register?role=seeker` or `role=owner`). The email OTP appears in a Bootstrap modal. Passwords created through registration, reset, and profile settings require at least 12 characters, with the existing 72-byte bcrypt limit. A confirmation field is not required in browser forms. The trusted admin CLI still confirms the password because its input is hidden.

Google's verified identity determines whether to sign in, register, or link an existing account. Existing unlinked accounts must confirm their current password once; new Google accounts require role and phone selection after OAuth. Baytak sends an additional OTP only for emails for which Google is not authoritative. New seekers enter `/discover`; new owners enter `/owner/verification`. Returning seekers enter `/bookings`, returning owners enter `/owner` (or `/owner/verification` when identity verification is missing or needs attention), and admins enter `/admin`. The role also determines the profile destination (`/seeker/profile`, `/owner/profile`, `/admin/profile`). The shared Blade layouts reuse Bootstrap Icons and the single language switch. The profile API only accesses the current authenticated user: `GET/PATCH /api/v1/user/profile`, `GET/POST/DELETE /api/v1/user/profile/avatar`, and `PATCH /api/v1/user/profile/password`. Profile photos are stored privately; the email address is read-only. Phone numbers are not OTP-verified yet. Changing a password revokes the existing tokens. Navigation badges count unread notifications and unread conversations on page load and refresh after read operations.

### Maps and navigation

Install dependencies with `npm.cmd install` on Windows. MapLibre GL JS is pinned to 6.20.0 (includes the fix for GHSA-jrc7-96c5-q579). The v6 module uses an explicit Vite worker URL and built-in RTL text rendering; a WebGL2-capable browser is required. Use `npm.cmd run build`. MapLibre loads the OpenFreeMap Liberty style on demand. Owner map clicks and explicit place searches use Photon reverse/forward geocoding through the rate-limited Laravel places endpoint, as in Makan; the lookup sends the selected coordinates or place query to Photon and matches returned names against the existing active Baytak location catalog. No locations are automatically created. The governorate and district fields are below the map. Registered districts use the existing location ID; uncataloged districts are preserved in the written address. Check the suggested address before saving; manual fields remain usable if the service is unavailable. Catalog coordinates must be recorded by the administrator. Published listings display the exact map pin selected by the owner. The written address remains restricted to confirmed bookings and authorized staff. Discover and saved-search matching both use the property pin for distance filters. Owner coordinates are hidden form data. The unused property capacity, house-rules, included-services and arrival-instructions fields and booking guest count have been removed from the schema and API. New properties use the existing default check-in and check-out times. The booking calendar derives the rental duration from selected dates and uses the public calendar endpoint (date ranges only) to show unavailable nights. The server rechecks availability and prices when a booking is submitted. Apply the removal migration with `php artisan migrate`. Run `node --test tests/Frontend/*.test.js` for pure map/geocoding checks.

Seeker login opens My bookings. The old `/seeker` URL redirects to `/bookings`. The navbar has AI search, favorites and saved-search shortcuts; reviews are in the account menu. The owner/admin workspaces share Makan's collapsible sidebar pattern.
