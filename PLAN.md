# EduStack — Implementation Roadmap

> Practical engineering artifact for the BEng thesis *"Opracowanie systemu do inteligentnego wyszukiwania i agregacji kursów w branży IT"* — West Pomeranian University of Technology in Szczecin (ZUT), Faculty of Computer Science.
>
> **This document is binding.** File paths, table/column names, class and method names, JSON contracts and UI behaviours below must match the thesis text 1:1. Any deviation requires updating this file first.

## 0. Tech stack & conventions
- PHP 8.x (no framework, no Composer runtime dependencies), `declare(strict_types=1);` in every PHP file, PSR-4-style namespaces `EduStack\Models`, `EduStack\Services` loaded via a tiny `spl_autoload_register` in each entry point (or a shared `src/bootstrap.php`).
- MySQL 8 / MariaDB 10.6+ via PDO (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES=false`, `utf8mb4`).
- Frontend: semantic HTML5 + Tailwind CSS (CDN) + Vanilla ES6+ (`fetch`), no build step.
- Local runtime: XAMPP (Apache docroot → `public/`, or `http://localhost/edustack/public/`).
- **Security invariant:** every SQL statement in `CourseModel` and all `public/api/*` endpoints uses `PDO::prepare()` + `PDOStatement::execute()`. No string-concatenated user input in SQL. Sorting uses a server-side whitelist map, never raw input.
- All API responses: `Content-Type: application/json; charset=utf-8`, body `{ "success": bool, ... }`, errors `{ "success": false, "error": "message" }` with proper HTTP codes (400, 401, 404, 405, 500).
- UI copy is bilingual where specified (`"Polish / English"`).

## 1. Directory & file structure (exact)
```
edustack/
├── .gitignore
├── .htaccess              # Apache: deny everything outside public/ (added after M7)
├── PLAN.md
├── README.md
├── config/
│   ├── database.example.php   # tracked template
│   └── database.php           # gitignored, local copy of the template
├── database/
│   ├── schema.sql
│   └── seed.sql
├── src/
│   ├── Models/CourseModel.php
│   └── Services/AiSearchService.php
├── views/
│   └── home.php
├── public/
│   ├── .htaccess          # Apache: re-allow the web root, no directory listings
│   ├── index.php
│   ├── api/
│   │   ├── search.php
│   │   ├── auth.php
│   │   └── admin_courses.php
│   └── assets/js/app.js
└── tests/
    └── verify_system.php
```

### `config/database.php` contract
Returns an associative array (same shape in `database.example.php`, with placeholder credentials):
```php
return [
    'pdo'            => new PDO($dsn, $user, $pass, $options),   // edustack, utf8mb4
    'gemini_api_key' => getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? ''), // optional hard-coded fallback for local dev
];
```
Entry points do `$config = require __DIR__ . '/../../config/database.php';`. A connection failure returns HTTP 500 JSON (API) or a friendly error page (index), never a stack trace.

## 2. Database (`edustack`)

### 2.1 `database/schema.sql`
`CREATE DATABASE IF NOT EXISTS edustack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; USE edustack;` then drop tables in FK-safe order and create (InnoDB):

| Table | Columns |
|---|---|
| `platforms` | `id` INT UNSIGNED PK AI, `name` VARCHAR(100) NOT NULL UNIQUE, `website_url` VARCHAR(255) NOT NULL |
| `courses` | `id` INT UNSIGNED PK AI, `title` VARCHAR(255) NOT NULL, `platform_id` INT UNSIGNED NOT NULL FK→`platforms.id`, `url` VARCHAR(500) NOT NULL, `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 (`0.00` = free), `rating` DECIMAL(2,1) NOT NULL (CHECK 1.0–5.0), `duration` VARCHAR(20) NOT NULL (e.g. `'42h'`), `level` ENUM('Beginner','Intermediate','Advanced') NOT NULL, `description` TEXT NOT NULL, `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP |
| `technologies` | `id` INT UNSIGNED PK AI, `name` VARCHAR(50) NOT NULL UNIQUE |
| `course_technologies` | `course_id` FK→`courses.id` ON DELETE CASCADE, `technology_id` FK→`technologies.id` ON DELETE CASCADE, PK (`course_id`,`technology_id`) |
| `admins` | `id` INT UNSIGNED PK AI, `username` VARCHAR(50) NOT NULL UNIQUE, `password_hash` VARCHAR(255) NOT NULL (bcrypt via `PASSWORD_BCRYPT`) |

Indexes: `courses(platform_id)`, `courses(level)`, `courses(price)`, `courses(rating)`, `course_technologies(technology_id)`.

### 2.2 `database/seed.sql`
- **platforms (3):** 1 Coursera `https://www.coursera.org`, 2 Udemy `https://www.udemy.com`, 3 Pluralsight `https://www.pluralsight.com`.
- **technologies (12):** 1 PHP, 2 MySQL, 3 JavaScript, 4 TypeScript, 5 Python, 6 HTML/CSS, 7 React, 8 Angular, 9 Node.js, 10 Docker, 11 Git, 12 SQL. (SQL is added so the PostgreSQL-based SQL Bootcamp is not mis-tagged as MySQL.)
- **admins (1):** `admin` with a bcrypt hash produced once via `php -r "echo password_hash('...', PASSWORD_BCRYPT);"` and pasted as a literal; dev credentials documented in README only, flagged "change before any deployment".
- **courses (18) — ONLY these verified URLs.** Prices in PLN-agnostic decimal (UI shows `$`); Coursera audit-free courses priced `0.00`; Pluralsight priced at the monthly-subscription equivalent. Each row gets an original 2–3 sentence `description` (written by us, not copied from the platform) and staggered `created_at` values so `newest` sorting is observable.

| # | Platform | URL slug | Title (as listed) | Price | Rating | Duration | Level | Technologies |
|---|---|---|---|---|---|---|---|---|
| 1 | Coursera | html-css-javascript-for-web-developers | HTML, CSS, and Javascript for Web Developers | 0.00 | 4.7 | 40h | Beginner | HTML/CSS, JavaScript |
| 2 | Coursera | microsoft-web-development-with-python | Web Development with Python | 49.00 | 4.4 | 18h | Intermediate | Python, HTML/CSS |
| 3 | Coursera | duke-programming-web | Programming Foundations with JavaScript, HTML and CSS | 0.00 | 4.6 | 26h | Beginner | JavaScript, HTML/CSS |
| 4 | Coursera | bits-web-programming-with-css-javascript-html | Web Programming with CSS, JavaScript and HTML | 49.00 | 4.3 | 15h | Beginner | HTML/CSS, JavaScript |
| 5 | Coursera | introduction-to-web-development | Introduction to Web Development | 0.00 | 4.6 | 25h | Beginner | HTML/CSS, JavaScript |
| 6 | Coursera | web-development-fundamentals-html-css-javascript | Web Development Fundamentals: HTML, CSS & JavaScript | 0.00 | 4.4 | 12h | Beginner | HTML/CSS, JavaScript |
| 7 | Udemy | the-complete-javascript-course | The Complete JavaScript Course: From Zero to Expert! | 89.99 | 4.7 | 69h | Intermediate | JavaScript |
| 8 | Udemy | 100-days-of-code | 100 Days of Code: The Complete Python Pro Bootcamp | 84.99 | 4.7 | 56h | Beginner | Python, Git |
| 9 | Udemy | react-the-complete-guide-incl-redux | React — The Complete Guide (incl. Next.js, Redux) | 94.99 | 4.6 | 71h | Intermediate | React, JavaScript |
| 10 | Udemy | the-complete-sql-bootcamp | The Complete SQL Bootcamp: Go from Zero to Hero | 74.99 | 4.7 | 9h | Beginner | SQL |
| 11 | Udemy | the-complete-web-development-bootcamp | The Complete Full-Stack Web Development Bootcamp | 89.99 | 4.7 | 61h | Beginner | HTML/CSS, JavaScript, Node.js, React, Git |
| 12 | Udemy | the-complete-nodejs-developer-course-2 | The Complete Node.js Developer Course | 84.99 | 4.6 | 35h | Intermediate | Node.js, JavaScript |
| 13 | Pluralsight | fundamentals-php | PHP Fundamentals | 29.00 | 4.5 | 5h | Beginner | PHP |
| 14 | Pluralsight | working-databases-php | Working with Databases in PHP | 29.00 | 4.4 | 3h | Intermediate | PHP, MySQL |
| 15 | Pluralsight | angular-typescript | Angular with TypeScript | 29.00 | 4.5 | 4h | Intermediate | Angular, TypeScript |
| 16 | Pluralsight | using-typescript-react | Using TypeScript with React | 29.00 | 4.6 | 3h | Intermediate | TypeScript, React |
| 17 | Pluralsight | docker-software-development-react-apps | Docker for Software Development: React Apps | 29.00 | 4.3 | 2h | Advanced | Docker, React |
| 18 | Pluralsight | python-fundamentals | Python Fundamentals | 29.00 | 4.6 | 5h | Beginner | Python |

Full URLs (exact, row # = seed order). No other course URLs may appear in seed data:
1. https://www.coursera.org/learn/html-css-javascript-for-web-developers
2. https://www.coursera.org/learn/microsoft-web-development-with-python
3. https://www.coursera.org/learn/duke-programming-web
4. https://www.coursera.org/learn/bits-web-programming-with-css-javascript-html
5. https://www.coursera.org/learn/introduction-to-web-development
6. https://www.coursera.org/learn/web-development-fundamentals-html-css-javascript
7. https://www.udemy.com/course/the-complete-javascript-course/
8. https://www.udemy.com/course/100-days-of-code/
9. https://www.udemy.com/course/react-the-complete-guide-incl-redux/
10. https://www.udemy.com/course/the-complete-sql-bootcamp/
11. https://www.udemy.com/course/the-complete-web-development-bootcamp/
12. https://www.udemy.com/course/the-complete-nodejs-developer-course-2/
13. https://www.pluralsight.com/courses/fundamentals-php
14. https://www.pluralsight.com/courses/working-databases-php
15. https://www.pluralsight.com/courses/angular-typescript
16. https://www.pluralsight.com/courses/using-typescript-react
17. https://www.pluralsight.com/courses/docker-software-development-react-apps
18. https://www.pluralsight.com/courses/python-fundamentals

## 3. Backend

### 3.1 `src/Services/AiSearchService.php` — `EduStack\Services\AiSearchService`
- `__construct(PDO $pdo, string $apiKey, ?callable $httpClient = null)` — `$httpClient` is an injectable transport (`fn(string $url, string $jsonBody): array{status:int, body:string|false}`) used by tests; default uses cURL.
- `public function analyzeQuery(string $query): array` → always returns the normalised shape
  `{"ai_tech_ids": int[], "ai_levels": string[], "ai_price_type": "free"|"paid"|null}`.
- `private function getTechnologies(): array` — `SELECT id, name FROM technologies ORDER BY name` (prepared).
- `private function buildPrompt(array $technologies): string` — system instructions (the user query is deliberately NOT embedded; it is sent as a separate user turn so instructions and untrusted input stay apart): user query may be Polish or English; return ONLY JSON matching the schema; use only IDs from the provided `id: name` list; map intent (e.g. "frontend" → HTML/CSS, JavaScript, React, Angular, TypeScript; "dla początkujących" → Beginner; "darmowy"/"free" → free); return empty arrays/null when nothing relevant (e.g. "build 3D games" has no matching tech → empty filters).
- `private function callGemini(string $systemPrompt, string $query): ?string` — POST `https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent`, API key in header `x-goog-api-key`, `systemInstruction` = system prompt, user turn = query, `generationConfig.responseMimeType = "application/json"` + `responseSchema` (structured output), no `temperature` (ignored by this model), `thinkingLevel = "minimal"`, cURL timeouts (connect 5s, total 10s), TLS verification on. Returns `null` on cURL error, non-200 (incl. 429 rate limit), or missing `candidates[0].content.parts[0].text`.
- `public function parseAiResponse(string $rawText): array` — strips optional ```json fences, `json_decode` with `JSON_THROW_ON_ERROR` inside try/catch, then **validates**: tech IDs → ints that exist in the DB technology list (unique); levels → intersect with the ENUM whitelist; price type → `free`/`paid` else `null`.
- `public static function emptyFilters(): array` — the fallback shape.
- `public static function hasFilters(array $filters): bool` — true when any AI criterion is set.
- `public function getLastStatus(): string` — `ok` | `disabled` (no key) | `skipped` (empty query) | `error` (fallback taken); exposed by the API as `ai_status` so the UI can tell "AI unavailable" from "nothing recognised".
- **Graceful fallback:** empty API key, empty query, cURL/HTTP failure, rate limit, invalid JSON → `emptyFilters()`; no warnings/notices (no `@` suppression — explicit checks + try/catch), errors logged via `error_log()` only.

### 3.2 `src/Models/CourseModel.php` — `EduStack\Models\CourseModel`
- `__construct(PDO $pdo)`
- `findCourses(array $filters): array` — filters: `q` (string), `platform_ids` (int[]), `tech_ids` (int[]), `levels` (string[]), `price_type` (`free|paid|null`), `sort` (string).
  - Base: `SELECT c.*, p.name AS platform_name FROM courses c JOIN platforms p ON p.id = c.platform_id WHERE 1=1`.
  - `platform_ids` → `c.platform_id IN (?, ?, …)` (placeholders generated per element, values cast to int).
  - `tech_ids` → `c.id IN (SELECT ct.course_id FROM course_technologies ct WHERE ct.technology_id IN (?, …))` (OR semantics: course has any selected tech).
  - `levels` → whitelist-filtered, `c.level IN (?, …)`.
  - `price_type` → `free`: `c.price = 0`; `paid`: `c.price > 0`.
  - `q` → `(c.title LIKE ? OR c.description LIKE ? OR EXISTS (SELECT 1 FROM course_technologies ct2 JOIN technologies t2 ON t2.id = ct2.technology_id WHERE ct2.course_id = c.id AND t2.name LIKE ?))` with `%`/`_` escaped.
  - Sorting whitelist map: `rating_desc` → `c.rating DESC, c.title ASC`; `price_asc` → `c.price ASC, c.rating DESC`; `price_desc` → `c.price DESC, c.rating DESC`; `newest` → `c.created_at DESC, c.id DESC`; unknown/missing → `rating_desc`.
  - Attaches `technologies` (`[{id, name}]`) to each course using one extra prepared query over the result IDs (avoid N+1).
- `getPlatforms(): array`, `getTechnologies(): array` — for sidebar/admin form.
- `getCourseById(int $id): ?array`.
- `createCourse(array $data, array $techIds): int` — validates required fields (title, platform_id, url with `FILTER_VALIDATE_URL` + http/https scheme, price ≥ 0, rating 1.0–5.0, duration, level in ENUM, non-empty description); `beginTransaction()` → INSERT `courses` → INSERT each `course_technologies` row (prepared once, executed per tech) → `commit()`; on any exception `rollBack()` and rethrow. Returns new ID.
- `deleteCourse(int $id): bool` — prepared `DELETE FROM courses WHERE id = ?`; junction rows go via `ON DELETE CASCADE`; returns `rowCount() > 0`.

### 3.3 `public/api/search.php` (GET)
- Params: `q`, `platform_ids[]`, `tech_ids[]`, `levels[]`, `price_type`, `sort`, `ai` (`1` = run AI analysis on `q`).
- Flow: sanitize/cast input → if `ai=1` and `q` non-empty, `AiSearchService::analyzeQuery()` → merge AI filters into manual filters (union for arrays; AI price type only if manual is empty) → **if AI returned any non-empty filter, the free-text `q` is not applied as a LIKE condition** (AI interpretation replaces keyword matching, otherwise "darmowy kurs frontend" would match nothing); else keyword search continues → `CourseModel::findCourses()`.
- Response: `{ success, courses: [...], ai_filters: {ai_tech_ids, ai_levels, ai_price_type}, ai_used: bool, ai_status, count, filters }` (`filters` = the effective filters after merging).
- Also `GET ?meta=1` → `{ success, platforms, technologies }` to populate sidebar/admin form.

### 3.4 `public/api/auth.php`
- Session helpers live in `src/bootstrap.php`: `edustack_start_session()` (cookie `EDUSTACKSESSID`, `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, `use_strict_mode`), `edustack_current_admin()` (2 h idle timeout), `edustack_end_session()`, `edustack_read_json_body()`.
- POST bodies must be `Content-Type: application/json` (else 415) — this also blocks classic cross-site form CSRF.
- `GET` → `{ success: true, authenticated: bool, username|null }` (status).
- `POST {action:"login", username, password}` (JSON body) → prepared `SELECT id, username, password_hash FROM admins WHERE username = ?` → `password_verify()` (a dummy bcrypt check runs for unknown usernames so timing does not reveal them) → `session_regenerate_id(true)`, set `$_SESSION['admin_id']`, `$_SESSION['admin_username']`, `$_SESSION['last_activity']`; failure → 401 with a generic message after a 300 ms delay.
- `POST {action:"logout"}` → clear session, destroy, 200.

### 3.5 `public/api/admin_courses.php`
- Requires `$_SESSION['admin_id']`, otherwise **HTTP 401 Unauthorized** `{success:false, error:"Unauthorized"}` for all write methods.
- `POST` (JSON: title, platform_id, url, price, rating, duration, level, description, tech_ids[]) → `createCourse()` → 201 `{success, id, course}`; validation error, unknown platform/technology id (SQLSTATE 23000, transaction rolled back) or non-array `tech_ids` → 400; non-JSON body → 415.
- `DELETE ?id=N` → `deleteCourse()` → 200 `{success, id}`, 400 for a non-positive/non-integer id, 404 if not found.
- Other methods → 405 with `Allow` header (checked before authentication).

## 4. Frontend

### 4.1 `public/index.php` → `views/home.php`
`index.php` bootstraps config (to detect DB connectivity) and `require`s `views/home.php`. `home.php` is static semantic markup: `<header>` (logo, AI search form, Admin button), `<aside>` filter sidebar (Platforms checkboxes, Technologies checkboxes, Difficulty Levels checkboxes, Price Type radios All/Free/Paid), `<main>` (results count, Sort `<select>`: rating_desc / price_asc / price_desc / newest, AI badge bar, course grid), Course Preview Modal, Admin drawer, `<script type="module" src="assets/js/app.js">`. Tailwind via CDN. Filter options are populated from `search.php?meta=1`.

### 4.2 `public/assets/js/app.js` (ES modules-style, single file, no globals except an `EduStack` namespace object if needed)
- `state` object: current filters, sort, aiFilters, lastCourses, auth.
- `init()` → load meta → render sidebar → `fetchCourses()` → check auth status.
- `fetchCourses({ useAi })` → builds `URLSearchParams` → `fetch('api/search.php?…')` → `renderCourses()`; loading + error states; `AbortController` cancels stale requests.
- Sidebar changes / sort change → `fetchCourses()` (no reload). Search submit → `fetchCourses({ useAi: true, query })`.
- `state.activeKeyword`: when the AI recognised criteria (`ai_used`), the query text is *consumed* and later sidebar/sort requests send no `q`; when the AI fell back, the text stays the active keyword. A new AI query first un-checks options the AI (not the user) selected previously (`data-ai-owned`); a manual change makes an AI-selected option the user's own.
- **`syncAiFilters(aiFilters)`**: checks the matching technology/level checkboxes and price radio, adds an "AI" highlight (ring + badge) to the matched controls, shows an AI summary chip bar ("AI: JavaScript · Beginner · Darmowy / Free"). A **Reset** button clears query, checkboxes, radios, sort, highlights and reloads the initial catalog.
- `renderCourses(courses)` — cards built with `document.createElement` / `textContent` only (no `innerHTML` with data → XSS-safe). Card shows title, platform badge, level, price, rating, technologies, and a "Podgląd / Preview" button. Clicking the card or the button calls `openCoursePreview(course)`; cards do **not** link out directly.
- **`openCoursePreview(course)`** — accessible modal (`role="dialog"`, `aria-modal="true"`, `aria-labelledby`), focus moved into the modal, focus trap, focus restored to the trigger on close. Shows: full title + platform badge; full `description`; badges for level, price (`Darmowy / Free` when `0.00`, otherwise `Intl.NumberFormat` currency), rating `★ X.X / 5.0`, duration, all technology tags; safe URL preview (hostname highlighted + full URL as text, only `http:`/`https:` accepted via `new URL()`); CTA `<a>` "Przejdź do kursu / Go to Course" with `target="_blank" rel="noopener noreferrer"`; "Zamknij / Close" button. Closes on `Escape`, backdrop click, or Close.
- **Admin drawer**: logged out → login form (POST `auth.php`); logged in → Add Course form (title, platform select, URL, price, rating, duration, level, `description` textarea, multi-tech checkboxes) POSTing JSON to `admin_courses.php`, Delete buttons on cards/list (with `confirm()`), Logout. On 401 the UI drops back to the login form. Success/error toasts; list refresh after create/delete.
  - *Implementation notes (M6):* both dialogs share one dialog manager (`openDialog()` / `closeDialog()`): background siblings get `inert` + body scroll lock, `Tab`/`Shift+Tab` are trapped, `Escape` and any `[data-dialog-close]` element (backdrop, ✕, "Zamknij / Close") close it, focus returns to the trigger (or the search box if the trigger was re-rendered). Auth state comes from `GET auth.php` on load (session survives reloads). Delete buttons appear on cards only while logged in; the drawer lists the full catalog (`search.php?sort=newest`) with Delete per row. The client blocks non-http(s) URLs (`safeExternalUrl()`) before POSTing; the server still validates everything. Toasts live in an `aria-live` region excluded from `inert`.

## 5. Verification suite — `tests/verify_system.php`
CLI-only (`php tests/verify_system.php`; exits if `PHP_SAPI !== 'cli'`). Minimal built-in assertion helper printing `[PASS]/[FAIL]` per check and a summary; exit code 1 on any failure (thesis evaluation chapter reports the output).
1. **AI parsing & fallback** (no network needed — uses the injectable `$httpClient`):
   - valid JSON → normalised filters; JSON in ```json fences; unknown tech IDs and invalid levels dropped; invalid price type → null;
   - malformed JSON, empty string, HTTP 500, HTTP 429, cURL failure (`body=false`), empty API key → `emptyFilters()` and **no PHP warnings** (checked via a temporary `set_error_handler` that fails the test).
   - Optional live smoke test against Gemini only when `GEMINI_API_KEY` is set (skipped otherwise).
2. **SQL filtering & sorting** (against seeded DB): free filter returns only `price = 0` (expect 4); paid only `> 0`; platform filter; tech filter (e.g. PHP → 2 courses); level filter; combined multi-criteria; keyword `q`; each sort order verified monotonic; unknown sort falls back safely; SQL-injection-style input (`' OR 1=1 --`) returns 0 rows and does not error.
3. **Admin auth & CRUD integrity**: seeded admin hash verifies with `password_verify()` and rejects a wrong password; `createCourse()` inserts course + tech links; `createCourse()` with an invalid technology ID throws and **rolls back** (course count unchanged, no orphan row); `deleteCourse()` removes the course and cascades junction rows; deleting a non-existent ID returns false. Test rows are prefixed `[TEST]` and cleaned up in a `finally` block.
4. **HTTP 401 check** (optional, when `EDUSTACK_BASE_URL` is set): unauthenticated `POST`/`DELETE` to `admin_courses.php` returns 401.

## 6. README.md
Requirements; setup (XAMPP, `mysql -u root < database/schema.sql`, `… < database/seed.sql`, copy `config/database.example.php` → `config/database.php`, set `GEMINI_API_KEY` via env/Apache `SetEnv`); dev admin credentials; architecture overview (layered: views → JS client → JSON API → Model/Service → MySQL / Gemini) with request-flow description; API reference; security notes (prepared statements, whitelist sort, `password_hash`/`password_verify`, session regeneration, XSS-safe rendering, `noopener noreferrer`); manual test scenarios (e.g. "darmowy kurs frontend dla początkujących" → HTML/CSS + JavaScript + … checked, Beginner, Free; "build 3D games" → no AI filters, graceful keyword fallback; preview modal Escape/backdrop; admin add/delete; 401 when logged out; AI disabled with no key); how to run `tests/verify_system.php`.

## 7. Implementation milestones (commit per milestone)
1. **M0** — Roadmap: `PLAN.md`, `.gitignore`, `git init`. ✅
2. **M1** — Database: `schema.sql`, `seed.sql` (18 verified courses), `config/database.example.php`. ✅
3. **M2** — `CourseModel` (find/create/delete + meta) + `public/api/search.php` (non-AI). ✅
4. **M3** — `AiSearchService` + AI merge in `search.php`. ✅
5. **M4** — `auth.php`, `admin_courses.php`. ✅
6. **M5** — `views/home.php`, `public/index.php`, `app.js` (catalog, filters, sort, `syncAiFilters`, Reset). ✅
7. **M6** — Course Preview Modal (`openCoursePreview`) + Admin drawer. ✅
8. **M7** — `tests/verify_system.php` (all green) + `README.md`. ✅

9. **M7.1** — Hardening: `.htaccess` (project root, `Require all denied`) + `public/.htaccess` (`Require all granted`, `Options -Indexes`) so that under the default XAMPP layout (`htdocs/edustack/`) only `public/` is reachable over HTTP; `config/`, `database/` (incl. the dev-password comment in `seed.sql`), `src/`, `views/`, `tests/`, `.git/` and the Markdown files return 403. Uses only `mod_authz_core` (no `mod_rewrite` dependency); ignored by PHP's built-in server, which serves `public/` via `-t public` anyway. ✅

## 8. Definition of done
- All files from §1 exist at the exact paths; names in §2–§4 match exactly.
- `grep` finds no `->query(` / `->exec(` with interpolated variables in `src/` or `public/api/`.
- `php -l` passes on every PHP file; `php tests/verify_system.php` exits 0.
- Manual scenarios from README pass in the browser with and without `GEMINI_API_KEY`.
- `config/database.php` and `.env` never committed.
