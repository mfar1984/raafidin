# A.R Majidi & Co: Malaysian law assistant

A web app for the firm's lawyers: questions on Malaysian law answered by Claude, case folders, workflows and bundles of documents.

Built with Laravel on PHP 8.4 or newer, with MariaDB on the server. The pages are plain Blade, CSS and JavaScript; there is no front-end build step.

## What works today

- Sign-in with email and password, "Keep me signed in", sign-out, sign-out on every device, and sign-out after 30 minutes without activity.
- Sign-in is paused for 15 minutes after 5 wrong passwords.
- Sign-ins and sign-outs are written to the `activity_logs` table.

Everything behind the sign-in page (chat, cases, workflows, bundles, settings) is still the design preview: it runs in the browser with sample data and saves nothing. Each part moves to the server as it is built. The original static prototype is kept in `design/`.

## Run it on your computer

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan user:create you@example.com --name="Your Name"
php artisan serve
```

Then open http://localhost:8000. The default database is a SQLite file, so nothing else needs installing.

## People who can sign in

There is no sign-up page and no "forgot password" link. Accounts are managed from the server:

```sh
php artisan user:create name@firm.com --name="Full Name"
php artisan user:password name@firm.com
```

Both ask for the password without showing it. `user:password` also signs that person out everywhere.

## Tests

```sh
php artisan test
```

## Putting it on the server (cPanel)

Not done yet; these are the steps planned.

1. Create a MariaDB database and user in cPanel.
2. Clone this repository outside `public_html`, and point the domain's document root at its `public/` folder.
3. `composer install --no-dev --optimize-autoloader`
4. Copy `.env.example` to `.env`, then set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `DB_CONNECTION=mariadb` and the database lines. Run `php artisan key:generate`.
5. `php artisan migrate --force`, then `php artisan user:create`.
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`

The `.env` file holds the database password and, later, the Claude API key. It is never committed.
