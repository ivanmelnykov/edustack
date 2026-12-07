# EduStack — inteligentna wyszukiwarka kursów IT / Smart IT course search

Practical artifact of the BEng thesis *„Opracowanie systemu do inteligentnego wyszukiwania i agregacji kursów w branży IT”*
(West Pomeranian University of Technology in Szczecin — Faculty of Computer Science).

EduStack aggregates IT courses from **Coursera**, **Udemy** and **Pluralsight** into one catalog and lets users search it
in natural language (Polish or English). A query such as *„darmowy kurs frontend dla początkujących”* is interpreted by
**Google Gemini** (`gemini-3.5-flash-lite`) into structured filters (technologies, level, price type), which are applied to the
catalog and shown in the sidebar. When the AI is unavailable the system falls back to keyword search.

The binding specification is [PLAN.md](PLAN.md); this README describes how to run and verify the system.

---

## 1. Requirements

| Component | Version | Notes |
|---|---|---|
| PHP | 8.1+ (tested on 8.2.12 and 8.5) | extensions: `pdo_mysql`, `curl`, `mbstring`, `json` |
| MySQL / MariaDB | MySQL 8.x / MariaDB 10.4+ (tested on XAMPP's MariaDB 10.4.32 only) | InnoDB, `utf8mb4`, CHECK constraints |
| Web server | Apache from XAMPP, or PHP's built-in server | no Composer, no build step |
| Browser | any current browser | Tailwind CSS is loaded from its CDN |
| Gemini API key | optional | without it, AI search is disabled and keyword search is used |

## 2. Setup (XAMPP on Windows)

1. Put the project in `C:\xampp\htdocs\edustack` and start **Apache** and **MySQL** in the XAMPP Control Panel.

2. Create the database and load the seed data (22 courses, 3 platforms, 12 technologies, 1 admin):

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "source database/schema.sql"
   ```
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "source database/seed.sql"
   ```
   (bash / cmd: `mysql -u root < database/schema.sql` and `mysql -u root < database/seed.sql`.)
   `schema.sql` drops and recreates all tables, so re-running both files restores the initial state.

3. Create the local configuration (this file is git-ignored and must never be committed):

   ```powershell
   Copy-Item config/database.example.php config/database.php
   ```
   It reads `DB_HOST` (default `127.0.0.1`), `DB_PORT` (`3306`), `DB_NAME` (`edustack`), `DB_USER` (`root`),
   `DB_PASS` (empty) and `GEMINI_API_KEY` from the environment; edit the defaults in your copy if needed.

4. Provide the Gemini API key (optional) — either as an environment variable, or for Apache in
   `C:\xampp\apache\conf\httpd.conf`:

   ```apache
   SetEnv GEMINI_API_KEY "your-key-here"
   ```
   then restart Apache. Alternatively put it as the default value in your local `config/database.php`.
   PHP's cURL needs a CA bundle for HTTPS; XAMPP ships one at `C:\xampp\apache\bin\curl-ca-bundle.crt`
   (`curl.cainfo` in `php.ini`).

5. Open **http://localhost/edustack/public/**.

   Without Apache you can use the built-in server instead:

   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8099 -t public
   ```
   and open http://127.0.0.1:8099/.

> **Web root.** Only `public/` is meant to be web-accessible. Because the default XAMPP layout puts the whole project
> under `htdocs`, the root [`.htaccess`](.htaccess) denies every request (`Require all denied`) and
> [`public/.htaccess`](public/.htaccess) re-allows the web root — so `config/`, `database/`, `src/`, `views/`, `tests/`,
> `.git/` and the project files answer **403**, and so does `http://localhost/edustack/` itself (use `/edustack/public/`).
> This needs `AllowOverride All` (the XAMPP default for `htdocs`). For a real deployment, point the Apache
> `DocumentRoot` (or a VirtualHost) at `public/` instead.

### Admin account (development only)

Username **`admin`**. The development password is documented in the comment block at the top of
[`database/seed.sql`](database/seed.sql) (line starting with `-- password:`); only its bcrypt hash is stored in the
database. **Change it before any deployment**:

```powershell
C:\xampp\php\php.exe -r "echo password_hash('NEW-PASSWORD', PASSWORD_BCRYPT, ['cost' => 12]), PHP_EOL;"
```
and `UPDATE admins SET password_hash = '<hash>' WHERE username = 'admin';`.
Keep cost 12: it must match `DUMMY_BCRYPT_HASH` in `src/bootstrap.php`, or login timing reveals which accounts exist.

---

## 3. Architecture

Layered architecture without a framework; the browser talks to the backend only through a JSON API (no page reloads).

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Presentation   views/home.php (HTML5 + Tailwind)                         │
│                public/assets/js/app.js (ES6 module, Fetch API)           │
└───────────────────────────────┬──────────────────────────────────────────┘
                                │ fetch() — JSON over HTTP
┌───────────────────────────────▼──────────────────────────────────────────┐
│ API            public/api/search.php   public/api/auth.php               │
│                public/api/admin_courses.php      (src/bootstrap.php)     │
└───────────────┬──────────────────────────────────────┬───────────────────┘
                │                                      │
┌───────────────▼───────────────┐      ┌───────────────▼───────────────────┐
│ Model                          │      │ Service                           │
│ src/Models/CourseModel.php     │      │ src/Services/AiSearchService.php  │
│ (PDO prepared statements)      │      │ (cURL → Google Gemini API)        │
└───────────────┬───────────────┘      └───────────────┬───────────────────┘
                │                                      │ HTTPS, x-goog-api-key
┌───────────────▼───────────────┐      ┌───────────────▼───────────────────┐
│ MySQL / MariaDB `edustack`     │      │ gemini-3.5-flash-lite             │
│                                │      │ :generateContent                  │
└───────────────────────────────┘      └───────────────────────────────────┘
```

| Path | Responsibility |
|---|---|
| `public/index.php` | Entry point: checks the DB connection, sends security headers (CSP, `X-Frame-Options`, …), renders `views/home.php`. |
| `views/home.php` | Static semantic markup: header with AI search, filter sidebar, results grid, Course Preview Modal, Admin drawer. |
| `public/assets/js/app.js` | Client controller: catalog loading, filters, sorting, `syncAiFilters()`, Reset, `openCoursePreview()`, admin drawer. |
| `public/api/search.php` | Catalog search (manual filters + optional AI analysis) and filter metadata. |
| `public/api/auth.php` | Admin session login / logout / status. |
| `public/api/admin_courses.php` | Authenticated course create (POST) and delete (DELETE). |
| `src/Models/CourseModel.php` | `findCourses()`, `getCourseById()`, `getPlatforms()`, `getTechnologies()`, `createCourse()` (transaction), `deleteCourse()`. |
| `src/Services/AiSearchService.php` | `analyzeQuery()` → Gemini → `parseAiResponse()` with validation; graceful fallback to `emptyFilters()`. |
| `src/bootstrap.php` | Autoloader, config loader, JSON response helpers, session helpers. |
| `database/schema.sql`, `seed.sql` | 5 tables (`platforms`, `courses`, `technologies`, `course_technologies`, `admins`) and seed data. |
| `tests/verify_system.php` | CLI verification suite (section 6). |

### Request flow — AI search

1. The user submits *„darmowy kurs frontend dla początkujących”*; `app.js` calls
   `GET api/search.php?q=…&ai=1` plus the current sidebar filters and sort (a newer request aborts the previous one).
2. `search.php` validates and casts every parameter, then calls `AiSearchService::analyzeQuery()`.
3. The service sends the **technology list (`id: name`) as the system instruction** and the **user query as a separate
   user turn** (so instructions and untrusted input stay apart), with a JSON `responseSchema`.
4. The model's JSON is validated: unknown technology IDs, levels outside the ENUM and unexpected price types are dropped.
   Any failure (no key, timeout, HTTP 429/5xx, invalid JSON) returns empty filters — never a PHP warning.
5. AI filters are merged with the manual ones (union; AI price type only if none was chosen manually). If the AI
   recognised anything, the raw text is **not** used as a keyword; otherwise keyword search (`LIKE` on title,
   description and technology names) is used.
6. `CourseModel::findCourses()` runs one prepared query (+ one for technology tags) and returns the courses.
7. The response includes `ai_filters`, `ai_status` and the effective `filters`; `syncAiFilters()` ticks the matching
   sidebar options, marks them with an **AI** badge and shows the interpretation bar — or a notice that keyword search was used.

---

## 4. API reference

All endpoints return `Content-Type: application/json; charset=utf-8` with `{"success": true, …}` or
`{"success": false, "error": "…"}` and a matching HTTP status.

### `GET api/search.php`

| Parameter | Type | Description |
|---|---|---|
| `q` | string ≤ 200 chars | keyword or natural-language query (longer → 400) |
| `ai` | `1` | analyse `q` with Gemini |
| `platform_ids[]` | int list | `1` Coursera, `2` Udemy, `3` Pluralsight |
| `tech_ids[]` | int list | technology IDs (OR semantics) |
| `levels[]` | `Beginner` \| `Intermediate` \| `Advanced` | |
| `price_type` | `free` \| `paid` | |
| `sort` | `rating_desc` (default) \| `price_asc` \| `price_desc` \| `newest` | whitelisted |
| `meta` | `1` | return `platforms`, `technologies`, `levels`, `sort_options` instead of courses |

List parameters also accept a comma-separated string (`tech_ids=3,6`).
Response: `{success, count, courses[], ai_used, ai_status, ai_filters{ai_tech_ids, ai_levels, ai_price_type}, filters}`.
`ai_status` is `ok`, `disabled` (no key), `skipped` (no query / no AI) or `error` (fallback used).

### `api/auth.php`

| Request | Result |
|---|---|
| `GET` | `{success, authenticated, username}` |
| `POST {"action":"login","username":"…","password":"…"}` | 200 + session, or **401** `Invalid username or password.` |
| `POST {"action":"logout"}` | 200, session destroyed |

POST bodies must be `Content-Type: application/json` (otherwise **415**).

### `api/admin_courses.php` (admin session required, otherwise **401**)

| Request | Result |
|---|---|
| `POST` JSON `{title, platform_id, url, price, rating, duration, level, description, tech_ids[]}` | **201** `{success, id, course}`; 400 on validation error or unknown platform/technology (transaction rolled back); 415 for non-JSON |
| `DELETE ?id=N` | 200 `{success, id}`; 400 invalid id; 404 not found |
| any other method | **405** with `Allow: POST, DELETE` |

---

## 5. Security measures

- **SQL injection:** every query uses `PDO::prepare()` + `execute()` with bound values (`EMULATE_PREPARES = false`);
  `IN (…)` lists get one placeholder per cast integer; `LIKE` wildcards are escaped; sorting uses a server-side
  whitelist map, never raw input.
- **Passwords:** bcrypt via `password_hash()` / `password_verify()`; unknown usernames are checked against a fixed dummy
  hash of the same cost (12), so both cases run exactly one verification; failed logins wait 300 ms and return a generic message.
- **Sessions:** custom cookie `EDUSTACKSESSID` with `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, strict mode,
  `session_regenerate_id(true)` on login, 2-hour idle timeout.
- **CSRF:** state-changing requests require a JSON body (`415` otherwise) and SameSite cookies; cross-site HTML forms
  cannot produce `application/json` requests.
- **XSS:** the client builds the DOM with `textContent` / `createElement` only — never `innerHTML` with data. The page
  sends a Content-Security-Policy (`script-src 'self' https://cdn.tailwindcss.com`, `connect-src 'self'`,
  `frame-ancestors 'none'`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`.
- **External links:** the preview modal accepts only absolute `http:`/`https:` URLs (`new URL()`); the CTA opens with
  `target="_blank" rel="noopener noreferrer"`. The backend validates course URLs the same way.
- **AI input/output:** the query is length-limited and sent as a separate user turn; the model output is treated as
  untrusted and validated against the database and ENUM whitelists. The API key travels in the `x-goog-api-key`
  header (never in URLs or logs) and lives only in git-ignored configuration.
- **Errors:** stack traces are never shown; failures are logged with `error_log()` and returned as generic JSON errors.

---

## 6. Automated verification — `tests/verify_system.php`

Run against a freshly seeded database:

```powershell
C:\xampp\php\php.exe tests/verify_system.php
```

| Option | Effect |
|---|---|
| `--live` (or `GEMINI_API_KEY` set) | adds a live Gemini smoke test |
| `EDUSTACK_BASE_URL=http://localhost/edustack/public` | adds HTTP checks against the running app; only an Apache URL also runs the two 403 checks |

With the HTTP checks enabled (PowerShell):

```powershell
$env:EDUSTACK_BASE_URL = 'http://localhost/edustack/public'; C:\xampp\php\php.exe tests/verify_system.php --live
```

The suite prints `[PASS]` / `[FAIL]` / `[SKIP]` per check and exits with code `1` on any failure. It covers:

0. **Seed data** — 22 courses, 3 platforms, 12 technologies, 42 links, only allowed course URLs.
1. **AI parsing & fallback** (offline, using the injectable HTTP transport) — valid/fenced JSON, dropping unknown IDs,
   invalid levels and price types; request shape (query in a separate user turn, JSON schema, no `temperature`);
   malformed JSON, empty text, HTTP 500, HTTP 429, network failure, blocked prompt, a throwing transport, missing
   API key and empty query all return `emptyFilters()` with **no PHP warnings**.
2. **SQL filtering & sorting** — free (8) / paid (14), platform, technology (OR), level, combined criteria, keyword
   search, all four sort orders checked for monotonic order, unknown sort fallback, SQL-injection strings.
3. **Admin auth & CRUD integrity** — bcrypt hash and `password_verify()`, course + technology links created,
   invalid technology ID → exception and **rollback** (no orphan rows), validation errors, delete with
   `ON DELETE CASCADE`, deleting a missing ID returns `false`. Test rows (`[TEST] …`) are removed in a `finally` block.
4. **HTTP API** — anonymous `POST`/`DELETE` on `admin_courses.php` → **401**, `GET` → 405, form-encoded login → 415,
   wrong password → 401, search API metadata, free filter and the 200-character limit.
5. **Preview, file protection, performance, UI** — course preview fields and markup (FR-07), `.htaccess` rules and
   Apache 403s (NFR-04), AI call limits, indexes, request abort and a sub-second search (NFR-06), responsive and
   bilingual markers (NFR-07). The FR-07 and NFR-07 checks read source files; they do not drive a browser.

Result on 7 December 2026 (test runner PHP 8.5.11, HTTP checks against Apache 2.4.58 with PHP 8.2.12, MariaDB 10.4.32,
`--live`): **105 passed, 0 failed, 0 skipped**. The live checks depend on the external service, whose latency varies,
and can fail intermittently.

---

## 7. Manual test scenarios

| # | Steps | Expected result |
|---|---|---|
| 1 | Open the home page | 22 courses, sorted by rating; filter options loaded |
| 2 | Search *„darmowy kurs frontend dla początkujących”* | AI ticks frontend technologies (e.g. HTML/CSS, JavaScript, React, Angular, TypeScript), **Beginner** and **Free**, each with an *AI* badge; interpretation bar shown; only free beginner frontend courses listed |
| 3 | After step 2, choose **Paid** manually | the manual choice is kept; the AI query text is not reused as a keyword |
| 4 | Search *„advanced docker”* | previous AI selections are cleared; Docker + Advanced → *Docker for Software Development: React Apps* |
| 5 | Search *„build 3D games”* | no AI criteria; amber notice “keyword search used”; empty state with *Show all courses* |
| 6 | Change sort to *Price: low to high* / *Newest* | order changes without a page reload |
| 7 | Click **Reset** | query, filters, AI highlights and sort cleared; 22 courses |
| 8 | Click a course card or **Podgląd / Preview** | preview modal with title, platform, full description, level/price/rating/duration badges, technologies, destination domain and full URL; focus is on *Przejdź do kursu / Go to Course* |
| 9 | In the modal press `Tab` repeatedly, then `Escape`; reopen and click the backdrop; reopen and click *Zamknij / Close* | focus stays inside the modal; each action closes it and focus returns to the card's Preview button |
| 10 | Click *Przejdź do kursu / Go to Course* | the course page opens in a new tab (`noopener noreferrer`) |
| 11 | **Admin** → log in with a wrong password | generic error; password field cleared |
| 12 | Log in as `admin` | Add Course form, course list and *Delete* buttons on the cards appear |
| 13 | Add a course (with technologies) | success toast; the course appears in the list and in the catalog |
| 14 | Delete that course (confirm the dialog) | success toast; removed from list and catalog; cancelling the dialog changes nothing |
| 15 | Log out in another tab (or wait 2 h), then try to delete | toast “Session expired”; the drawer returns to the login form; nothing deleted |
| 16 | `curl -X DELETE "http://localhost/edustack/public/api/admin_courses.php?id=1"` without a session | HTTP **401** `{"success":false,"error":"Unauthorized"}` |
| 17 | Remove the Gemini key and search *„python”* | notice “AI is disabled (no API key) — keyword search used”; Python courses listed |
| 18 | Stop MySQL and reload | HTTP 503 with a bilingual database error banner (no stack trace) |
| 19 | Narrow the window to a phone width | *Filters* button toggles the sidebar; modal and drawer fit the screen |

---

## 8. Project structure

```
edustack/
├── .gitignore              # excludes config/database.php and .env
├── .htaccess               # Apache: deny everything outside public/
├── PLAN.md                 # binding implementation roadmap
├── README.md
├── config/
│   ├── database.example.php   # tracked template
│   └── database.php           # local copy (git-ignored)
├── database/
│   ├── schema.sql
│   └── seed.sql
├── src/
│   ├── bootstrap.php
│   ├── Models/CourseModel.php
│   └── Services/AiSearchService.php
├── views/
│   └── home.php
├── public/
│   ├── .htaccess          # Apache: re-allow the web root
│   ├── index.php
│   ├── api/
│   │   ├── search.php
│   │   ├── auth.php
│   │   └── admin_courses.php
│   └── assets/js/app.js
└── tests/
    └── verify_system.php
```

Course data comes from the 18 verified URLs listed in PLAN.md §2.2 plus 4 free beginner backend courses added later
(`seed.sql`, courses 19–22); descriptions are original summaries written
for this project. Course titles and platform names belong to their respective owners.
