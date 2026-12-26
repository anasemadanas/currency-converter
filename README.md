# Smart Currency Converter (PHP + MySQL)

A procedural PHP currency converter with public live conversion, browser-local
guest history, account conversion history, login, registration, and an admin
area. Supported currencies are configured in `config.php` (USD, EUR, GBP, JPY,
CAD, and JOD by default).

## Requirements

- XAMPP 8.2 (PHP 8.2 + MariaDB/MySQL), installed at `C:\xampp`
- Internet access for the exchange-rate provider
- PHP cURL and OpenSSL extensions enabled

## Configuration

`config.php` reads the database settings from `DB_HOST`, `DB_PORT`,
`DB_USERNAME`, `DB_PASSWORD`, and `DB_NAME` environment variables. Defaults are
`localhost:3306`, `root`, an empty password, and `smart_currency`.

The converter uses the public `open.er-api.com` endpoint. It currently requires
no API key or other provider credential. The server caches the validated USD
rates until the provider's `time_next_update_unix` (or 30 minutes if the
provider omits it). If a refresh fails, the last validated cache may be used for
up to 24 hours; the UI labels this rate stale. Cache files are kept in PHP's
system temporary directory, not in the public web root. No hardcoded exchange
rates are used.

Email verification needs a working PHP `mail()` transport. Configure
`APP_BASE_URL` to the canonical public application URL and `MAIL_FROM` to a
valid sender address in the PHP process environment. On Windows/XAMPP, also
configure the PHP mail transport (for example, a trusted SMTP relay in the
XAMPP/PHP mail settings). Do not put SMTP passwords or API secrets in
`config.php` or frontend files. If mail is not configured, registration reports
a generic configuration error and does not create an account.

## Database setup

The current application database is `smart_currency`. **Do not run `setup.sql`
against an existing database**: it is only for an empty database. It defines
the base user/conversion schema and includes the email-verification columns
needed for new registrations. Existing installations must keep their current
data and schema. Verify that `users` has `email_verified_at`,
`verification_token_hash`, and `verification_expires` before enabling
registration; add only missing columns through a reviewed, non-destructive
migration. Existing subscription tables and entitlement rows are read, not
recreated or modified.

## Run locally

1. Start **MySQL** from the XAMPP Control Panel.
2. Set `APP_BASE_URL` (for example `http://localhost:8000`) and `MAIL_FROM` if
   you want to enable email registration.
3. From this folder, run:

   ```
   C:\xampp\php\php.exe -S localhost:8000
   ```

4. Open http://localhost:8000. The public converter is the default page; login
   is optional.

## Pages

| Page | Access | Purpose |
|---|---|---|
| `index.php` | Public | Live converter; guests use browser-local history |
| `login.php`, `register.php`, `verify.php`, `resend_verification.php` | Public | Account access and email verification |
| `forgot.php`, `reset.php` | Public | Password reset |
| `dashboard.php`, `profile.php`, `subscription.php` | Signed in | Account summary, profile, and configured plan details |
| `logs.php` | Public / signed in | Guest browser history or account history with filtering and pagination |
| `admin.php` | Admin | User management |

Account conversions retain the exchange rate and timestamp used at conversion
time in MySQL. Guest conversions stay in this browser's IndexedDB and are not
uploaded or merged into an account. The public converter remains available if
the database is unavailable.

## Security and behavior notes

- Prepared mysqli statements are used for database operations; HTML output is
  escaped and applicable forms use CSRF tokens.
- Login attempts are limited to five failed attempts per client IP in a
  15-minute window using lock-protected state in PHP's temporary directory.
- Email verification tokens are random, stored as SHA-256 hashes, and expire
  after 30 minutes. The verification token is sent by email and is never shown
  in the page.
- The existing demo password-reset flow still displays its reset link on
  screen; replace that behavior with an email transport before production use.
- Plan details and entitlement rows are read from the installed subscription
  tables. This application does not implement payment or plan changes.
- The current source tree does not include Gold or Crypto pages. Add links only
  when those public features are actually part of this deployment.
- Rates By [ExchangeRate-API](https://www.exchangerate-api.com) (provider terms
  link shown in the footer).
