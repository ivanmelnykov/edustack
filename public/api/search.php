<?php
/**
 * EduStack — GET /api/search.php
 *
 * Catalog search with multi-criteria filtering and whitelisted sorting.
 *
 * Query parameters (all optional):
 *   q               free-text query (max 200 chars)
 *   platform_ids[]  platforms.id values      (also accepts "1,2")
 *   tech_ids[]      technologies.id values   (also accepts "3,6")
 *   levels[]        Beginner|Intermediate|Advanced
 *   price_type      free|paid   (anything else = all)
 *   sort            rating_desc|price_asc|price_desc|newest (default rating_desc)
 *   ai              1 = analyse q with Gemini (AiSearchService) and merge the result
 *   meta            1 = return {platforms, technologies} for the sidebar instead
 *
 * When an AI search has no exact match, the price type and/or levels chosen by the
 * AI (never manual ones) are dropped and `relaxed` names them; `filters` always
 * echoes what was actually applied.
 *
 * Response:
 *   { success, count, courses: [...], relaxed: ("price_type"|"levels")[],
 *     ai_used: bool, ai_status: ok|disabled|skipped|error,
 *     ai_filters: { ai_tech_ids: int[], ai_levels: string[], ai_price_type: "free"|"paid"|null } }
 */

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use EduStack\Models\CourseModel;
use EduStack\Services\AiSearchService;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    edustack_json_error('Method Not Allowed', 405, ['Allow' => 'GET']);
}

/**
 * Reads a list parameter given as `name[]=1&name[]=2` or `name=1,2`.
 *
 * @return list<string>
 */
function search_list_param(string $name): array
{
    $raw = $_GET[$name] ?? [];
    if (is_string($raw)) {
        $raw = $raw === '' ? [] : explode(',', $raw);
    }
    if (!is_array($raw)) {
        return [];
    }
    $values = [];
    foreach ($raw as $value) {
        if (is_string($value) && trim($value) !== '') {
            $values[] = trim($value);
        }
    }
    return $values;
}

try {
    $config = edustack_config();
    $model = new CourseModel($config['pdo']);

    // Sidebar / admin form metadata
    if (($_GET['meta'] ?? '') === '1') {
        edustack_json([
            'success'      => true,
            'platforms'    => $model->getPlatforms(),
            'technologies' => $model->getTechnologies(),
            'levels'       => CourseModel::LEVELS,
            'sort_options' => array_keys(CourseModel::SORT_OPTIONS),
        ]);
    }

    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    if (mb_strlen($q) > 200) {
        edustack_json_error('Query is too long (max 200 characters).', 400);
    }

    $priceType = is_string($_GET['price_type'] ?? null) ? strtolower(trim($_GET['price_type'])) : '';
    $sort = is_string($_GET['sort'] ?? null) ? trim($_GET['sort']) : CourseModel::DEFAULT_SORT;

    $filters = [
        'q'            => $q,
        'platform_ids' => search_list_param('platform_ids'),
        'tech_ids'     => search_list_param('tech_ids'),
        'levels'       => search_list_param('levels'),
        'price_type'   => in_array($priceType, CourseModel::PRICE_TYPES, true) ? $priceType : null,
        'sort'         => array_key_exists($sort, CourseModel::SORT_OPTIONS) ? $sort : CourseModel::DEFAULT_SORT,
    ];

    // ---- AI analysis (Gemini) -------------------------------------------
    // ai=1 + non-empty q: the query is translated into structured filters.
    // AI filters are UNIONed with manual ones (arrays); the AI price type is
    // applied only when no manual price type is set. When the AI produced any
    // filter, the raw text is NOT used as a LIKE condition (the AI
    // interpretation replaces keyword matching — otherwise "darmowy kurs
    // frontend" would match no title). With no AI filters (no key, failure,
    // or nothing recognised) the keyword search continues unchanged.
    $aiFilters = AiSearchService::emptyFilters();
    $aiUsed = false;
    $aiStatus = AiSearchService::STATUS_SKIPPED;
    $relaxable = []; // criteria that came from the AI only

    if (($_GET['ai'] ?? '') === '1' && $q !== '') {
        $ai = new AiSearchService($config['pdo'], $config['gemini_api_key']);
        $aiFilters = $ai->analyzeQuery($q);
        $aiStatus = $ai->getLastStatus();

        if (AiSearchService::hasFilters($aiFilters)) {
            $aiUsed = true;
            if ($filters['price_type'] === null && $aiFilters['ai_price_type'] !== null) {
                $relaxable[] = 'price_type';
            }
            if ($filters['levels'] === [] && $aiFilters['ai_levels'] !== []) {
                $relaxable[] = 'levels';
            }
            $filters['tech_ids'] = array_values(array_unique(array_merge(
                array_map('intval', $filters['tech_ids']),
                $aiFilters['ai_tech_ids']
            )));
            $filters['levels'] = array_values(array_unique(array_merge($filters['levels'], $aiFilters['ai_levels'])));
            if ($filters['price_type'] === null) {
                $filters['price_type'] = $aiFilters['ai_price_type'];
            }
            $filters['q'] = '';
        }
    }

    $result = $model->findCoursesWithFallback($filters, $relaxable);
    $courses = $result['courses'];
    $filters = $result['filters'];

    edustack_json([
        'success'    => true,
        'count'      => count($courses),
        'courses'    => $courses,
        'relaxed'    => $result['relaxed'],
        'ai_used'    => $aiUsed,
        'ai_status'  => $aiStatus,
        'ai_filters' => $aiFilters,
        'filters'    => [
            'q'            => $filters['q'],
            'platform_ids' => array_map('intval', $filters['platform_ids']),
            'tech_ids'     => array_map('intval', $filters['tech_ids']),
            'levels'       => $filters['levels'],
            'price_type'   => $filters['price_type'],
            'sort'         => $filters['sort'],
        ],
    ]);
} catch (Throwable $e) {
    error_log('[EduStack] search.php: ' . $e->getMessage());
    edustack_json_error('Internal Server Error', 500);
}
