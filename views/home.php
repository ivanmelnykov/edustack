<?php
/**
 * EduStack — single-page view (rendered by public/index.php).
 *
 * Static semantic markup only; catalog data, filter options and all
 * interactions are handled by public/assets/js/app.js via fetch().
 *
 * @var string|null $dbError set by public/index.php
 */

declare(strict_types=1);

$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EduStack — inteligentna wyszukiwarka kursów IT / Smart IT course search</title>
    <meta name="description" content="EduStack agreguje kursy IT z Coursera, Udemy i Pluralsight oraz wyszukuje je za pomocą AI (Google Gemini).">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%234f46e5'/%3E%3Cpath d='M8 11l8-4 8 4-8 4-8-4zm0 5l8 4 8-4M8 21l8 4 8-4' stroke='white' stroke-width='2' fill='none' stroke-linejoin='round'/%3E%3C/svg%3E">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">

<a href="#results" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">
    Przejdź do wyników / Skip to results
</a>

<!-- ================================================================ HEADER -->
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3 sm:px-6">
        <a href="./" class="flex items-center gap-2 text-lg font-bold tracking-tight text-slate-900" aria-label="EduStack — strona główna / home">
            <svg class="h-8 w-8" viewBox="0 0 32 32" aria-hidden="true">
                <rect width="32" height="32" rx="8" class="fill-indigo-600"/>
                <path d="M8 11l8-4 8 4-8 4-8-4zm0 5l8 4 8-4M8 21l8 4 8-4" stroke="white" stroke-width="2" fill="none" stroke-linejoin="round"/>
            </svg>
            EduStack
        </a>

        <form id="search-form" class="order-last flex w-full flex-1 basis-full items-center gap-2 md:order-none md:w-auto md:basis-auto" role="search" novalidate>
            <label for="search-input" class="sr-only">Wyszukaj kursy językiem naturalnym / Search courses in natural language</label>
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-indigo-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.8 15.9 9 18.8l-.8-2.9a4.5 4.5 0 0 0-3.1-3.1L2.2 12l2.9-.8a4.5 4.5 0 0 0 3.1-3.1L9 5.2l.8 2.9a4.5 4.5 0 0 0 3.1 3.1l2.9.8-2.9.8a4.5 4.5 0 0 0-3.1 3.1ZM18.3 8.7 18 9.8l-.3-1.1a3.4 3.4 0 0 0-2.4-2.4L14.2 6l1.1-.3a3.4 3.4 0 0 0 2.4-2.4L18 2.2l.3 1.1a3.4 3.4 0 0 0 2.4 2.4l1.1.3-1.1.3a3.4 3.4 0 0 0-2.4 2.4Z"/>
                </svg>
                <input id="search-input" name="q" type="search" maxlength="200" autocomplete="off"
                       placeholder="np. „darmowy kurs frontend dla początkujących” / e.g. “advanced docker”"
                       class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-10 pr-3 text-sm shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            </div>
            <button type="submit" id="search-submit"
                    class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70">
                <span>Szukaj z AI <span class="hidden font-normal opacity-80 sm:inline">/ AI Search</span></span>
            </button>
        </form>

        <div id="header-actions" class="ml-auto flex items-center gap-2 md:ml-0">
            <button type="button" id="filters-toggle" aria-controls="filters-panel" aria-expanded="false"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 lg:hidden">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M7 12h10M10 18h4"/></svg>
                Filtry / Filters
            </button>
            <button type="button" id="admin-toggle" aria-haspopup="dialog" aria-controls="admin-drawer"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V7a4.5 4.5 0 1 0-9 0v3.5m-.75 0h10.5a2.25 2.25 0 0 1 2.25 2.25v6.75a2.25 2.25 0 0 1-2.25 2.25H6.75a2.25 2.25 0 0 1-2.25-2.25v-6.75a2.25 2.25 0 0 1 2.25-2.25Z"/></svg>
                <span id="admin-toggle-label">Admin</span>
                <span id="admin-indicator" class="hidden h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true"></span>
            </button>
        </div>
    </div>
</header>

<?php if ($dbError !== null): ?>
<div class="mx-auto mt-6 max-w-7xl px-4 sm:px-6" role="alert">
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><?= $e($dbError) ?></div>
</div>
<?php endif; ?>

<div class="mx-auto flex max-w-7xl gap-8 px-4 py-6 sm:px-6">

    <!-- ============================================================ SIDEBAR -->
    <aside id="filters-panel" class="hidden w-full shrink-0 lg:block lg:w-64" aria-label="Filtry / Filters">
        <form id="filters-form" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:sticky lg:top-24" novalidate>
            <fieldset>
                <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Platformy / Platforms</legend>
                <div id="filter-platforms" class="space-y-1.5" data-filter="platform_ids">
                    <p class="text-sm text-slate-400">Ładowanie… / Loading…</p>
                </div>
            </fieldset>

            <fieldset>
                <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Technologie / Technologies</legend>
                <div id="filter-technologies" class="grid grid-cols-2 gap-x-2 gap-y-1.5 lg:grid-cols-1" data-filter="tech_ids">
                    <p class="text-sm text-slate-400">Ładowanie… / Loading…</p>
                </div>
            </fieldset>

            <fieldset>
                <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Poziom / Difficulty level</legend>
                <div id="filter-levels" class="space-y-1.5" data-filter="levels"></div>
            </fieldset>

            <fieldset>
                <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Cena / Price</legend>
                <div id="filter-price" class="space-y-1.5" data-filter="price_type">
                    <label class="filter-option flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-slate-50" data-value="">
                        <input type="radio" name="price_type" value="" checked class="h-4 w-4 border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Wszystkie / All</span>
                    </label>
                    <label class="filter-option flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-slate-50" data-value="free">
                        <input type="radio" name="price_type" value="free" class="h-4 w-4 border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Darmowe / Free</span>
                    </label>
                    <label class="filter-option flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-slate-50" data-value="paid">
                        <input type="radio" name="price_type" value="paid" class="h-4 w-4 border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Płatne / Paid</span>
                    </label>
                </div>
            </fieldset>

            <button type="button" data-action="reset"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                Resetuj filtry / Reset
            </button>
        </form>
    </aside>

    <!-- ============================================================ RESULTS -->
    <main id="results" class="min-w-0 flex-1" tabindex="-1">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p id="results-count" class="text-sm text-slate-600" aria-live="polite" aria-atomic="true">&nbsp;</p>
            <div class="flex w-full items-center gap-2 sm:w-auto">
                <label for="sort-select" class="whitespace-nowrap text-sm text-slate-600">Sortuj / Sort:</label>
                <select id="sort-select" name="sort"
                        class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white py-2 pl-3 pr-8 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                    <option value="rating_desc">Najwyżej oceniane / Top rated</option>
                    <option value="price_asc">Cena rosnąco / Price: low to high</option>
                    <option value="price_desc">Cena malejąco / Price: high to low</option>
                    <option value="newest">Najnowsze / Newest</option>
                </select>
                <button type="button" data-action="reset"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    Reset
                </button>
            </div>
        </div>

        <!-- AI interpretation bar (filled by syncAiFilters) -->
        <div id="ai-bar" class="mb-4 hidden rounded-2xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900" role="status" aria-live="polite"></div>

        <div id="status-message" class="mb-4 hidden rounded-xl px-4 py-3 text-sm" role="alert"></div>

        <div id="course-grid" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-busy="true"></div>

        <div id="empty-state" class="hidden rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <p class="text-base font-semibold text-slate-700">Brak kursów spełniających kryteria / No matching courses</p>
            <p class="mt-1 text-sm text-slate-500">Zmień zapytanie lub filtry. / Try a different query or fewer filters.</p>
            <button type="button" data-action="reset"
                    class="mt-4 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                Pokaż wszystkie kursy / Show all courses
            </button>
        </div>
    </main>
</div>

<footer class="border-t border-slate-200 py-6 text-center text-xs text-slate-500">
    EduStack — praca inżynierska, Wydział Informatyki ZUT w Szczecinie · Wyszukiwanie AI: Google Gemini
</footer>

<!-- ================================================= COURSE PREVIEW MODAL -->
<!-- Filled by openCoursePreview(course) in app.js (textContent only). -->
<div id="course-modal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" data-dialog-close aria-hidden="true"></div>
    <div class="pointer-events-none relative flex min-h-full items-center justify-center p-4">
        <section role="dialog" aria-modal="true" aria-labelledby="course-modal-title" aria-describedby="course-modal-description"
                 class="pointer-events-auto relative flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-start gap-3 border-b border-slate-100 px-6 pb-4 pt-6">
                <div class="min-w-0 flex-1">
                    <div id="course-modal-platform" class="mb-2"></div>
                    <h2 id="course-modal-title" class="text-xl font-bold leading-snug text-slate-900"></h2>
                </div>
                <button type="button" data-dialog-close
                        class="-mr-2 -mt-2 rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        aria-label="Zamknij podgląd / Close preview">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                <ul id="course-modal-badges" class="flex flex-wrap gap-2" aria-label="Szczegóły kursu / Course details"></ul>
                <p id="course-modal-description" class="whitespace-pre-line text-sm leading-relaxed text-slate-700"></p>
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Technologie / Technologies</h3>
                    <ul id="course-modal-techs" class="flex flex-wrap gap-1.5"></ul>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Link docelowy / Destination</h3>
                    <p class="text-sm text-slate-600">
                        Zostaniesz przekierowany do / You will be taken to:
                        <strong id="course-modal-domain" class="font-semibold text-slate-900"></strong>
                    </p>
                    <p id="course-modal-url" class="mt-1 break-all font-mono text-xs text-slate-500"></p>
                    <p id="course-modal-url-warning" class="mt-2 hidden text-sm font-medium text-red-700" role="alert">
                        Nieprawidłowy lub niebezpieczny adres URL — link zablokowany. / Invalid or unsafe URL — link blocked.
                    </p>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50 px-6 py-4 sm:flex-row sm:justify-end">
                <button type="button" data-dialog-close
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    Zamknij / Close
                </button>
                <a id="course-modal-cta" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 aria-disabled:pointer-events-none aria-disabled:opacity-50">
                    Przejdź do kursu / Go to Course
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6m0-6L10 14M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
                    <span class="sr-only">(otwiera się w nowej karcie / opens in a new tab)</span>
                </a>
            </div>
        </section>
    </div>
</div>

<!-- ========================================================= ADMIN DRAWER -->
<div id="admin-drawer" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-slate-900/50" data-dialog-close aria-hidden="true"></div>
    <section role="dialog" aria-modal="true" aria-labelledby="admin-drawer-title"
             class="absolute inset-y-0 right-0 flex w-full max-w-lg flex-col bg-white shadow-2xl">
        <div class="flex items-center gap-3 border-b border-slate-200 px-6 py-4">
            <h2 id="admin-drawer-title" class="flex-1 text-lg font-bold text-slate-900">Panel administratora / Admin panel</h2>
            <button type="button" data-dialog-close
                    class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    aria-label="Zamknij panel / Close panel">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-6 py-5">
            <!-- Logged out: login form (POST api/auth.php) -->
            <form id="admin-login-form" class="space-y-4" novalidate>
                <p class="text-sm text-slate-600">Zaloguj się, aby zarządzać kursami. / Sign in to manage courses.</p>
                <div>
                    <label for="admin-username" class="mb-1 block text-sm font-medium text-slate-700">Login / Username</label>
                    <input id="admin-username" name="username" type="text" autocomplete="username" required maxlength="50"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                </div>
                <div>
                    <label for="admin-password" class="mb-1 block text-sm font-medium text-slate-700">Hasło / Password</label>
                    <input id="admin-password" name="password" type="password" autocomplete="current-password" required
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                </div>
                <p id="admin-login-error" class="hidden rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"></p>
                <button type="submit"
                        class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70">
                    Zaloguj / Log in
                </button>
            </form>

            <!-- Logged in: add course form + course list -->
            <div id="admin-panel" class="hidden space-y-8">
                <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3 text-sm">
                    <span>Zalogowano jako / Signed in as <strong id="admin-username-display" class="text-slate-900"></strong></span>
                    <button type="button" id="admin-logout"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Wyloguj / Logout
                    </button>
                </div>

                <form id="admin-course-form" class="space-y-4" novalidate>
                    <h3 class="text-base font-semibold text-slate-900">Dodaj kurs / Add course</h3>
                    <div>
                        <label for="admin-title" class="mb-1 block text-sm font-medium text-slate-700">Tytuł / Title</label>
                        <input id="admin-title" name="title" type="text" required maxlength="255"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="admin-platform" class="mb-1 block text-sm font-medium text-slate-700">Platforma / Platform</label>
                            <select id="admin-platform" name="platform_id" required
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30"></select>
                        </div>
                        <div>
                            <label for="admin-level" class="mb-1 block text-sm font-medium text-slate-700">Poziom / Level</label>
                            <select id="admin-level" name="level" required
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30"></select>
                        </div>
                    </div>
                    <div>
                        <label for="admin-url" class="mb-1 block text-sm font-medium text-slate-700">URL kursu / Course URL</label>
                        <input id="admin-url" name="url" type="url" required maxlength="500" placeholder="https://"
                               class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="admin-price" class="mb-1 block text-sm font-medium text-slate-700">Cena / Price ($)</label>
                            <input id="admin-price" name="price" type="number" required min="0" step="0.01" value="0"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                        </div>
                        <div>
                            <label for="admin-rating" class="mb-1 block text-sm font-medium text-slate-700">Ocena / Rating</label>
                            <input id="admin-rating" name="rating" type="number" required min="1" max="5" step="0.1" value="4.5"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                        </div>
                        <div>
                            <label for="admin-duration" class="mb-1 block text-sm font-medium text-slate-700">Czas / Duration</label>
                            <input id="admin-duration" name="duration" type="text" required maxlength="20" placeholder="42h"
                                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                        </div>
                    </div>
                    <div>
                        <label for="admin-description" class="mb-1 block text-sm font-medium text-slate-700">Opis / Description</label>
                        <textarea id="admin-description" name="description" required rows="4"
                                  class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30"></textarea>
                    </div>
                    <fieldset>
                        <legend class="mb-1 text-sm font-medium text-slate-700">Technologie / Technologies</legend>
                        <div id="admin-techs" class="grid grid-cols-2 gap-x-2 gap-y-1 sm:grid-cols-3"></div>
                    </fieldset>
                    <p id="admin-form-error" class="hidden rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"></p>
                    <button type="submit"
                            class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70">
                        Dodaj kurs / Add course
                    </button>
                </form>

                <div>
                    <h3 class="mb-2 text-base font-semibold text-slate-900">Kursy w katalogu / Courses in catalog <span id="admin-course-count" class="font-normal text-slate-500"></span></h3>
                    <ul id="admin-course-list" class="divide-y divide-slate-100 rounded-xl border border-slate-200"></ul>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Toast notifications -->
<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-full max-w-sm flex-col gap-2 px-4 sm:px-0" aria-live="polite" aria-atomic="false"></div>

<script type="module" src="assets/js/app.js"></script>
</body>
</html>
