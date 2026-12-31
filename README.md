# A.R Majidi & Co: Malaysian law assistant

A web app for the firm's lawyers: questions on Malaysian law answered by Claude, case folders, workflows and bundles of documents.

Built with Laravel on PHP 8.4 or newer, with MariaDB on the server. The pages are plain Blade, CSS and JavaScript; there is no front-end build step.

## What works today

- Sign-in with email and password, "Keep me signed in", sign-out, sign-out on every device, and sign-out after 30 minutes without activity.
- Sign-in is paused for 15 minutes after 5 wrong passwords.
- Sign-ins and sign-outs are written to the `activity_logs` table.
- Chat: a question goes from the server to Claude, the answer appears as it is written, and every chat is saved. Answers name their sources beside each paragraph, documents can be copied or downloaded as Word files, chats can be renamed and searched, and a very long chat archives its earlier part.

- Files in a chat: PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG and JPG, by the + button, a paste or a drop. Up to 10 files a question; a PDF up to 30 MB, other files up to 10 MB. Files stay with their chat, can be opened again, and can be attached again after the earlier part of a chat is archived.

- While Claude works on an answer, the chat shows short lines saying what it is working on, and how long it has been. Under each answer: the tokens it used and about what they cost.
- Cases: a case is registered once and everyone who can sign in sees it. Its workflow (steps, due dates, outcomes, documents attached to a step) and its bundles of documents are saved a moment after each change.
- Case folders (My knowledge base): every case has a folder of documents, kept on the server. The same file types and sizes as in a chat. "Import case folder" in the chat's + menu, or "Start a chat with this case", sends every document in the folder to Claude with the question, with the case details from the register: who the firm acts for, the client's role (for example defendant), the workflow and how far it has got.
- Workflow templates and the working days (weekend and public holidays, in Settings) are saved for the whole firm.

The answers come from Claude's own knowledge of Malaysian law and from the attached files, not from a legal database, so every source must be checked before it is relied on.

Not built yet:

- A bundle of documents gives its cover and index as a Word file. Joining the documents themselves into one page-numbered PDF is not built.
- Settings other than the workflow templates and the working days (firm details, security, AI, the activity log screen) and the second sign-in step are still the design preview: they change the screen and save nothing.
- If two people change the same case at the same moment, the last save wins.

The original static prototype is kept in `design/`.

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

## Connecting Claude

Put the Claude API key in `.env`. The key stays on the server and is never sent to the browser.

```
ANTHROPIC_API_KEY=...
ASSISTANT_MODEL=claude-opus-5-6
ASSISTANT_EFFORT=high
```

Without a key, a question gets the reply "The assistant is not connected yet". To try the chat screen without a key, set `ASSISTANT_DRIVER=fake`: every question then gets one fixed sample reply. That setting is ignored when `APP_ENV=production`.

What Claude is told (Malaysian law only, how to cite, the reply format) is in `app/Assistant/SystemPrompt.php`. The chat screen reads that format in `public/js/app.js`, so change the two together.

## What an answer costs

The line under each answer is worked out on the server from the tokens Claude reports and the list prices in `config/assistant.php` (`prices`). It is an estimate: the bill in the Claude Console is the record. Check the prices against https://claude.com/pricing when the model changes; a model with no price listed shows its tokens without a cost. To show ringgit as well, set `ASSISTANT_MYR_RATE` in `.env` to the ringgit for one US dollar, and update it when the rate moves.

The lines about what Claude is working on are a beta feature of the Claude API (thinking titles). If the API refuses a request that asks for them, the question is asked again without them; `ASSISTANT_THINKING_TITLES=false` turns them off.

## Files

Uploads are kept outside the web root, in `storage/app/private/`: `chat-files/` for files attached in a chat, served only to the person who uploaded them, and `case-files/` for case folders, served to anyone who is signed in. Back both folders up with the database. They are not in git.

Claude reads PDFs and pictures as they are. Word, Excel and PowerPoint files are read into text on the server first (`app/Files/OfficeText.php`), so pictures inside them are not seen, and paragraph numbers that Word adds by itself are missing from the text. For a document where layout or numbering matters, attach a PDF. Old `.doc`, `.xls` and `.ppt` files and password-protected PDFs are refused.

Every file in the current part of a chat is sent to Claude again with each follow-up question, and counts towards the cost each time. The limits are in `config/assistant.php`: 40 MB of files per part of a chat, 600 PDF pages, and a chat archives its earlier part after 400,000 tokens. A case folder counts in full towards these limits, so a folder larger than them cannot be imported whole: attach the documents the question needs instead. Importing the same folder again in the same chat sends only the documents added since.

Uploads that were never sent with a question are deleted after a day by `php artisan files:prune`, which the scheduler runs nightly. Files in a case folder are never deleted this way. A file deleted from a case folder, or with its case, stays with any chat that already used it.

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

The web server must serve only the `public/` folder. If the domain points at the project folder itself, the home page answers 404 Not Found, the app is only reachable under `/public/`, and the PHP files in `vendor/` can be run from the web.

1. Create a MariaDB database and user in cPanel.
2. Clone this repository into a folder in the home directory, for example the folder cPanel made for the domain.
3. In cPanel open Domains, choose Manage beside the domain, and set its document root to the `public` folder inside the project, for example `portal.example.com/public`. Do this before the site is used.
4. `composer install --no-dev --optimize-autoloader`. The tests need the development packages, so run them on your own computer, not on the server.
5. Copy `.env.example` to `.env`, then set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` (the full `https://` address), `DB_CONNECTION=mariadb`, the database lines and `ANTHROPIC_API_KEY`. Run `php artisan key:generate`. Never leave `APP_DEBUG=true` on the server: an error page would then show the settings.
6. `php artisan migrate --force`, then `php artisan user:create name@firm.com`.
7. `php artisan config:cache && php artisan route:cache && php artisan view:cache`. Run this line again after every change to `.env` and after every `git pull`.
8. In cPanel's MultiPHP INI Editor choose the domain and set `upload_max_filesize` and `post_max_size` to at least 32M, and `memory_limit` to at least 512M, so that large PDFs can be uploaded and sent. Do this after step 3: the editor saves its file in the document root, and PHP does not read one that sits above it.
9. Add a cron job that runs every minute: `php /path/to/artisan schedule:run`. It deletes unused uploads each night.

Many shared hosts refuse `PUT`, `PATCH` and `DELETE` requests with a 403 page before they reach the app. The screens therefore send every change as `POST` and name the real method in the `X-HTTP-Method-Override` header and a `_method` field, which Laravel reads.

To update the server later: `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, then the line in step 7.

If the host does not allow the document root to be changed, add these lines at the top of the `.htaccess` in the project folder, above the lines cPanel wrote there. They send every request into `public/`. This has not been tried on a live host.

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
```

The `.env` file holds the database password and, later, the Claude API key. It is never committed.
