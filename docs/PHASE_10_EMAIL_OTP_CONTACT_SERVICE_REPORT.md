# Phase 10 Addendum: Email OTP and Contact Service

## Implemented

- Registration creates an unverified account, issues a six-digit OTP, and directs the user to the verification screen. A successful registration OTP verifies the email and signs in the new user.
- Login checks the password first and sends a login OTP only for verified accounts. The account remains unauthenticated until the OTP is accepted. The session is regenerated when starting the challenge and again when authentication completes.
- Unverified accounts cannot sign in and do not receive a login OTP. Registration verification can be retried from its pending verification flow.
- Settings email changes require an OTP sent to the new address. Existing email verification middleware protects financial pages.
- The OTP email identifies the purpose, states the five-minute expiry, and warns recipients not to share the code. SMTP failures show a generic retry message and are not logged with SMTP details or OTP values.
- Contact Service links to `mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu`. The UI explains that email is only sent after the user submits it from their own mail application.

## OTP security

- OTPs are generated with a cryptographically secure random source and stored only as password hashes.
- Challenges expire after five minutes, are single-use, and are invalidated when a replacement is issued.
- Verification is limited to five attempts; login is rate limited; registration and OTP delivery have per-IP/per-account limits. Resend has a 60-second cooldown and the delivery limiter caps sends per purpose and account.
- Challenge records are deleted by Laravel's `model:prune` schedule after expiry. The migration has a user foreign key with cascade deletion, a unique `(user_id, purpose)` constraint, and an expiry index.
- Passwords and OTP values are not included in rendered verification pages. Automated tests use `Mail::fake()`; no real email was sent during test runs.

## Database and environment

Added `email_otp_challenges` with `user_id`, `purpose`, `token_hash`, `expires_at`, `sent_at`, `consumed_at`, `attempts`, and timestamps. Migration `2026_12_15_164831_create_email_otp_challenges_table` ran successfully against the configured local SQLite database. It is additive and does not modify existing user or financial records. The schema uses Laravel column types and constraints supported by SQLite and PostgreSQL.

Configure mail through environment variables; no SMTP secret is stored in source:

- `MAIL_MAILER`
- `MAIL_HOST`
- `MAIL_PORT`
- `MAIL_SCHEME` (or the transport encryption setting used by the current Laravel mail config)
- `MAIL_USERNAME`
- `MAIL_PASSWORD` (keep this secret in the deployment environment)
- `MAIL_FROM_ADDRESS`
- `MAIL_FROM_NAME`

The configured sender should be `halo.dompetku@gmail.com` with sender name `DompetKu Support`. Its secret was not read or included in this report. Supabase and deployment were not changed.

## Password reset audit

This project has Laravel's `password_reset_tokens` table, and account deletion removes the current user's reset token. During the authentication audit, no password-reset routes, request/reset UI, or working password-reset flow were found. Therefore there was no existing reset flow to preserve or regression-test; this phase did not introduce one. A password reset flow remains an application limitation.

## Files added or changed

Added:

- `app/Enums/EmailOtpPurpose.php`
- `app/Livewire/Auth/OtpVerification.php`
- `app/Mail/AuthenticationOtpMail.php`
- `app/Models/EmailOtpChallenge.php`
- `app/Services/EmailOtpService.php`
- `database/factories/EmailOtpChallengeFactory.php`
- `database/migrations/2026_12_15_164831_create_email_otp_challenges_table.php`
- `resources/views/auth/verify-otp.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/auth/register.blade.php`
- `resources/views/livewire/auth/otp-verification.blade.php`
- `resources/views/mail/authentication-otp.blade.php`
- `tests/Feature/EmailOtpAuthenticationTest.php`
- `docs/PHASE_10_EMAIL_OTP_CONTACT_SERVICE_REPORT.md`

Updated:

- `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
- `app/Http/Controllers/Auth/RegisteredUserController.php`
- `app/Http/Controllers/SettingsController.php`
- `app/Livewire/Auth/LoginForm.php`
- `app/Livewire/Auth/RegisterForm.php`
- `app/Models/User.php`
- `resources/js/app.js`
- `resources/views/settings.blade.php`
- `routes/console.php`
- `routes/web.php`
- `tests/Feature/CategoryManagementTest.php`
- `tests/Feature/DompetKuFoundationTest.php`
- `tests/Feature/NavigationAndSettingsLayoutTest.php`
- `tests/Feature/SettingsManagementTest.php`

## Verification results

- `php artisan migrate --no-interaction`: passed; the OTP migration ran successfully.
- `php artisan migrate:status --no-interaction`: the OTP migration is marked `Ran`.
- `php artisan test --compact`: **111 passed, 910 assertions**.
- `npm.cmd run build`: passed; Vite built the production manifest and assets.
- Laravel Pint: passed on changed PHP files.
- PHP syntax check: no syntax errors in the changed PHP files.
- `composer validate --no-check-publish`: valid, with existing warnings about exact version constraints for `dompdf/dompdf` and `phpoffice/phpspreadsheet`.

## Manual Gmail verification

SMTP configuration was inspected without printing its password, but Gmail SMTP was **not retested** in this task. To verify delivery manually:

1. Ensure the environment contains the mail settings above, with the Gmail app password supplied privately as `MAIL_PASSWORD`.
2. Register with an email inbox you can access and confirm the message arrives from `DompetKu Support <halo.dompetku@gmail.com>`.
3. Check that the purpose and five-minute validity are clear; try an incorrect, expired, and already-used code, then test resend cooldown and replacement-code behavior.
4. Sign in with a verified account and confirm that the dashboard is unavailable before OTP verification and available after it.
5. Open Contact Service and confirm the email client opens with the support address and subject. The message is not sent until you submit it in that client.

This report does not claim that an actual Gmail message was sent or that the user's mail client opened successfully; those require manual verification on a configured device.
