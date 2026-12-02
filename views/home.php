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

        <form id="search-form" class="order-last flex w-full flex-1 basis-full items-center gap-2 md:order-none md:basis-auto" role="search" novalidate>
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

<script type="module" src="assets/js/app.js"></script>
</body>
</html>
