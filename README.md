# A.R Majidi & Co: Malaysian law assistant

A web app for the firm's lawyers: questions on Malaysian law answered by Claude, case folders, workflows and bundles of documents.

Built with Laravel on PHP 8.4 or newer, with MariaDB on the server. The pages are plain Blade, CSS and JavaScript; there is no front-end build step.

## What works today

- Sign-in with email and password, "Keep me signed in", sign-out, sign-out on every device, and sign-out after a time without activity that the firm sets.
- Sign-in is paused for 15 minutes after 5 wrong passwords or wrong codes.
- Two-step verification, optional for each person: a code from an authenticator app at sign-in, with eight single-use recovery codes.
- People and roles (Settings, People): admins add people, set their role (admin, partner or staff) and turn an account off. Nobody is deleted, so names stay in the log.
- Settings for the whole firm, saved on the server: the firm's details, date and time format, sign-in rules, who opens case folders, a maintenance notice, how long chats are kept, the Claude model, a monthly spending limit, the language of answers and court documents, the firm's standing rules for Claude, and the note under the question box.
- The activity log (Settings, Log): sign-ins, questions, files, cases, settings and backups, with search and a download as a spreadsheet file.
- Backups: one zip of the database and every uploaded file, made each night or week or by hand, and put back with one command.
- Chat: a question goes from the server to Claude, the answer appears as it is written, and every chat is saved. Answers name their sources beside each paragraph, documents can be copied or downloaded as Word files, chats can be renamed and searched, and a very long chat archives its earlier part.

- Files in a chat: PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG and JPG, by the + button, a paste or a drop. Up to 10 files a question; a PDF up to 30 MB, other files up to 10 MB. Files stay with their chat, can be opened again, and can be attached again after the earlier part of a chat is archived.

- While Claude works on an answer, the chat shows short lines saying what it is working on, and how long it has been. Under each answer: the tokens it used and about what they cost.
- Cases: a case is registered once and everyone who can sign in sees it. Its workflow (steps, due dates, outcomes, documents attached to a step) and its bundles of documents are saved a moment after each change.
- Case folders (My knowledge base): every case has a folder of documents, kept on the server. The same file types and sizes as in a chat. "Import case folder" in the chat's + menu, or "Start a chat with this case", sends every document in the folder to Claude with the question, with the case details from the register: who the firm acts for, the client's role (for example defendant), the workflow and how far it has got.
- The assistant can change a case's workflow when it is asked to, in a chat that holds the case folder ("Ask the assistant" on the case's Workflow tab starts one with the question written). It adds, changes and deletes steps, links documents from the case folder to their steps, and marks a step done when a document shows it happened. Each change is saved at once, written to the log under the name of the person who asked, and listed under the answer, where "Undo" puts the workflow back as it was.
- Workflow templates and the working days (weekend and public holidays, in Settings) are saved for the whole firm.
- A bundle of documents downloads as one PDF: cover and index, then every document in order, with the page number at the foot of each page. The cover and index alone download as a Word file.
- A chat can be deleted by the person who owns it, with the files uploaded only to it.

The answers come from Claude's own knowledge of Malaysian law and from the attached files, not from a legal database, so every source must be checked before it is relied on.

Limits to know about:

- The bundle PDF is put together in the browser from PDFs and pictures (PNG, JPG). A Word or Excel file must be saved as a PDF first, and a PDF locked with a password stops the bundle with a message naming it.
- Interface language: with "Bahasa Malaysia" chosen (Settings, General), `public/js/lang-ms.js` turns the English wording into Malay as each screen is drawn. Wording added to the screens later needs an entry in that file, or it shows in English. Questions, Claude's answers, names people typed, the downloaded log and the built-in workflow templates are left as they are.
- What the assistant puts in a workflow (steps, time limits, which document belongs where, what is marked done) is its reading of the documents and of Malaysian procedure. It is not checked against a legal database, so a lawyer must read the list of changes under the answer. It cannot record a judgment (that step is marked on the Case screen), and it changes only the cases whose folders are in the chat.
- "Undo" under an answer works until someone changes that workflow again. After that the steps are corrected on the Case screen. A change made on the Case screen while the assistant is still writing can be lost, or can undo the assistant's change: wait for the answer to finish.
- An answer that changes a workflow is written in several requests to Claude (one more for each round of changes), so it costs more than a plain answer. The line under the answer and the monthly total count all of them.
- "Week starts on" (Settings, General) is saved but nothing on the screens uses it yet: there is no calendar screen.
- If two people change the same case, or the same Settings tab, at the same moment, the last save wins.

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

## Who can do what

| | Staff | Partner | Admin |
|---|---|---|---|
| Ask questions, own chats, register cases | yes | yes | yes |
| Open every case when the firm limits case folders | no, only cases they registered or were added to | yes | yes |
| Change Settings (General, Security, AI, Templates), read the log, make a backup | no | only if Security says partners may | yes |
| Add people, change roles, turn accounts off, download a backup | no | no | yes |

Each person changes their own password and two-step verification on the Security tab. The first person created is an admin, and the firm always keeps at least one admin whose account is on. When this version is installed over an older one, the person with the earliest account becomes the admin.

Settings saved on the screen win over the same setting in `.env` (model, idle time, exchange rate). `.env` gives the starting values. The Claude API key is only ever in `.env`.

## What an answer costs

The line under each answer is worked out on the server from the tokens Claude reports and the list prices in `config/assistant.php` (`prices`). It is an estimate: the bill in the Claude Console is the record. Check the prices against https://claude.com/pricing when the model changes; a model with no price listed shows its tokens without a cost. To show ringgit as well, enter the ringgit for one US dollar in Settings, AI (or `ASSISTANT_MYR_RATE` in `.env` as the starting value), and update it when the rate moves.

Every answer also adds a line to the `ai_usage` table, which stays when its chat is deleted. Settings, AI shows this month's total from it, for the firm and for each person. With a monthly limit set, in ringgit, new questions are refused once the estimate reaches it, until the first of the next month or until the limit is raised.

The lines about what Claude is working on are a beta feature of the Claude API (thinking titles). If the API refuses a request that asks for them, the question is asked again without them; `ASSISTANT_THINKING_TITLES=false` turns them off.

## Files

Uploads are kept outside the web root, in `storage/app/private/`: `chat-files/` for files attached in a chat, served only to the person who uploaded them, and `case-files/` for case folders, served to anyone who may open the case. They are not in git.

Claude reads PDFs and pictures as they are. Word, Excel and PowerPoint files are read into text on the server first (`app/Files/OfficeText.php`), so pictures inside them are not seen, and paragraph numbers that Word adds by itself are missing from the text. For a document where layout or numbering matters, attach a PDF. Old `.doc`, `.xls` and `.ppt` files and password-protected PDFs are refused.

Every file in the current part of a chat is sent to Claude again with each follow-up question, and counts towards the cost each time. The limits are in `config/assistant.php`: 40 MB of files per part of a chat, 600 PDF pages, and a chat archives its earlier part after 400,000 tokens. A case folder counts in full towards these limits, so a folder larger than them cannot be imported whole: attach the documents the question needs instead. Importing the same folder again in the same chat sends only the documents added since.

Uploads that were never sent with a question are deleted after a day by `php artisan files:prune`, which the scheduler runs nightly. Files in a case folder are never deleted this way. A file deleted from a case folder, or with its case, stays with any chat that already used it.

## Backups

`php artisan backup:run` writes `storage/app/private/backups/backup-<date>.zip`: every table as one JSON line for each row, and every uploaded file. The scheduler runs it at 02:00 each night or each Sunday, as set in Settings, Security; "Back up now" on that tab does the same. The newest seven are kept. An admin downloads the newest from the same tab.

A backup on the same server does not survive losing the server. Download one regularly and keep it somewhere else. It holds everything the firm has put into the app, so keep it as carefully as the files themselves.

```sh
php artisan backup:restore backup-2026-12-31-020000.zip
```

This replaces every chat, case, person and setting with what the backup holds, after asking once. `APP_KEY` in `.env` must be the one in use when the backup was made, or the two-step verification keys in it cannot be read; keep a copy of `.env` with the backups, somewhere safe.

`php artisan chats:prune` deletes chats whose last question is older than "Keep chat history for" (Settings, Security). It runs nightly and does nothing while that setting is "Until someone deletes it", which is how the app starts.

## People who can sign in

There is no sign-up page and no "forgot password" link. An admin adds people in Settings, People, and gives them their first password. From the server:

```sh
php artisan user:create name@firm.com --name="Full Name" --role=partner
php artisan user:password name@firm.com
php artisan user:password name@firm.com --no-2fa
```

The first two ask for the password without showing it. With no `--role`, the first person created is an admin and everyone after is staff. `user:password` also signs that person out everywhere, and `--no-2fa` turns their two-step verification off as well, for an admin who has lost both phone and recovery codes.

Two-step verification follows the usual standard (TOTP), so any authenticator app works. The key is kept encrypted with `APP_KEY`. The QR code needs the PHP `xmlwriter` extension; without it the key is shown to be typed by hand.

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
9. Add a cron job that runs every minute: `php /path/to/artisan schedule:run`. It makes the backups, deletes unused uploads each night, and deletes old chats if the firm set a time for that. Without it none of these run by themselves.

Many shared hosts refuse `PUT`, `PATCH` and `DELETE` requests with a 403 page before they reach the app. The screens therefore send every change as `POST` and name the real method in the `X-HTTP-Method-Override` header and a `_method` field, which Laravel reads.

To update the server later: `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, then the line in step 7.

If the host does not allow the document root to be changed, add these lines at the top of the `.htaccess` in the project folder, above the lines cPanel wrote there. They send every request into `public/`. This has not been tried on a live host.

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
```

The `.env` file holds the database password and the Claude API key. It is never committed.

## Other people's code

Besides Laravel and the Claude SDK: `bacon/bacon-qr-code` (BSD 2-Clause) draws the QR code for two-step verification, and `public/js/vendor/pdf-lib.min.js` is pdf-lib 1.17.1 (MIT, licence beside it), which joins the bundle PDF in the browser.
