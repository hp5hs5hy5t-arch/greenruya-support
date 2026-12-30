# Green Ruya Support portal (`support.greenruya.com`)

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/hp5hs5hy5t-arch/greenruya-support) **Try it live with sample data, no account needed: [live demo](https://hp5hs5hy5t-arch.github.io/greenruya-support/demo/). More options in [DEMO.md](DEMO.md).**

PHP 8.1+ with PDO. SQLite by default, MySQL or MariaDB optional. No build step and no Composer packages.

## What it does

* Sign in with the company Microsoft account (Microsoft Entra ID, only the domains in `allowed_domains`: `greenruya.com`, `ovapac.com`, `noorpath.com`).
* Side menu on every page (a drawer on phones). Each role sees only its own items: Support (Buy or subscribe, Raise a ticket, My requests, My tickets, Waiting for me, All requests, All tickets), My profile, Finance, Reports, Manage (People, Devices, Subscriptions) and Administration (Users, Companies, Profile changes, Activity log).
* Every request is approved in order. Each step must approve before the next one starts.
  1. Omar (super admin)
  2. Farah (IT assets)
  3. Ahmed (Finance): must pick the payment method and dates, may add a comment and the approved cost.
  A rejection at any step ends the request. Each person gets an in-app notification (bell) and an email when it is their turn.
* Farah sees all devices. Ahmed sees all subscriptions and manages payment methods.
* Finance page (Omar, Ahmed, Saud): due this week and month, monthly total and yearly run rate, charts by provider (Microsoft, GoDaddy and so on), by company, payments per month and payment methods, plus the top 5 subscriptions. Ahmed confirms each payment and picks the payment method. Omar then pays, attaches the invoice (PDF or photo) and marks it as paid. Ahmed gets the invoice by email. Omar can reset confirmations.
* Licences in bulk (Microsoft 365 Basic, Standard…): one subscription per licence type with seats and price per seat. The invoice is seats × price, paid once, and the people who use the licence are ticked in the list.
* Payment methods: Omar sets the current one on each subscription. Ahmed can change it (Finance > Subscriptions) and Omar is notified. Only Omar edits subscriptions.
* Devices: photos of the device, the box and the accessories (Farah and Omar add them, Saud views). Photos are shrunk in the browser before upload.
* Logos: shown next to every product. Common ones ship in `public/assets/logos/` (Microsoft, LinkedIn, GoDaddy, WeTransfer, 1Password, Salla, Odoo, Zoom, Adobe, Slack, Google and more). For any other product, Omar uploads a logo when he edits the subscription (for example Canva). They are trademarks of their owners, used only to identify the product.
* Reports: Reports page for Finance (Ahmed, Saud, Omar) and for Devices (Farah, Omar, Saud): filters, on-screen totals, Excel (CSV), print or save as PDF, and "Email me this report".
* Companies (Omar, Administration > Companies): Green Ruya, OVA, Noor Path, Huraira World, Dar Heritage and General to start with. For each one Omar sets the email domains and uploads the logo (PNG, JPG or WebP). Whoever signs in with an email from a company's domain joins that company and sees its logo at the top of the menu. A domain saved here is also allowed to sign in. New companies need no change in `config.php`.
* Shared subscriptions: tick every company that uses a subscription (for example Canva for OVA and Noor Path). The cost is split equally between them in the finance charts and reports.
* My profile: people change their own photo, phone and preferred name. Job title, department and location are requested and wait for Omar's approval (Administration > Profile changes). Email, role and company can only be changed by Omar.
* Movement: pages, cards, charts and dialogs animate in. Everything stops for people who turned on "reduce motion" in their system.
* Activity log (Omar): sign-ins, page views and key actions with time in Riyadh, device and IP, with filters, a per-user summary and Export CSV.
* Control panel (Omar only, Administration > Control panel): needs-attention alerts, counts and charts for requests, tickets, subscriptions, devices and people, quick links, latest activity and system health (PHP, database, files, mail, last scheduled run).
* Edit and delete anything (Omar only): edit requests, tickets and payments (also add a payment by hand), and Delete on devices, subscriptions, payments, requests, tickets, people, companies, payment methods, invoices and photos. Nothing is erased at once: it goes to **System > Trash**, with everything that belongs to it, and can be restored with the same data. "Delete for good" and "Empty the trash" need a tick to confirm. A deleted person is only hidden (they cannot sign in and their history stays); a person with history cannot be erased for good. Every delete, restore and edit is in the activity log.
* System settings (Omar only, System menu): approval chain per category (up to 3 steps from Omar, IT assets, Finance), currencies and rates to SAR, email on/off, sender and which reminders and reports are sent, and the request and ticket categories (add your own, English and Arabic names). Each screen has "Reset to defaults" which goes back to `config.php`. The mail server login (`mail.smtp`), database, Microsoft sign-in and `app` settings stay in `config.php` on purpose and are never shown in the portal.
* Reports and reminders: see "Scheduled emails" below.
* Saud (GM) can read everything except tickets. He cannot approve or edit.
* Omar can do everything, including users, tickets and the activity log.
* Everything that matters is written to the `audit_log` table (who, what, when, IP, detail), shown at Manage > Activity log, and technical errors go to `storage/logs/app.log`.

## Install

1. Point the subdomain's document root at the `public/` folder. Keep `lib/`, `bin/`, `storage/` outside the web root if you can (they also have `.htaccess` deny rules).
2. Copy `config.sample.php` to `config.php` and fill it in:
   * `app.url`: `https://support.greenruya.com` (no trailing slash), `app.env`: `production`, `app.trust_proxy`: `true` only behind a proxy that sets `X-Forwarded-Proto`.
   * `db`: leave SQLite, or switch to the MySQL block.
   * `microsoft`: see below.
   * `staff`: confirm the four email addresses.
   * `mail`: set `enabled` to `true` and choose `mail` or `smtp`.
3. Create the tables and the four staff accounts:

```
php bin/install.php
```

4. Make sure `storage/` is writable by the web server and is not public.
5. Serve over HTTPS only.

## Microsoft sign-in (Entra ID)

1. Entra admin centre > App registrations > New registration. Single tenant.
2. Redirect URI (type Web): `https://support.greenruya.com/auth/callback.php` (the file name includes `.php`)
3. Certificates and secrets > New client secret. Copy the secret value.
4. Put Directory (tenant) ID, Application (client) ID and the secret in `config.php`.
5. API permissions: `openid`, `profile`, `email` (delegated). No admin consent needed for these.

The portal checks `state`, `nonce`, PKCE, issuer, audience, tenant and expiry, then only accepts emails from `allowed_domains`.

## Sign-in PIN

After Microsoft confirms who the person is, they type a 4-digit PIN that Omar sets in Admin > Users (the PIN button).
Five wrong tries lock the account for 15 minutes. A new PIN unlocks it. PINs are stored as hashes and are never logged.
Omar can switch the step off in System > Security (refused while an administrator has no PIN, so nobody is locked out).

Omar's first PIN, after `php bin/install.php`:

```
php bin/set-pin.php omar@ovapac.com
```

The command asks for the digits, so they stay out of the shell history. If every administrator is locked out, run it again.

## Roles

| Role | Who | Notes |
|---|---|---|
| `admin` | Omar (`omar@ovapac.com`) | Everything |
| `assets` | Farah | Step 2 approver. All devices |
| `finance` | Ahmed Abdallah (`a.abdallah@greenruya.com`) | Step 3 approver. All subscriptions and payment methods |
| `gm` | Saud | Read everything except tickets |
| `employee` | Everyone else | Own requests, tickets, profile |

The four staff emails get their role automatically at first sign-in. Other users are created at first sign-in as employees. Change them at Manage > Users.

Change the approval order per category at System > Approvals (or in `config.php` under `workflow`, which is used until Omar saves his own). Requests already open keep the chain they started with.

## Scheduled emails

Run this once a day at 08:00 Asia/Riyadh (cPanel > Cron Jobs):

```
php /home/USER/support/bin/cron.php
```

What it does:
* 3 days before a payment date, Finance gets a reminder (in-app and email).
* 1 day before, Finance gets "confirm this payment now".
* Sunday: the weekly finance report. The 1st of the month: the monthly finance report to Omar, Ahmed and Saud, and the monthly devices report to Farah, Omar and Saud. Each has the Excel file attached.

Reminders also run while people use the portal, so a missed cron run is not fatal. The reports need the cron job.
The server clock does not matter: dates are calculated in Asia/Riyadh.

## Uploads (invoices, device photos, logos)

* Files are stored in `storage/uploads/` (blocked from the web, served only through the signed-in API). Back this folder up with the database.
* The portal accepts up to 8 MB per file. PHP must allow it: in `php.ini` set `upload_max_filesize = 10M` and `post_max_size = 12M`, then restart. Photos are resized in the browser first, so this mostly matters for PDF invoices.
* The file type is checked from the file contents, not the name. Uploaded logos are PNG, JPG or WebP only.

## Local test

```
cp config.sample.php config.php   # set app.env to local, dev_login to true, app.url to http://127.0.0.1:8099
php bin/install.php
php bin/seed-demo.php
php -S 127.0.0.1:8099 -t public
```

With `dev_login` on and `app.env` set to `local`, the sign-in page shows a "sign in as" picker. It is ignored in production.

Tests (need Python 3 and, for the screenshots, Playwright):

```
tests/run.sh                # API workflow and permission tests on a fresh database
python3 tests/check-i18n.py # every text exists in English and Arabic
python3 tests/ui_shots.py   # browser walk-through with screenshots
python3 tests/ui_company.py # side menu, companies, logos, shared subscriptions, own profile
```

## Notes

* Arabic uses the commercial font GE SS Text. Confirm the web licence before publishing.
* Payment methods hold a short reference only (for example "Visa ending 4242"). The form refuses full card numbers.
* Subscriptions are created automatically when Finance gives the final approval of a subscription request. Approved device purchases create "ordered" device records for the requester.
* Two currencies are totalled in SAR using the rates in `config.php` under `fx_to_sar`. Check them.
* Upgrading an existing install: run `php bin/install.php` again. It only adds the new tables and columns and the new companies (Huraira World, Dar Heritage). Your `config.php` stays as it is.
* Uploads check the file type from the file itself. If PHP has no `fileinfo` extension (common on Windows) the portal falls back to checking the file signature, so uploads still work. Enabling `extension=fileinfo` in `php.ini` is still recommended.
* Backups: copy `storage/*.sqlite` (or dump the MySQL database).

## Upgrading to the control-panel version

Unzip over your folder and keep your `config.php`, then run `php bin/install.php` once. It adds the `settings`, `trash` and `payment_skips` tables and the `users.deleted_at` column. Deleted files wait in `storage/trash/` (outside the web root) until you delete them for good.
