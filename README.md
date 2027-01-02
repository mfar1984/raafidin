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
- An answer goes on being written on the server when the person goes to another screen, reloads the page or closes it. What has been written so far is kept with the question every second or two, so a page opened later shows it and follows it to the end. The list of chats marks a chat whose answer is being written.
- While an answer is being written, the next questions can be typed already. Enter keeps a question waiting under the chat, and it is sent when the answer is finished; it can be sent at once, put back in the question box or removed. Ctrl+Enter stops the answer being written and sends the question at once: what was written until then stays as the answer. Waiting questions are sent by the page, so they go only while the app is open in that browser tab; a reload keeps them.
- Cases: a case is registered once and everyone who can sign in sees it. Its workflow (steps, due dates, outcomes, documents attached to a step) and its bundles of documents are saved a moment after each change.
- Case folders (My knowledge base): every case has a folder of documents, kept on the server. The same file types and sizes as in a chat. "Import case folder" in the chat's + menu, or "Start a chat with this case", sends every document in the folder to Claude with the question, with the case details from the register: who the firm acts for, the client's role (for example defendant), the workflow and how far it has got. In "Import case folder" a folder opens to show its files, so that only the files that are ticked go with the question; files the chat already holds are marked.
- The assistant can change a case's workflow when it is asked to, in a chat that holds the case folder ("Ask the assistant" on the case's Workflow tab starts one with the question written). It adds, changes and deletes steps, links documents from the case folder to their steps, and marks a step done when a document shows it happened. Each change is saved at once, written to the log under the name of the person who asked, and listed under the answer, where "Undo" puts the workflow back as it was.
- The assistant can tidy a case folder when it is asked to, in a chat that holds the case: it compares the files of the folder byte for byte, so it knows which are the same file twice, whatever they are called, and takes the extra copies out. A file that is not identical to one that stays (a Word version, an earlier draft, an unsealed copy) is removed only after the lawyer has named it or agreed to the assistant's list. A file that a bundle uses, or the only file of the name a workflow step is linked to, stays. What was removed is listed under the answer with "Undo", and is kept on the server for 30 days so that it can be put back; after that it is deleted for good.
- The assistant can register a case when it is asked to, in any chat: attach the letter or pleading of a new client, say which side the firm acts for, and ask it to register the case. It looks in the register so that a matter is not entered twice, chooses the workflow template by the type of matter and the client's side, registers the case with the client, the court and the case number the document gives, and puts the attached documents in the case folder. The chat is about that case from then on, so in the same answer it can mark done the steps the documents prove and link each document to its step. The registration is listed under the answer with "Open the case" and "Undo"; undoing takes the case out of the register again and leaves the documents in the chat. A registration cannot be undone there once someone has added a document to the folder, because deleting the case would delete that document.
- A workflow step can generate a document. The step carries the text of the document (Settings, Templates, edit the step, "Document to generate"), with fields in curly brackets such as {client}, {firm}, {case}, {case_number}, {court}, {role} and {date}. On the case, "Generate document" at that step downloads the text as a Word file with the names of that case filled in; what the register does not hold is left as a blank in square brackets. A step named Engagement Letter or Warrant to Act that has no text of its own uses a built-in letter of appointment, so cases that have already started get the button too. The assistant can write a step's document text when it is asked to change a template.
- The assistant can build a case's bundles of documents when it is asked to, in a chat that holds the case folder: it chooses the files, puts them in order, and writes the description and date of each for the index; it can also change and delete a bundle. It never ticks a row as checked and never marks a bundle as final: a lawyer does that on the Bundles tab. What it changed is listed under the answer with an Undo button.
- The assistant can change the firm's workflow templates (Settings, Templates) when it is asked to, in any chat: it adds a template, corrects or rewrites one, adds, changes and deletes its steps, and deletes a template when asked in plain words. This is offered only to the people who may change the firm's settings. What it changed is listed under the answer with an Undo button, and written to the log under the name of the person who asked. A change to a template does not change the cases that already follow it.
- Workflow templates and the working days (weekend and public holidays, in Settings) are saved for the whole firm.
- Law library (My knowledge base, Law library): the text of Federal Acts, the Federal Constitution, the Rules of Court 2012, Sarawak Ordinances and Sabah Ordinances and Enactments, kept in the app's own database and cut into sections. Before the assistant says what a provision of one of these laws provides, it searches the library and reads the provision, and may quote it. Under the answer, the provisions it read are listed and open the text it read. People can look through the same texts, search them, and read any provision. Each law shows the date its text is current to.
- Law library updates (Settings, AI): one button checks every law against the official website its text came from, in the background, with a progress bar and an estimate of the time left; it can also run by itself every month or every week. A law whose file the publisher has replaced is marked, and the assistant says so when it cites it. See "Checking the library against the publishers" for what the check can and cannot notice.
- Case notes (Case screen, Notes tab): each case keeps notes under six topics: facts, parties, key dates, position and strategy, decisions and instructions, open points. The assistant reads them whenever the case is brought into a chat, writes the first ones when it first reads the folder, and keeps them up to date. Each note it saves is listed under the answer and can be undone. People add, change and delete notes too.
- Drafting guides (My knowledge base, Drafting guides): the firm's own guide for each kind of document: notice of demand and the reply to one, statement of claim, defence and counterclaim, reply, written submission and submission in reply, affidavit, recovery of possession, notice of application. The assistant reads the guide before it drafts that kind of document. Everyone reads the guides; the people who look after the settings change them and add more. Saving a guide records it as checked by that person.
- Case bank (My knowledge base, Case law): the court decisions the firm relies on. Each entry has the name of the case, its citation, the court and year, the point it is used for, what the court decided, passages copied from the report, notes on using it, and the side it helps (plaintiff, defendant or either). Anyone who signs in adds and corrects entries. An entry counts as checked only when someone ticks that they have read the case in the law report; their name and the date are kept with it. The assistant searches the bank before it cites case law and says which cases are checked. A case it relies on from its own knowledge is added as not checked (up to six in one answer), and the cases an answer read or added are listed under it. An unchecked entry can be deleted by anyone, a checked one only by the people who look after the settings. It can be switched off under Settings, AI, Memory.
- The assistant can put a document attached in a chat into the folder of a case that is already in the register, when it is asked to, and give it a clearer name as it goes in. The chat is then about that case, so the document can be linked to a workflow step or put in a bundle in the same answer. A document that is already in the folder, byte for byte, is refused, and so is a second document under a name the folder already uses. What was put in is listed under the answer, where it can be taken out again.
- Checking a document: asked to check a document, the assistant reads all of it and says what it is, what it claims or requires with its dates and time limits, where it belongs in the case's workflow, what must be done next and by when, and what is wrong with or missing from it. It then offers what it can do: register the case, link the document to its step, draft the reply.
- Documents of a case folder that are not open in a chat (added to the folder after the chat began, or not ticked when the folder was brought in) are listed to the assistant with their file ids, and it opens the ones a question is about. It is told not to describe or compare a document from its file name.
- A Word file is read with its page headers (letterhead and reference lines), footnotes, comments in the margin and page footers. A letterhead that is a picture is not read; attach such a letter as a PDF.
- Opening case files only when needed (Settings, AI, Memory; off at first): the first chat about a case reads every file and writes a short description of each. Later chats get the descriptions and open only the files a question needs, which costs less on a large folder.
- A bundle of documents downloads as one PDF: cover and index, then every document in order, with the page number at the foot of each page. The cover and index alone download as a Word file.
- A chat can be deleted by the person who owns it, with the files uploaded only to it.

For the laws in the law library the assistant reads the text itself. Everything else (laws that are not in the library, subsidiary legislation other than the Rules of Court 2012, and all case law) comes from Claude's own knowledge, not from a legal database, so every source must be checked before it is relied on.

Limits to know about:

- The bundle PDF is put together in the browser from PDFs and pictures (PNG, JPG). A Word or Excel file must be saved as a PDF first, and a PDF locked with a password stops the bundle with a message naming it.
- Settings on a wide screen: the General form fills the width, beside a letterhead that is redrawn as the firm's details are typed and a count of the details a letter needs that are still empty. The letterhead is a sketch of those details, not the layout of a draft. The Security and AI tabs run their sections in two columns. General also holds what the firm's letters carry: the line under the firm's name, the form of its reference ("Our ref"), who signs, the lawyers named on the letterhead and the office hours; the assistant is given all of them.
- My knowledge base uses the full width, like Case and Settings: one card whose four tabs (Case folders, Law library, Drafting guides, Case law) each show how much they hold and what in them no lawyer has checked yet. On a wide screen the chat folders sit beside the case folders, and the provisions of a law run in as many columns as fit. The law list also shows when each law was last checked at its publisher.
- Home shows, beside the question, the next step of each case with its deadline, overdue ones first; a case opens from there, and the folder button starts a chat with that case's documents attached. Search (chat history) is one full-width table grouped by day, with the number of questions and files in each chat.
- The sources beside an answer open what they cite. One that cites a provision the answer read in the law library opens that provision in a dialog; one that cites a file of the chat or of an imported case folder opens the file in a new tab, at the page the source gives where the file is a PDF. A source the answer did not read in the library (case law, a law that is not in the library) stays plain text.
- Interface language: with "Bahasa Malaysia" chosen (Settings, General), `public/js/lang-ms.js` turns the English wording into Malay as each screen is drawn. Wording added to the screens later needs an entry in that file, or it shows in English. Questions, Claude's answers, names people typed, the downloaded log and the built-in workflow templates are left as they are.
- What the assistant puts in a workflow (steps, time limits, which document belongs where, what is marked done) is its reading of the documents and of Malaysian procedure. It is not checked against a legal database, so a lawyer must read the list of changes under the answer. It cannot record a judgment (that step is marked on the Case screen), and it changes only the cases whose folders are in the chat.
- "Undo" under an answer works until someone changes that workflow again. After that the steps are corrected on the Case screen. A change made on the Case screen while the assistant is still writing can be lost, or can undo the assistant's change: wait for the answer to finish.
- A case the assistant registers takes its details from what the lawyer says and from the attached documents. Check the client, the role, the workflow chosen and any step it marked done before relying on the case's due dates.
- The built-in letter of appointment is a draft that no lawyer has checked: read and change its wording under Settings, Templates before it goes to a client. A generated document is only downloaded; it is not saved to the case folder, and the step is marked done when the signed copy is attached.
- What the assistant puts in a bundle (which documents, their order, descriptions, dates, parts) is its reading of the documents. A row a lawyer had ticked loses its tick when the assistant changes it, and a bundle the assistant changed is no longer marked as final. "Undo" for bundles works until someone changes that case's bundles again.
- What the assistant puts in a template is its reading of Malaysian procedure, and a wrong period there is repeated in every case that starts from it. A lawyer must check each step and each time limit before a template is relied on. "Undo" for templates works until anyone changes any template again. A template changed on the Settings screen in another browser while the assistant is writing can be lost, because that screen saves the whole list.
- An answer that changes a workflow is written in several requests to Claude (one more for each round of changes), so it costs more than a plain answer. The line under the answer and the monthly total count all of them.
- The law library is a copy for reference, not the Gazette text. Each law is current to the date shown beside it and amendments made after that are not in it: some texts are old reprints, and the Rules of Court 2012 are as first gazetted, without any later amendment. The texts were cut into sections by a program, so a heading, a table or a form can be laid out differently from the printed page, a few sections have no heading, and a section that was deleted or repealed is sometimes not listed at all. Sabah's copies give the month their text is current to, not the day. The library holds the English text only. A search looks for the words of the question in the text; it does not understand meaning, so it works best with the words the law itself uses.
- The drafting guides that come with the app were written as a starting draft and no lawyer has checked them. Until someone at the firm saves a guide, the assistant is told it is unchecked and says so in its answer.
- The case bank starts empty and holds only what the firm and the assistant put in it. A case the assistant adds comes from the model's own knowledge, not from a law report: its name, citation or holding can be wrong, and it stays marked as not checked until a lawyer has read the report. No judgment texts are fetched: the judiciary's portal reserves copyright in its contents and asks for written consent before copying, and law report headnotes belong to their publishers. No case in the bank promises a result.
- Case notes are the assistant's reading of the documents and of what was said in a chat. Read them on the Notes tab and correct what is wrong: later chats take them as the firm's record.
- An answer that looks up the law, saves notes or opens files is written in several requests to Claude, like one that changes a workflow, so it costs more than a plain answer.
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
| Add cases to the case bank, correct them, mark them as checked | yes | yes | yes |
| Delete a checked case from the case bank | no | only if Security says partners may | yes |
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

## The law library

The law texts are in `database/laws/`, one compressed file for each law. They are put into the database with:

```sh
php artisan laws:import
```

Run it once after installing, and again after an update that brings new or corrected law files; it reads only the files that changed. It needs PHP's zlib extension, which almost every host has. The people who look after the settings can also do this from My knowledge base, Law library, when new files are waiting. To add a law of your own, put a file in the same form into that folder and run the command.

What is in it, as fetched on 1 January 2027:

- 80 Federal laws: 78 Acts, the Federal Constitution and the Rules of Court 2012. The Acts are a selection of those used most in practice, not every Act of Parliament.
- 105 Sarawak Ordinances: every Ordinance that Sarawak LawNet listed with a text. Five are listed there without one and are not in the library: the Dewan Undangan Negeri (Composition of Membership) Ordinance 2014, the Fisheries (Adoption) Ordinance 1994, the Housing Developers (Control and Licensing) Ordinance 1993, the Sarawak Gas Supply Services (Operating Company) Ordinance 1995 and the Sarawak Information Technology and Resources Council Ordinance 1999.
- 183 Sabah laws: the Constitution of the State of Sabah and every Ordinance and Enactment that the State Attorney-General's Chambers listed with a text, including the Sabah laws declared to be federal laws.

Where the texts come from, each fetched from the official publisher's website:

- Federal Acts, the Federal Constitution and the Rules of Court 2012: the Federal Legislation Portal of the Attorney General's Chambers of Malaysia (lom.agc.gov.my).
- Sarawak Ordinances: Sarawak LawNet of the State Attorney-General's Chambers, Sarawak (lawnet.sarawak.gov.my).
- Sabah Ordinances, Enactments and the State Constitution: the State Attorney-General's Chambers, Sabah (sagc.sabah.gov.my).

Under section 3 of the Copyright Act 1987, official texts of a legislative or regulatory nature are not literary works in which copyright subsists. The publishers give no warranty for their online copies, and neither does this app: the Gazette is the authority.

The drafting guides are in `database/guides/` and are put into the database once, when the app is installed or updated. After that they are changed on the screen, and a later update does not overwrite them.

### Checking the library against the publishers

The texts do not update themselves. What the app does is check them: for each law it asks the official website whether the file the text was taken from is still the one published.

- Settings, AI, "Law library updates" has the button "Check for updates", a bar that shows how far the check has got with an estimate of the time left, and "Stop". The check runs on the server in small steps, so people carry on working while it runs; a mark in the side bar shows its progress on every screen. The same button first puts in any new law files that came with an update of the application.
- "Automatic check" on that tab sets it to run every month (the default), every week, or never. It is run by the scheduler (the cron job in "Putting it on a server"). Without the scheduler a check moves on only while someone has the app open.
- From the command line: `php artisan laws:check`.

How a law is checked, by publisher. `database/laws/sources.json` holds the address and the size of the file each text came from.

- Federal (lom.agc.gov.my): the size and date of the file at its address. The portal's own pages cannot be read by a program, so a new text published under **another file name** is not noticed while the old file stays where it was. A replaced or removed file is noticed.
- Sarawak (lawnet.sarawak.gov.my): the list of Ordinances in force is read, and a law whose file the list no longer names is marked; then the size and date of the file.
- Sabah (sagc.sabah.gov.my): the law's page is read for the file it links, then the size and date of that file.
- The Federal Constitution and the Rules of Court 2012 have no address recorded and are not checked.

The check asks for the size and date of a file only, never the file, names itself `law-library-check` without any detail of the firm, and waits between requests: two seconds for the Federal and Sarawak sites, and ten for the Sabah site, whose robots file asks for that. With 183 Sabah laws a full check therefore takes a little over an hour.

A law found changed is marked "Changed at the publisher" in the Law library and listed on the AI tab with what was found and a link to the publisher, and the assistant is told, so it says that the text may be out of date when it cites that law. **The check does not rewrite a text.** The texts were cut into provisions from the publishers' PDF files with tools that a PHP host does not have, and a statute cut by a program needs a person to look it over before a firm relies on it. A new text therefore arrives as a new law file with an update of the application (`git pull`, then "Check for updates" or `php artisan laws:import`), which also clears the mark. Where someone has compared the library's text with the publisher's and it is still right (a publisher sometimes replaces a file without changing the law), "Clear the mark" beside the law on the AI tab clears it, and later checks compare with the publisher's file as it then was.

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
6. `php artisan migrate --force`, then `php artisan laws:import` (it fills the law library and takes a minute or two), then `php artisan user:create name@firm.com`.
7. `php artisan config:cache && php artisan route:cache && php artisan view:cache`. Run this line again after every change to `.env` and after every `git pull`.
8. In cPanel's MultiPHP INI Editor choose the domain and set `upload_max_filesize` and `post_max_size` to at least 32M, and `memory_limit` to at least 512M, so that large PDFs can be uploaded and sent. Do this after step 3: the editor saves its file in the document root, and PHP does not read one that sits above it.
9. Add a cron job that runs every minute: `php /path/to/artisan schedule:run`. It makes the backups, deletes unused uploads each night, deletes old chats if the firm set a time for that, and checks the law library against the publishers as often as Settings, AI says. Without it none of these run by themselves.

An answer is written by the request that asked the question, and that request has to be allowed to finish after the browser has gone. The app asks PHP for this itself, and `public/.htaccess` asks a LiteSpeed server for it. To check a host: ask a long question, reload the page at once, and open the chat again. It should show the answer still being written, and then the finished answer. If it shows "This question was not answered" after about four minutes instead, the host stops a request when the browser leaves; ask the host how to turn that off. `ASSISTANT_STALE_SECONDS` in `.env` sets how long an answer may be silent before it is taken as dead (240 by default).

Many shared hosts refuse `PUT`, `PATCH` and `DELETE` requests with a 403 page before they reach the app. The screens therefore send every change as `POST` and name the real method in the `X-HTTP-Method-Override` header and a `_method` field, which Laravel reads.

To update the server later: `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan laws:import`, then the line in step 7.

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
