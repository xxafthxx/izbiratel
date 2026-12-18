# Izbiratel (Избирател)

**Izbiratel** is a Bulgarian public-opinion platform: weekly polls on current affairs, video analyses,
a subscriber-only news video feed and an archive of how the public voted. It runs in production at
[izbiratel.bg](https://izbiratel.bg). The interface is in Bulgarian by design.

![Home page](docs/izbiratel-home.webp)

<img src="docs/izbiratel-mobile.webp" alt="Mobile view" width="280">

## Features

**Polls**
- Weekly questions with coloured answer bars, live percentages and share-ready Open Graph pages.
- Anonymous voting without an account (one vote per poll per browser, via a hashed cookie);
  visitors can change or remove their vote. Registered users vote with their account.
- Automatic archiving at 20:00 Europe/Sofia when a poll closes; archive page with past results.
- Weekly e-mail digest of closed polls, sent through a batched queue by cron.

**Analyses („Анализи“)**
- Admin uploads a video analysis linked to one or more polls and e-mails subscribers in batches from the admin page.
- Videos are moved to private storage, compressed by FFmpeg (H.264 720p, AAC, faststart) and
  optionally pushed to Cloudflare R2; the player receives short-lived signed links that renew automatically.
- Public catalogue with locked preview cards for non-subscribers.

**News videos („Видеа“)**
- Cron worker pulls new videos from a Google Drive folder (service account, ranged chunked downloads,
  disk-quota guards), compresses them, generates HD thumbnails and keeps at most 7 recent items.
- Admin can edit titles (kept across syncs), regenerate thumbnails in the browser via canvas when
  server-side FFmpeg is unavailable, and see per-video view statistics.

**Accounts and subscriptions**
- E-mail/password registration with verification, password reset, remember-me tokens (hashed),
  Google and Facebook OAuth login, self-service account deletion with a grace period.
- Stripe Checkout subscriptions, billing portal, webhook handling (renewals, cancellations, refunds).
- Admin dashboard for users, subscriptions, pricing statistics, mail diagnostics and video management.

**Engineering details**
- No framework: plain PHP 8 with PDO, prepared statements, CSRF tokens and session hardening.
- Schema is created and migrated lazily in code (`CREATE TABLE IF NOT EXISTS` / `ADD COLUMN`).
- Self-written SMTP client (SSL/STARTTLS, AUTH PLAIN/LOGIN) with diagnostics page.
- S3 Signature V4 implementation for R2 uploads and presigned URLs, no SDK.
- Clean URLs, forced HTTPS and upload-folder script blocking via `.htaccess`.

## Stack

PHP 8.1+, MySQL/MariaDB, Apache (`mod_rewrite`), Bootstrap 5, vanilla JS, Font Awesome,
Stripe, Google Drive API, Cloudflare R2 (S3-compatible), FFmpeg, cron.

## Project layout

```
/                  public pages (index, questions, poll, analyses, videos, archive, profile, admin_*.php)
app/               shared code: bootstrap/env, auth (Google, Facebook), mail, Stripe, premium access,
                   video sync/compression/R2, analysis helpers, layout/nav helpers
app/cli/           cron entry points (video_sync.php, video_compress.php) - CLI only
backend/           JSON/form endpoints: voting, polls/analyses admin APIs, login/register, Stripe, cron jobs
assets/            CSS (redesign.css), JS, images, Lottie, Font Awesome
uploads/           runtime upload folder (scripts blocked by .htaccess; contents not in the repo)
docs/              screenshots and base schema
```

## Setup

1. **Requirements**: PHP 8.1+ with `pdo_mysql`, `curl`, `openssl`, `mbstring`, `fileinfo`;
   Apache with `mod_rewrite`; MySQL 5.7+/MariaDB 10.4+. FFmpeg is optional (video compression/thumbnails).
2. **Code**: clone into the web root.
3. **Database**: create a database and run `docs/schema.sql`. Remaining tables are created automatically.
4. **Config**: `cp .env.example .env` and fill in the values. `.env` is read by `app/bootstrap.php`
   and denied to the web by `.htaccess`. Integrations (Stripe, OAuth, SMTP, Drive, R2) are optional;
   unconfigured ones are simply disabled.
5. **Admin**: register an account, then `UPDATE users SET user_type='admin' WHERE email='you@example.com';`
6. **Stripe**: point a webhook at `/backend/stripe_webhook.php` (or `/stripe_webhook.php`) and
   set `STRIPE_WEBHOOK_SECRET`.
7. **Cron** (adjust the PHP path):
   ```
   */15 * * * *  php /path/to/izbiratel/app/cli/video_sync.php           # Drive sync, compression, R2
   0 20 * * *    php /path/to/izbiratel/backend/archive_polls.php        # archive closed polls
   5 20 * * 1    php /path/to/izbiratel/backend/send_poll_results.php enqueue
   */5 * * * *   php /path/to/izbiratel/backend/send_poll_results.php process
   ```
   `php app/cli/video_compress.php --status` shows compression state; `--analyses` processes all waiting analyses.

For local development a plain `php -S` server does not apply the `.htaccess` rewrites; use Apache
(e.g. XAMPP) or open the `.php` URLs directly.

---

© xxafthxx. All rights reserved.
