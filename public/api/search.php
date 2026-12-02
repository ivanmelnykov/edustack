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
 *   ai              1 = analyse q with Gemini (wired in milestone M3)
 *   meta            1 = return {platforms, technologies} for the sidebar instead
 *
 * Response:
 *   { success, count, courses: [...], ai_used: bool,
 *     ai_filters: { ai_tech_ids: int[], ai_levels: string[], ai_price_type: "free"|"paid"|null } }
 */

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use EduStack\Models\CourseModel;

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

    // AI analysis (Gemini) is merged here in milestone M3.
    $aiFilters = ['ai_tech_ids' => [], 'ai_levels' => [], 'ai_price_type' => null];
    $aiUsed = false;

    $courses = $model->findCourses($filters);

    edustack_json([
        'success'    => true,
        'count'      => count($courses),
        'courses'    => $courses,
        'ai_used'    => $aiUsed,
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
