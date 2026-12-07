/**
 * EduStack — SPA client controller (Vanilla ES6+, Fetch API, no build step).
 *
 * Responsibilities:
 *  - load filter metadata and the course catalog from public/api/search.php
 *  - natural-language AI search, manual sidebar filters and sorting (no reloads)
 *  - syncAiFilters(): reflect Gemini-detected criteria in the sidebar
 *  - Reset: restore the initial catalog state
 *  - openCoursePreview(): accessible preview modal shown before leaving the site
 *  - Admin drawer: login/logout (api/auth.php), add/delete courses
 *    (api/admin_courses.php), toasts, 401 → back to the login form
 *
 * Security: all server data is rendered with textContent / DOM APIs only
 * (never innerHTML), so course titles or descriptions cannot inject markup.
 */

'use strict';

// ---------------------------------------------------------------- constants

const API = {
    search: 'api/search.php',
    auth: 'api/auth.php',
    adminCourses: 'api/admin_courses.php',
};

const DEFAULT_SORT = 'rating_desc';

const LEVEL_LABELS = {
    Beginner: 'Początkujący / Beginner',
    Intermediate: 'Średni / Intermediate',
    Advanced: 'Zaawansowany / Advanced',
};

const LEVEL_STYLES = {
    Beginner: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    Intermediate: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    Advanced: 'bg-rose-50 text-rose-700 ring-rose-600/20',
};

const PLATFORM_STYLES = {
    Coursera: 'bg-blue-50 text-blue-700 ring-blue-600/20',
    Udemy: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    Pluralsight: 'bg-pink-50 text-pink-700 ring-pink-600/20',
};

const PRICE_LABELS = {
    free: 'Darmowe / Free',
    paid: 'Płatne / Paid',
};

/** Classes added to sidebar options that were matched by the AI. */
const AI_HIGHLIGHT = ['ring-2', 'ring-indigo-400', 'bg-indigo-50'];

const priceFormatter = new Intl.NumberFormat('pl-PL', { style: 'currency', currency: 'PLN' });

// ---------------------------------------------------------------- state

const state = {
    meta: { platforms: [], technologies: [], levels: [] },
    /** Free-text keyword applied to non-AI requests (empty when the AI consumed the query). */
    activeKeyword: '',
    /** In-flight request, aborted when a newer one starts. */
    controller: null,
    courses: [],
    /** Logged-in admin ({username}) or null. */
    auth: null,
    /** Currently open modal dialog: {root, panel, trigger} or null. */
    dialog: null,
};

// ---------------------------------------------------------------- DOM refs

const dom = {
    searchForm: document.getElementById('search-form'),
    searchInput: document.getElementById('search-input'),
    searchSubmit: document.getElementById('search-submit'),
    filtersForm: document.getElementById('filters-form'),
    filtersPanel: document.getElementById('filters-panel'),
    filtersToggle: document.getElementById('filters-toggle'),
    platforms: document.getElementById('filter-platforms'),
    technologies: document.getElementById('filter-technologies'),
    levels: document.getElementById('filter-levels'),
    price: document.getElementById('filter-price'),
    sort: document.getElementById('sort-select'),
    grid: document.getElementById('course-grid'),
    count: document.getElementById('results-count'),
    aiBar: document.getElementById('ai-bar'),
    status: document.getElementById('status-message'),
    empty: document.getElementById('empty-state'),
    toasts: document.getElementById('toast-region'),
    modal: {
        root: document.getElementById('course-modal'),
        platform: document.getElementById('course-modal-platform'),
        title: document.getElementById('course-modal-title'),
        badges: document.getElementById('course-modal-badges'),
        description: document.getElementById('course-modal-description'),
        techs: document.getElementById('course-modal-techs'),
        domain: document.getElementById('course-modal-domain'),
        url: document.getElementById('course-modal-url'),
        urlWarning: document.getElementById('course-modal-url-warning'),
        cta: document.getElementById('course-modal-cta'),
    },
    admin: {
        toggle: document.getElementById('admin-toggle'),
        toggleLabel: document.getElementById('admin-toggle-label'),
        indicator: document.getElementById('admin-indicator'),
        root: document.getElementById('admin-drawer'),
        loginForm: document.getElementById('admin-login-form'),
        loginError: document.getElementById('admin-login-error'),
        panel: document.getElementById('admin-panel'),
        usernameDisplay: document.getElementById('admin-username-display'),
        logout: document.getElementById('admin-logout'),
        courseForm: document.getElementById('admin-course-form'),
        formError: document.getElementById('admin-form-error'),
        platform: document.getElementById('admin-platform'),
        level: document.getElementById('admin-level'),
        techs: document.getElementById('admin-techs'),
        list: document.getElementById('admin-course-list'),
        listCount: document.getElementById('admin-course-count'),
    },
};

// ---------------------------------------------------------------- helpers

/**
 * Minimal element factory: el('span', { className: 'x', text: 'y' }, child, ...)
 * Only safe DOM properties are set; strings become text nodes.
 */
function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
        if (value === undefined || value === null) continue;
        if (key === 'className') node.className = value;
        else if (key === 'text') node.textContent = value;
        else if (key === 'dataset') Object.assign(node.dataset, value);
        else if (key.startsWith('on') && typeof value === 'function') node.addEventListener(key.slice(2), value);
        else node.setAttribute(key, String(value));
    }
    for (const child of children.flat()) {
        if (child === null || child === undefined || child === false) continue;
        node.append(child instanceof Node ? child : document.createTextNode(String(child)));
    }
    return node;
}

function svgIcon(pathD, className = 'h-4 w-4') {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', className);
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    path.setAttribute('d', pathD);
    svg.append(path);
    return svg;
}

const ICONS = {
    clock: 'M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
    eye: 'M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Zm9.5 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    trash: 'M4 7h16m-10 4v6m4-6v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3',
    sparkles: 'M9.8 15.9 9 18.8l-.8-2.9a4.5 4.5 0 0 0-3.1-3.1L2.2 12l2.9-.8a4.5 4.5 0 0 0 3.1-3.1L9 5.2l.8 2.9a4.5 4.5 0 0 0 3.1 3.1l2.9.8-2.9.8a4.5 4.5 0 0 0-3.1 3.1Z',
};

function formatPrice(price) {
    return Number(price) === 0 ? 'Darmowy / Free' : priceFormatter.format(Number(price));
}

function formatRating(rating) {
    return `★ ${Number(rating).toFixed(1)} / 5.0`;
}

/** Polish plural for "kurs": 1 kurs, 2–4 kursy, 5+ kursów (12–14 kursów). */
function pluralKurs(n) {
    if (n === 1) return 'kurs';
    const mod10 = n % 10;
    const mod100 = n % 100;
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'kursy';
    return 'kursów';
}

function badge(text, styleClasses) {
    return el('span', {
        className: `inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${styleClasses}`,
        text,
    });
}

function techNameById(id) {
    return state.meta.technologies.find((t) => t.id === id)?.name ?? `#${id}`;
}

// ---------------------------------------------------------------- sidebar

function filterOption(type, name, value, label) {
    return el('label', {
        className: 'filter-option flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-sm transition hover:bg-slate-50',
        dataset: { value: String(value) },
    },
        el('input', {
            type,
            name,
            value: String(value),
            className: `h-4 w-4 border-slate-300 text-indigo-600 focus:ring-indigo-500 ${type === 'checkbox' ? 'rounded' : ''}`,
        }),
        el('span', { className: 'min-w-0 truncate', text: label }),
    );
}

function renderFilterOptions() {
    dom.platforms.replaceChildren(
        ...state.meta.platforms.map((p) => filterOption('checkbox', 'platform_ids', p.id, p.name)),
    );
    dom.technologies.replaceChildren(
        ...state.meta.technologies.map((t) => filterOption('checkbox', 'tech_ids', t.id, t.name)),
    );
    dom.levels.replaceChildren(
        ...state.meta.levels.map((level) => filterOption('checkbox', 'levels', level, LEVEL_LABELS[level] ?? level)),
    );
}

function checkedValues(name) {
    return [...dom.filtersForm.querySelectorAll(`input[name="${name}"]:checked`)].map((input) => input.value);
}

/** Current manual filter selection from the sidebar + sort dropdown. */
function readFilters() {
    return {
        platform_ids: checkedValues('platform_ids'),
        tech_ids: checkedValues('tech_ids'),
        levels: checkedValues('levels'),
        price_type: dom.filtersForm.querySelector('input[name="price_type"]:checked')?.value ?? '',
        sort: dom.sort.value || DEFAULT_SORT,
    };
}

// ---------------------------------------------------------------- data loading

async function loadMeta() {
    const response = await fetch(`${API.search}?meta=1`, { headers: { Accept: 'application/json' } });
    const data = await response.json();
    if (!response.ok || !data.success) {
        throw new Error(data.error || `HTTP ${response.status}`);
    }
    state.meta = {
        platforms: data.platforms,
        technologies: data.technologies,
        levels: data.levels,
    };
    renderFilterOptions();
}

/**
 * Loads courses for the current filters.
 * @param {{useAi?: boolean, query?: string}} options
 *   useAi: send `query` with ai=1 so the backend runs AiSearchService.
 */
async function fetchCourses({ useAi = false, query = '' } = {}) {
    state.controller?.abort();
    const controller = new AbortController();
    state.controller = controller;

    const filters = readFilters();
    const params = new URLSearchParams();
    const q = useAi ? query : state.activeKeyword;
    if (q) params.set('q', q);
    if (useAi && q) params.set('ai', '1');
    filters.platform_ids.forEach((id) => params.append('platform_ids[]', id));
    filters.tech_ids.forEach((id) => params.append('tech_ids[]', id));
    filters.levels.forEach((level) => params.append('levels[]', level));
    if (filters.price_type) params.set('price_type', filters.price_type);
    params.set('sort', filters.sort);

    setLoading(true, useAi);
    hideStatus();

    try {
        const response = await fetch(`${API.search}?${params}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.error || `HTTP ${response.status}`);
        }

        if (useAi) {
            // When the AI recognised criteria, the raw text is no longer a keyword.
            state.activeKeyword = data.ai_used ? '' : q;
            syncAiFilters(data.ai_filters, data.filters, data.ai_status, q, data.relaxed ?? []);
        }

        state.courses = data.courses;
        renderCourses(data.courses);
    } catch (error) {
        if (error.name === 'AbortError') return;
        console.error('[EduStack] search failed', error);
        showStatus('Nie udało się pobrać kursów. Spróbuj ponownie. / Could not load courses. Please try again.', 'error');
        renderCourses([]);
    } finally {
        if (state.controller === controller) {
            setLoading(false);
            state.controller = null;
        }
    }
}

// ---------------------------------------------------------------- AI sync

/**
 * Reflects the AI-detected criteria in the sidebar:
 *  - checks matching technology/level checkboxes and the price radio
 *    (based on the effective filters returned by the API),
 *  - visually highlights AI-matched options with an "AI" badge,
 *  - shows the interpretation bar with a Reset action, or a notice when
 *    the AI was unavailable / recognised nothing (keyword fallback).
 *
 * @param {{ai_tech_ids:number[], ai_levels:string[], ai_price_type:('free'|'paid'|null)}} aiFilters
 * @param {object} effective  filters actually applied by the backend
 * @param {'ok'|'disabled'|'skipped'|'error'} aiStatus
 * @param {string} query      the user's natural-language query
 * @param {string[]} relaxed  criteria dropped to find close matches
 */
function syncAiFilters(aiFilters, effective, aiStatus, query, relaxed) {
    clearAiSelections();

    const techIds = new Set((aiFilters?.ai_tech_ids ?? []).map(String));
    const levels = new Set(aiFilters?.ai_levels ?? []);
    const priceType = aiFilters?.ai_price_type ?? null;
    const hasAi = techIds.size > 0 || levels.size > 0 || priceType !== null;

    if (hasAi) {
        markAiOptions('tech_ids', techIds);
        if (!relaxed.includes('levels')) markAiOptions('levels', levels);
        if (priceType && (effective?.price_type ?? null) === priceType) {
            markAiOptions('price_type', new Set([priceType]));
        }
    }

    renderAiBar({ hasAi, aiStatus, query, techIds, levels, priceType, relaxed });
}

/** Checks + highlights the options of one filter group that the AI matched. */
function markAiOptions(name, values) {
    for (const input of dom.filtersForm.querySelectorAll(`input[name="${name}"]`)) {
        if (!values.has(input.value)) continue;
        const label = input.closest('label');
        if (!input.checked) {
            input.checked = true;
            label.dataset.aiOwned = 'true'; // selected by AI, not by the user
        }
        label.dataset.aiMatch = 'true';
        label.classList.add(...AI_HIGHLIGHT);
        label.append(el('span', {
            className: 'ai-badge ml-auto rounded bg-indigo-600 px-1.5 py-px text-[10px] font-bold uppercase tracking-wide text-white',
            text: 'AI',
            title: 'Dopasowane przez AI / Matched by AI',
        }));
    }
}

/** Removes AI highlights and un-selects options that the AI (not the user) selected. */
function clearAiSelections() {
    for (const label of dom.filtersForm.querySelectorAll('label[data-ai-match]')) {
        const input = label.querySelector('input');
        if (label.dataset.aiOwned === 'true' && input.checked) {
            if (input.type === 'radio') {
                dom.filtersForm.querySelector('input[name="price_type"][value=""]').checked = true;
            } else {
                input.checked = false;
            }
        }
        delete label.dataset.aiMatch;
        delete label.dataset.aiOwned;
        label.classList.remove(...AI_HIGHLIGHT);
        label.querySelector('.ai-badge')?.remove();
    }
    dom.aiBar.classList.add('hidden');
    dom.aiBar.replaceChildren();
}

function renderAiBar({ hasAi, aiStatus, query, techIds, levels, priceType, relaxed }) {
    if (!query) return;

    if (hasAi) {
        const chip = (text, dropped = false) => el('span', {
            className: `rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-200 ${dropped ? 'line-through opacity-60' : ''}`,
            title: dropped ? 'Pominięte / Not applied' : undefined,
            text,
        });
        const chips = [
            ...[...techIds].map((id) => chip(techNameById(Number(id)))),
            ...[...levels].map((level) => chip(LEVEL_LABELS[level] ?? level, relaxed.includes('levels'))),
            ...(priceType ? [chip(PRICE_LABELS[priceType], relaxed.includes('price_type'))] : []),
        ];

        dom.aiBar.className = 'mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900';
        dom.aiBar.replaceChildren(
            svgIcon(ICONS.sparkles, 'h-5 w-5 shrink-0 text-indigo-600'),
            el('span', { className: 'font-medium', text: `AI: „${query}” →` }),
            ...chips,
            el('button', {
                type: 'button',
                className: 'ml-auto rounded-lg px-2 py-1 text-xs font-semibold text-indigo-700 underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                dataset: { action: 'reset' },
                text: 'Reset',
            }),
            ...(relaxed.length > 0 ? [closeMatchNotice(relaxed, priceType)] : []),
        );
        return;
    }

    const notices = {
        disabled: 'AI jest wyłączone (brak klucza API) — użyto wyszukiwania słów kluczowych. / AI is disabled (no API key) — keyword search used.',
        error: 'AI chwilowo niedostępne — użyto wyszukiwania słów kluczowych. / AI temporarily unavailable — keyword search used.',
        ok: 'AI nie rozpoznało kryteriów — użyto wyszukiwania słów kluczowych. / AI found no matching criteria — keyword search used.',
    };
    dom.aiBar.className = 'mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900';
    dom.aiBar.replaceChildren(
        svgIcon(ICONS.sparkles, 'h-5 w-5 shrink-0 text-amber-600'),
        el('span', { text: notices[aiStatus] ?? notices.ok }),
    );
}

/** Warns that the listed courses are close matches and says which criteria they ignore. */
function closeMatchNotice(relaxed, priceType) {
    const pl = [];
    const en = [];
    if (relaxed.includes('price_type')) {
        const free = priceType === 'free';
        pl.push(free ? 'nie są to tylko darmowe kursy' : 'nie są to tylko płatne kursy');
        en.push(free ? 'they are NOT free' : 'they are NOT paid');
    }
    if (relaxed.includes('levels')) {
        pl.push('poziom może być inny');
        en.push('the level may differ');
    }
    return el('p', {
        className: 'close-match-notice w-full rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 font-medium text-amber-900',
        text: `Brak dokładnych wyników. Pokazujemy zbliżone kursy: ${pl.join(', ')}. / No exact matches. Showing close matches: ${en.join(', ')}.`,
    });
}

// ---------------------------------------------------------------- reset

/** Restores the initial catalog state (no query, no filters, default sort). */
function resetAll() {
    clearAiSelections();
    dom.searchInput.value = '';
    state.activeKeyword = '';
    dom.filtersForm.querySelectorAll('input[type="checkbox"]').forEach((input) => { input.checked = false; });
    dom.filtersForm.querySelector('input[name="price_type"][value=""]').checked = true;
    dom.sort.value = DEFAULT_SORT;
    hideStatus();
    fetchCourses();
}

// ---------------------------------------------------------------- rendering

function setLoading(isLoading, isAi = false) {
    dom.grid.setAttribute('aria-busy', String(isLoading));
    dom.searchSubmit.disabled = isLoading && isAi;
    if (isLoading && state.courses.length === 0) {
        dom.empty.classList.add('hidden');
        dom.grid.replaceChildren(...Array.from({ length: 6 }, () => el('div', {
            className: 'h-64 animate-pulse rounded-2xl border border-slate-200 bg-white',
        })));
    } else {
        dom.grid.classList.toggle('opacity-60', isLoading);
    }
    if (isLoading && isAi) {
        dom.count.textContent = 'AI analizuje zapytanie… / AI is analysing your query…';
    }
}

function renderCourses(courses) {
    dom.grid.classList.remove('opacity-60');
    dom.grid.replaceChildren(...courses.map(renderCourseCard));
    dom.empty.classList.toggle('hidden', courses.length > 0);
    const n = courses.length;
    dom.count.textContent = `Znaleziono ${n} ${pluralKurs(n)} / ${n} ${n === 1 ? 'course' : 'courses'} found`;
}

function renderCourseCard(course) {
    const previewButton = el('button', {
        type: 'button',
        className: 'inline-flex items-center gap-1.5 rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
        'aria-label': `Podgląd kursu / Preview course: ${course.title}`,
        onclick: (event) => {
            event.stopPropagation();
            openCoursePreview(course, event.currentTarget);
        },
    }, svgIcon(ICONS.eye, 'h-3.5 w-3.5'), 'Podgląd / Preview');

    const card = el('article', {
        className: 'group flex cursor-pointer flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md',
        dataset: { courseId: String(course.id) },
        onclick: () => openCoursePreview(course, previewButton),
    },
        el('div', { className: 'mb-3 flex flex-wrap items-center gap-1.5' },
            badge(course.platform_name, PLATFORM_STYLES[course.platform_name] ?? 'bg-slate-50 text-slate-700 ring-slate-600/20'),
            badge(LEVEL_LABELS[course.level] ?? course.level, LEVEL_STYLES[course.level] ?? ''),
            state.auth ? el('button', {
                type: 'button',
                className: 'ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500',
                'aria-label': `Usuń kurs / Delete course: ${course.title}`,
                title: 'Usuń / Delete',
                onclick: (event) => {
                    event.stopPropagation();
                    deleteCourse(course);
                },
            }, svgIcon(ICONS.trash, 'h-3.5 w-3.5'), 'Usuń / Delete') : null,
        ),
        el('h3', {
            className: 'text-base font-semibold leading-snug text-slate-900 group-hover:text-indigo-700',
            text: course.title,
        }),
        el('p', {
            className: 'mt-2 line-clamp-3 text-sm text-slate-600',
            text: course.description,
        }),
        el('ul', { className: 'mb-4 mt-3 flex flex-wrap gap-1', 'aria-label': 'Technologie / Technologies' },
            ...course.technologies.map((tech) => el('li', {
                className: 'rounded-md bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600',
                text: tech.name,
            })),
        ),
        el('div', { className: 'mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-4' },
            el('div', { className: 'flex flex-col gap-0.5 text-xs text-slate-500' },
                el('span', { className: 'font-medium text-amber-600', text: formatRating(course.rating) }),
                el('span', { className: 'inline-flex items-center gap-1' }, svgIcon(ICONS.clock, 'h-3.5 w-3.5'), course.duration),
            ),
            el('div', { className: 'flex flex-col items-end gap-1.5' },
                el('span', {
                    className: `text-sm font-bold ${Number(course.price) === 0 ? 'text-emerald-600' : 'text-slate-900'}`,
                    text: formatPrice(course.price),
                }),
                previewButton,
            ),
        ),
    );

    return card;
}

function showStatus(message, kind = 'info') {
    const styles = {
        error: 'border border-red-200 bg-red-50 text-red-800',
        info: 'border border-slate-200 bg-white text-slate-700',
    };
    dom.status.className = `mb-4 rounded-xl px-4 py-3 text-sm ${styles[kind] ?? styles.info}`;
    dom.status.textContent = message;
}

function hideStatus() {
    dom.status.className = 'mb-4 hidden rounded-xl px-4 py-3 text-sm';
    dom.status.textContent = '';
}

// ---------------------------------------------------------------- toasts

/**
 * Shows a transient notification in the aria-live toast region.
 * @param {string} message
 * @param {'success'|'error'|'info'} kind
 */
function showToast(message, kind = 'success') {
    const styles = {
        success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
        error: 'border-red-200 bg-red-50 text-red-900',
        info: 'border-slate-200 bg-white text-slate-800',
    };
    const toast = el('div', {
        className: `pointer-events-auto flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-lg transition-opacity duration-300 ${styles[kind] ?? styles.info}`,
        role: kind === 'error' ? 'alert' : 'status',
    },
        el('span', { className: 'flex-1', text: message }),
        el('button', {
            type: 'button',
            className: 'rounded px-1 text-base leading-none opacity-60 hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
            'aria-label': 'Zamknij powiadomienie / Dismiss',
            text: '×',
            onclick: () => toast.remove(),
        }),
    );
    dom.toasts.append(toast);
    setTimeout(() => {
        toast.classList.add('opacity-0');
        setTimeout(() => toast.remove(), 300);
    }, kind === 'error' ? 6000 : 4000);
}

// ---------------------------------------------------------------- modal dialogs

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

/** Visible, focusable descendants of a container (in DOM order). */
function focusableIn(container) {
    return [...container.querySelectorAll(FOCUSABLE)]
        .filter((node) => node.getClientRects().length > 0 && node.getAttribute('aria-disabled') !== 'true');
}

/** Makes everything except the open dialog (and toasts) inert for mouse, keyboard and AT. */
function setBackgroundInert(isInert, dialogRoot) {
    for (const child of document.body.children) {
        if (child === dialogRoot || child === dom.toasts || child.tagName === 'SCRIPT') continue;
        child.inert = isInert;
    }
    document.body.classList.toggle('overflow-hidden', isInert);
}

/**
 * Opens a modal dialog (preview modal or admin drawer).
 * @param {HTMLElement} root       wrapper with backdrop (toggled via .hidden)
 * @param {{trigger?: HTMLElement|null, initialFocus?: HTMLElement|null}} options
 */
function openDialog(root, { trigger = null, initialFocus = null } = {}) {
    if (state.dialog && state.dialog.root !== root) closeDialog({ restoreFocus: false });
    const panel = root.querySelector('[role="dialog"]');
    const returnTo = state.dialog?.trigger ?? trigger ?? document.activeElement;
    root.classList.remove('hidden');
    setBackgroundInert(true, root);
    state.dialog = { root, panel, trigger: returnTo };
    (initialFocus ?? focusableIn(panel)[0] ?? panel).focus();
}

/** Closes the open dialog and returns focus to the element that opened it. */
function closeDialog({ restoreFocus = true } = {}) {
    const dialog = state.dialog;
    if (!dialog) return;
    state.dialog = null;
    dialog.root.classList.add('hidden');
    setBackgroundInert(false, dialog.root);
    if (!restoreFocus) return;
    // The trigger may have been re-rendered (e.g. the course list refreshed).
    const target = dialog.trigger?.isConnected ? dialog.trigger : dom.searchInput;
    target.focus();
}

/** Keyboard handling for the open dialog: Escape closes, Tab is trapped inside. */
function handleDialogKeydown(event) {
    if (!state.dialog) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        closeDialog();
        return;
    }
    if (event.key !== 'Tab') return;
    const nodes = focusableIn(state.dialog.panel);
    if (nodes.length === 0) {
        event.preventDefault();
        state.dialog.panel.focus();
        return;
    }
    const first = nodes[0];
    const last = nodes[nodes.length - 1];
    const active = document.activeElement;
    if (event.shiftKey && (active === first || !state.dialog.panel.contains(active))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (active === last || !state.dialog.panel.contains(active))) {
        event.preventDefault();
        first.focus();
    }
}

// ---------------------------------------------------------------- course preview

/**
 * Accepts only absolute http(s) URLs (blocks javascript:, data:, relative paths…).
 * @param {string} raw
 * @returns {URL|null}
 */
function safeExternalUrl(raw) {
    try {
        const url = new URL(String(raw));
        return url.protocol === 'http:' || url.protocol === 'https:' ? url : null;
    } catch {
        return null;
    }
}

/**
 * Opens the Course Preview Modal before navigating to the external platform:
 * full title, platform badge, description, level/price/rating/duration badges,
 * all technology tags, a safe preview of the destination URL and the
 * "Przejdź do kursu / Go to Course" CTA (target="_blank" rel="noopener noreferrer").
 * Closes on "Zamknij / Close", Escape or a backdrop click; focus is trapped
 * inside and restored to the trigger afterwards.
 *
 * @param {object} course   course object from api/search.php
 * @param {HTMLElement} [trigger] element to return focus to on close
 */
function openCoursePreview(course, trigger = null) {
    const m = dom.modal;

    m.platform.replaceChildren(
        badge(course.platform_name, PLATFORM_STYLES[course.platform_name] ?? 'bg-slate-50 text-slate-700 ring-slate-600/20'),
    );
    m.title.textContent = course.title;
    m.description.textContent = course.description;

    const isFree = Number(course.price) === 0;
    m.badges.replaceChildren(
        ...[
            badge(LEVEL_LABELS[course.level] ?? course.level, LEVEL_STYLES[course.level] ?? ''),
            badge(formatPrice(course.price), isFree ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-slate-50 text-slate-800 ring-slate-600/20'),
            badge(formatRating(course.rating), 'bg-amber-50 text-amber-700 ring-amber-600/20'),
            el('span', {
                className: 'inline-flex items-center gap-1 rounded-full bg-slate-50 px-2 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-600/20',
            }, svgIcon(ICONS.clock, 'h-3.5 w-3.5'), course.duration),
        ].map((node) => el('li', {}, node)),
    );

    m.techs.replaceChildren(
        ...(course.technologies.length > 0
            ? course.technologies.map((tech) => el('li', {
                className: 'rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700',
                text: tech.name,
            }))
            : [el('li', { className: 'text-sm text-slate-400', text: '—' })]),
    );

    const url = safeExternalUrl(course.url);
    m.urlWarning.classList.toggle('hidden', url !== null);
    if (url) {
        m.domain.textContent = url.hostname;
        m.url.textContent = url.href;
        m.cta.href = url.href;
        m.cta.removeAttribute('aria-disabled');
        m.cta.removeAttribute('tabindex');
    } else {
        m.domain.textContent = '—';
        m.url.textContent = String(course.url ?? '');
        m.cta.removeAttribute('href');
        m.cta.setAttribute('aria-disabled', 'true');
        m.cta.setAttribute('tabindex', '-1');
    }

    openDialog(m.root, { trigger, initialFocus: url ? m.cta : null });
}

// ---------------------------------------------------------------- admin

/**
 * JSON request helper for the admin/auth endpoints.
 * @returns {Promise<{ok: boolean, status: number, data: object|null}>}
 */
async function apiRequest(url, { method = 'GET', body } = {}) {
    const init = { method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
        init.headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(body);
    }
    const response = await fetch(url, init);
    let data = null;
    try {
        data = await response.json();
    } catch {
        data = null;
    }
    return { ok: response.ok && data?.success === true, status: response.status, data };
}

/** Updates the header button, drawer view and card delete buttons for the auth state. */
function setAuth(auth) {
    const changed = (state.auth?.username ?? null) !== (auth?.username ?? null);
    state.auth = auth;
    const a = dom.admin;
    a.toggleLabel.textContent = auth ? `Admin: ${auth.username}` : 'Admin';
    a.indicator.classList.toggle('hidden', !auth);
    a.loginForm.classList.toggle('hidden', Boolean(auth));
    a.panel.classList.toggle('hidden', !auth);
    a.usernameDisplay.textContent = auth?.username ?? '';
    if (changed) {
        // Show/hide Delete buttons on cards (a pending fetch will render them itself).
        if (!state.controller) renderCourses(state.courses);
        if (auth) loadAdminCourses();
        else a.list.replaceChildren();
    }
}

async function checkAuth() {
    try {
        const { ok, data } = await apiRequest(API.auth);
        setAuth(ok && data.authenticated ? { username: data.username } : null);
    } catch (error) {
        console.error('[EduStack] auth status failed', error);
    }
}

/** Session expired or missing: drop back to the login form. */
function handleUnauthorized() {
    setAuth(null);
    showToast('Sesja wygasła — zaloguj się ponownie. / Session expired — please log in again.', 'error');
    if (state.dialog?.root === dom.admin.root) {
        dom.admin.loginForm.querySelector('input')?.focus();
    }
}

function openAdminDrawer() {
    const a = dom.admin;
    a.loginError.classList.add('hidden');
    const initialFocus = state.auth ? a.courseForm.querySelector('input') : a.loginForm.querySelector('input');
    openDialog(a.root, { trigger: a.toggle, initialFocus });
}

function setFormError(node, message) {
    node.textContent = message ?? '';
    node.classList.toggle('hidden', !message);
}

async function login(event) {
    event.preventDefault();
    const a = dom.admin;
    const form = a.loginForm;
    const username = form.elements.username.value.trim();
    const password = form.elements.password.value;
    if (username === '' || password === '') {
        setFormError(a.loginError, 'Podaj login i hasło. / Enter username and password.');
        return;
    }
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    setFormError(a.loginError, null);
    try {
        const { ok, status, data } = await apiRequest(API.auth, {
            method: 'POST',
            body: { action: 'login', username, password },
        });
        if (!ok) {
            setFormError(a.loginError, status === 401
                ? 'Nieprawidłowy login lub hasło. / Invalid username or password.'
                : (data?.error ?? `HTTP ${status}`));
            form.elements.password.value = '';
            form.elements.password.focus();
            return;
        }
        form.reset();
        setAuth({ username: data.username });
        showToast(`Zalogowano jako ${data.username}. / Signed in as ${data.username}.`);
        a.courseForm.querySelector('input')?.focus();
    } catch (error) {
        console.error('[EduStack] login failed', error);
        setFormError(a.loginError, 'Błąd połączenia. / Network error.');
    } finally {
        submit.disabled = false;
    }
}

async function logout() {
    try {
        await apiRequest(API.auth, { method: 'POST', body: { action: 'logout' } });
    } catch (error) {
        console.error('[EduStack] logout failed', error);
    }
    setAuth(null);
    showToast('Wylogowano. / Signed out.', 'info');
    dom.admin.loginForm.querySelector('input')?.focus();
}

/** Fills the admin form's platform/level selects and technology checkboxes from metadata. */
function renderAdminFormOptions() {
    const a = dom.admin;
    a.platform.replaceChildren(
        el('option', { value: '', text: '— wybierz / select —' }),
        ...state.meta.platforms.map((p) => el('option', { value: String(p.id), text: p.name })),
    );
    a.level.replaceChildren(
        ...state.meta.levels.map((level) => el('option', { value: level, text: LEVEL_LABELS[level] ?? level })),
    );
    a.techs.replaceChildren(
        ...state.meta.technologies.map((t) => el('label', { className: 'flex cursor-pointer items-center gap-2 rounded-lg px-1.5 py-1 text-sm hover:bg-slate-50' },
            el('input', {
                type: 'checkbox',
                name: 'tech_ids',
                value: String(t.id),
                className: 'h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500',
            }),
            el('span', { className: 'truncate', text: t.name }),
        )),
    );
}

async function createCourse(event) {
    event.preventDefault();
    const a = dom.admin;
    const form = a.courseForm;
    setFormError(a.formError, null);

    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }
    const f = form.elements;
    if (!safeExternalUrl(f.url.value.trim())) {
        setFormError(a.formError, 'URL musi zaczynać się od http:// lub https://. / URL must start with http:// or https://.');
        f.url.focus();
        return;
    }

    const payload = {
        title: f.title.value.trim(),
        platform_id: Number(f.platform_id.value),
        url: f.url.value.trim(),
        price: Number(f.price.value),
        rating: Number(f.rating.value),
        duration: f.duration.value.trim(),
        level: f.level.value,
        description: f.description.value.trim(),
        tech_ids: [...form.querySelectorAll('input[name="tech_ids"]:checked')].map((input) => Number(input.value)),
    };

    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
        const { ok, status, data } = await apiRequest(API.adminCourses, { method: 'POST', body: payload });
        if (status === 401) {
            handleUnauthorized();
            return;
        }
        if (!ok) {
            setFormError(a.formError, data?.error ?? `HTTP ${status}`);
            showToast('Nie udało się dodać kursu. / Could not add the course.', 'error');
            return;
        }
        form.reset();
        showToast(`Dodano kurs „${payload.title}” (ID ${data.id}). / Course added.`);
        await Promise.all([loadAdminCourses(), fetchCourses()]);
    } catch (error) {
        console.error('[EduStack] create course failed', error);
        setFormError(a.formError, 'Błąd połączenia. / Network error.');
    } finally {
        submit.disabled = false;
    }
}

/**
 * Deletes a course after confirm(); used by card buttons and the drawer list.
 * @param {{id:number, title:string}} course
 */
async function deleteCourse(course) {
    if (!state.auth) return;
    if (!window.confirm(`Usunąć kurs „${course.title}”?\nDelete course "${course.title}"?`)) return;
    try {
        const { ok, status, data } = await apiRequest(`${API.adminCourses}?id=${encodeURIComponent(course.id)}`, { method: 'DELETE' });
        if (status === 401) {
            handleUnauthorized();
            return;
        }
        if (!ok) {
            showToast(`Nie udało się usunąć kursu. / Could not delete the course. (${data?.error ?? `HTTP ${status}`})`, 'error');
            if (status === 404) await Promise.all([loadAdminCourses(), fetchCourses()]);
            return;
        }
        showToast(`Usunięto kurs „${course.title}”. / Course deleted.`);
        await Promise.all([loadAdminCourses(), fetchCourses()]);
    } catch (error) {
        console.error('[EduStack] delete course failed', error);
        showToast('Błąd połączenia. / Network error.', 'error');
    }
}

/** Loads the full catalog (newest first) into the drawer's course list. */
async function loadAdminCourses() {
    const a = dom.admin;
    try {
        const response = await fetch(`${API.search}?sort=newest`, { headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.error || `HTTP ${response.status}`);
        a.listCount.textContent = `(${data.count})`;
        a.list.replaceChildren(...data.courses.map((course) => el('li', { className: 'flex items-center gap-3 px-3 py-2' },
            el('div', { className: 'min-w-0 flex-1' },
                el('p', { className: 'truncate text-sm font-medium text-slate-800', text: course.title, title: course.title }),
                el('p', { className: 'text-xs text-slate-500', text: `#${course.id} · ${course.platform_name} · ${formatPrice(course.price)}` }),
            ),
            el('button', {
                type: 'button',
                className: 'inline-flex shrink-0 items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500',
                'aria-label': `Usuń kurs / Delete course: ${course.title}`,
                onclick: () => deleteCourse(course),
            }, svgIcon(ICONS.trash, 'h-3.5 w-3.5'), 'Usuń / Delete'),
        )));
    } catch (error) {
        console.error('[EduStack] admin course list failed', error);
        a.listCount.textContent = '';
        a.list.replaceChildren(el('li', { className: 'px-3 py-2 text-sm text-red-700', text: 'Nie udało się pobrać listy. / Could not load the list.' }));
    }
}

// ---------------------------------------------------------------- events

function bindEvents() {
    dom.searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const query = dom.searchInput.value.trim();
        if (query === '') {
            clearAiSelections();
            state.activeKeyword = '';
            fetchCourses();
            return;
        }
        // A new AI query replaces the previous AI interpretation.
        clearAiSelections();
        fetchCourses({ useAi: true, query });
    });

    dom.filtersForm.addEventListener('change', (event) => {
        // Results now follow the user's own filters, so the close-match notice is stale.
        dom.aiBar.querySelector('.close-match-notice')?.remove();
        // A manual change makes an AI-selected option the user's own choice.
        // For radios every option of the group changes, so clear the whole group.
        const target = event.target;
        if (target.type === 'radio') {
            dom.filtersForm.querySelectorAll(`input[name="${target.name}"]`)
                .forEach((input) => { delete input.closest('label').dataset.aiOwned; });
        } else {
            const label = target.closest('label');
            if (label) delete label.dataset.aiOwned;
        }
        fetchCourses();
    });

    dom.sort.addEventListener('change', () => fetchCourses());

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-action="reset"]')) {
            event.preventDefault();
            resetAll();
        }
    });

    dom.filtersToggle.addEventListener('click', () => {
        const open = dom.filtersPanel.classList.toggle('hidden') === false;
        dom.filtersToggle.setAttribute('aria-expanded', String(open));
    });

    // Modal dialogs: Close buttons and backdrops carry [data-dialog-close].
    for (const root of [dom.modal.root, dom.admin.root]) {
        root.addEventListener('click', (event) => {
            if (event.target.closest('[data-dialog-close]')) closeDialog();
        });
    }
    document.addEventListener('keydown', handleDialogKeydown);

    // Admin drawer
    dom.admin.toggle.addEventListener('click', openAdminDrawer);
    dom.admin.loginForm.addEventListener('submit', login);
    dom.admin.logout.addEventListener('click', logout);
    dom.admin.courseForm.addEventListener('submit', createCourse);
}

// ---------------------------------------------------------------- init

async function init() {
    bindEvents();
    try {
        await loadMeta();
        renderAdminFormOptions();
    } catch (error) {
        console.error('[EduStack] metadata failed', error);
        showStatus('Nie udało się załadować filtrów. / Could not load filters.', 'error');
    }
    await Promise.all([fetchCourses(), checkAuth()]);
}

init();
