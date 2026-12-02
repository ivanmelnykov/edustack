/**
 * EduStack — SPA client controller (Vanilla ES6+, Fetch API, no build step).
 *
 * Responsibilities:
 *  - load filter metadata and the course catalog from public/api/search.php
 *  - natural-language AI search, manual sidebar filters and sorting (no reloads)
 *  - syncAiFilters(): reflect Gemini-detected criteria in the sidebar
 *  - Reset: restore the initial catalog state
 *
 * Security: all server data is rendered with textContent / DOM APIs only
 * (never innerHTML), so course titles or descriptions cannot inject markup.
 */

'use strict';

// ---------------------------------------------------------------- constants

const API = {
    search: 'api/search.php',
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

const priceFormatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

// ---------------------------------------------------------------- state

const state = {
    meta: { platforms: [], technologies: [], levels: [] },
    /** Free-text keyword applied to non-AI requests (empty when the AI consumed the query). */
    activeKeyword: '',
    /** In-flight request, aborted when a newer one starts. */
    controller: null,
    courses: [],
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
            syncAiFilters(data.ai_filters, data.filters, data.ai_status, q);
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
 */
function syncAiFilters(aiFilters, effective, aiStatus, query) {
    clearAiSelections();

    const techIds = new Set((aiFilters?.ai_tech_ids ?? []).map(String));
    const levels = new Set(aiFilters?.ai_levels ?? []);
    const priceType = aiFilters?.ai_price_type ?? null;
    const hasAi = techIds.size > 0 || levels.size > 0 || priceType !== null;

    if (hasAi) {
        markAiOptions('tech_ids', techIds);
        markAiOptions('levels', levels);
        if (priceType && (effective?.price_type ?? null) === priceType) {
            markAiOptions('price_type', new Set([priceType]));
        }
    }

    renderAiBar({ hasAi, aiStatus, query, techIds, levels, priceType });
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

function renderAiBar({ hasAi, aiStatus, query, techIds, levels, priceType }) {
    if (!query) return;

    if (hasAi) {
        const chips = [
            ...[...techIds].map((id) => techNameById(Number(id))),
            ...[...levels].map((level) => LEVEL_LABELS[level] ?? level),
            ...(priceType ? [PRICE_LABELS[priceType]] : []),
        ].map((text) => el('span', {
            className: 'rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-200',
            text,
        }));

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

// ---------------------------------------------------------------- course preview

/**
 * Opens the Course Preview Modal before navigating to the external platform.
 * Implemented in milestone M6.
 * @param {object} course
 * @param {HTMLElement} [trigger] element to return focus to on close
 */
function openCoursePreview(course, trigger) {
    console.info('[EduStack] Course preview (M6):', course.id, course.title, trigger);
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
}

// ---------------------------------------------------------------- init

async function init() {
    bindEvents();
    try {
        await loadMeta();
    } catch (error) {
        console.error('[EduStack] metadata failed', error);
        showStatus('Nie udało się załadować filtrów. / Could not load filters.', 'error');
    }
    await fetchCourses();
}

init();
