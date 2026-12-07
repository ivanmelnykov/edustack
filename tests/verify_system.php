<?php
/**
 * EduStack — system verification suite (CLI only).
 *
 *   php tests/verify_system.php            offline checks (AI parsing, SQL, CRUD)
 *   php tests/verify_system.php --live     + live Gemini smoke test (needs an API key)
 *
 * Environment:
 *   GEMINI_API_KEY      when set, the live Gemini smoke test runs as well
 *   EDUSTACK_BASE_URL   e.g. http://localhost/edustack/public — enables the HTTP checks
 *                       (401 for anonymous admin writes, 405/415 handling, search API).
 *                       Only an Apache URL also enables the two 403 checks (NFR-04).
 *
 * Expects a freshly seeded database (database/schema.sql + database/seed.sql).
 * Prints [PASS] / [FAIL] / [SKIP] per check and exits with code 1 on any failure.
 * Rows created by the suite are titled "[TEST] …" and removed in a finally block.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

use EduStack\Models\CourseModel;
use EduStack\Services\AiSearchService;

// ---------------------------------------------------------------- mini test harness

final class Check
{
    public static int $pass = 0;
    public static int $fail = 0;
    public static int $skip = 0;
    /** @var list<string> */
    public static array $failures = [];
    /** @var list<string> PHP warnings/notices/deprecations raised while the suite ran */
    public static array $phpErrors = [];

    public static function section(string $title): void
    {
        echo PHP_EOL, '== ', $title, ' ', str_repeat('=', max(3, 66 - strlen($title))), PHP_EOL;
    }

    public static function that(string $name, bool $condition, string $detail = ''): void
    {
        if ($condition) {
            self::$pass++;
            echo '[PASS] ', $name, PHP_EOL;
            return;
        }
        self::$fail++;
        self::$failures[] = $name;
        echo '[FAIL] ', $name, $detail !== '' ? '  -> ' . $detail : '', PHP_EOL;
    }

    public static function skip(string $name, string $reason): void
    {
        self::$skip++;
        echo '[SKIP] ', $name, '  (', $reason, ')', PHP_EOL;
    }

    /** Runs $fn and fails the check if it throws. */
    public static function noThrow(string $name, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            self::that($name, false, get_class($e) . ': ' . $e->getMessage());
            return null;
        }
    }

    public static function export(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

// Any warning/notice/deprecation anywhere in the suite counts as a failure.
set_error_handler(static function (int $errno, string $message, string $file, int $line): bool {
    Check::$phpErrors[] = sprintf('%s (%s:%d)', $message, basename($file), $line);
    return true;
});

// AiSearchService logs fallbacks via error_log(); keep them out of the report.
$aiLogFile = tempnam(sys_get_temp_dir(), 'edustack_ai_');
ini_set('error_log', $aiLogFile !== false ? $aiLogFile : (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'));

$runLive = in_array('--live', $argv, true) || (getenv('GEMINI_API_KEY') ?: '') !== '';
$baseUrl = rtrim((string) (getenv('EDUSTACK_BASE_URL') ?: ''), '/');

echo 'EduStack verification suite — PHP ', PHP_VERSION, ' — ', date('Y-m-d H:i:s'), PHP_EOL;

// ---------------------------------------------------------------- bootstrap

try {
    $config = edustack_config();
    $pdo = $config['pdo'];
} catch (Throwable $e) {
    echo '[FAIL] database connection  -> ', $e->getMessage(), PHP_EOL;
    exit(1);
}

$model = new CourseModel($pdo);

/** Counts rows with a prepared statement. */
$count = static function (string $sql, array $params = []) use ($pdo): int {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
};

$ids = static fn(array $courses): array => array_map(static fn(array $c): int => (int) $c['id'], $courses);

// ================================================================ 0. preconditions

Check::section('0. Seed data');
Check::that('22 seeded courses present', $count('SELECT COUNT(*) FROM courses') === 22,
    'found ' . $count('SELECT COUNT(*) FROM courses') . ' — re-import database/schema.sql + seed.sql');
Check::that('3 platforms, 12 technologies', $count('SELECT COUNT(*) FROM platforms') === 3
    && $count('SELECT COUNT(*) FROM technologies') === 12);
Check::that('42 course-technology links', $count('SELECT COUNT(*) FROM course_technologies') === 42);
Check::that('every course URL is http(s) on an allowed platform domain',
    $count("SELECT COUNT(*) FROM courses WHERE url NOT LIKE 'https://www.coursera.org/learn/%'
            AND url NOT LIKE 'https://www.udemy.com/course/%' AND url NOT LIKE 'https://www.pluralsight.com/courses/%'") === 0);

// ================================================================ 1. AI parsing & fallback

Check::section('1. AiSearchService — parsing, validation, graceful fallback');

/**
 * Fake transport returning a Gemini-style envelope; records the last request body.
 * @param array{status:int, body:string|false}|null $raw  full response override
 */
$requests = [];
$fakeGemini = static function (?string $modelText, int $status = 200, string|false|null $rawBody = null) use (&$requests): callable {
    return static function (string $url, string $jsonBody) use ($modelText, $status, $rawBody, &$requests): array {
        $requests[] = ['url' => $url, 'body' => $jsonBody];
        if ($rawBody !== null) {
            return ['status' => $status, 'body' => $rawBody];
        }
        return ['status' => $status, 'body' => json_encode([
            'candidates' => [['content' => ['parts' => [['text' => $modelText]]], 'finishReason' => 'STOP']],
        ])];
    };
};

$svc = static fn(callable $transport, string $key = 'test-key'): AiSearchService
    => new AiSearchService($pdo, $key, $transport);

$empty = AiSearchService::emptyFilters();
$errorsBefore = count(Check::$phpErrors);

// 1.1 valid structured output
$ai = $svc($fakeGemini('{"ai_tech_ids":[6,3,7],"ai_levels":["Beginner"],"ai_price_type":"free"}'));
$r = $ai->analyzeQuery('darmowy kurs frontend dla początkujących');
Check::that('valid JSON -> normalised filters',
    $r === ['ai_tech_ids' => [6, 3, 7], 'ai_levels' => ['Beginner'], 'ai_price_type' => 'free'], Check::export($r));
Check::that('valid JSON -> status "ok" and hasFilters()', $ai->getLastStatus() === 'ok' && AiSearchService::hasFilters($r));

// 1.2 request shape (prompt-injection separation, deterministic config)
$req = json_decode((string) end($requests)['body'], true);
$systemText = (string) ($req['systemInstruction']['parts'][0]['text'] ?? '');
$userText = (string) ($req['contents'][0]['parts'][0]['text'] ?? '');
Check::that('request targets gemini-3.5-flash-lite generateContent', str_contains((string) end($requests)['url'], 'gemini-3.5-flash-lite:generateContent'));
Check::that('user query sent as separate user turn, not inside system prompt',
    str_contains($userText, 'darmowy kurs frontend') && !str_contains($systemText, 'darmowy kurs frontend'));
Check::that('system prompt lists technologies as "id: name"', str_contains($systemText, '1: PHP') && str_contains($systemText, '12: SQL'));
Check::that('JSON responseSchema, no ignored temperature parameter',
    !isset($req['generationConfig']['temperature'])
    && ($req['generationConfig']['responseMimeType'] ?? '') === 'application/json'
    && isset($req['generationConfig']['responseSchema']['properties']['ai_tech_ids']));

// 1.3 parseAiResponse edge cases
$p = $svc($fakeGemini(null));
Check::that('```json fenced output is accepted',
    $p->parseAiResponse("```json\n{\"ai_tech_ids\":[10],\"ai_levels\":[\"Advanced\"],\"ai_price_type\":null}\n```")
        === ['ai_tech_ids' => [10], 'ai_levels' => ['Advanced'], 'ai_price_type' => null]);
$r = $p->parseAiResponse('{"ai_tech_ids":[1,999,"2","x",-5,1],"ai_levels":["beginner","Expert",7],"ai_price_type":"cheap"}');
Check::that('unknown tech IDs dropped, duplicates removed', $r['ai_tech_ids'] === [1, 2], Check::export($r['ai_tech_ids']));
Check::that('levels whitelisted (case-insensitive), invalid dropped', $r['ai_levels'] === ['Beginner'], Check::export($r['ai_levels']));
Check::that('invalid price type -> null', $r['ai_price_type'] === null);
Check::that('"PAID" normalised to "paid"', $p->parseAiResponse('{"ai_price_type":" PAID "}')['ai_price_type'] === 'paid');
Check::that('JSON list instead of object -> emptyFilters()', $p->parseAiResponse('[1,2,3]') === $empty);
Check::that('nested garbage -> emptyFilters() shape kept',
    $p->parseAiResponse('{"ai_tech_ids":{"a":{"b":1}},"ai_levels":"Beginner"}') === ['ai_tech_ids' => [], 'ai_levels' => ['Beginner'], 'ai_price_type' => null]);

// 1.4 fallback paths: every one must return emptyFilters() without warnings
$fallbacks = [
    'malformed JSON'            => [$fakeGemini('{"ai_tech_ids": [1,'), 'error'],
    'empty model text'          => [$fakeGemini(''), 'error'],
    'HTTP 500'                  => [$fakeGemini(null, 500, '{"error":{"code":500}}'), 'error'],
    'HTTP 429 (rate limit)'     => [$fakeGemini(null, 429, '{"error":{"code":429,"status":"RESOURCE_EXHAUSTED"}}'), 'error'],
    'cURL failure (body=false)' => [$fakeGemini(null, 0, false), 'error'],
    'non-JSON API envelope'     => [$fakeGemini(null, 200, '<html>502 Bad Gateway</html>'), 'error'],
    'blocked prompt (no parts)' => [$fakeGemini(null, 200, '{"promptFeedback":{"blockReason":"SAFETY"}}'), 'error'],
    'transport throws'          => [static function (): array { throw new RuntimeException('boom'); }, 'error'],
];
foreach ($fallbacks as $label => [$transport, $expectedStatus]) {
    $ai = $svc($transport);
    $r = $ai->analyzeQuery('advanced docker');
    Check::that("fallback: {$label} -> emptyFilters(), status \"{$expectedStatus}\"",
        $r === $empty && $ai->getLastStatus() === $expectedStatus, Check::export($r) . ' / ' . $ai->getLastStatus());
}

$calls = 0;
$counting = static function () use (&$calls): array { $calls++; return ['status' => 200, 'body' => '{}']; };
$ai = $svc($counting, '');
Check::that('empty API key -> emptyFilters(), status "disabled", no HTTP call',
    $ai->analyzeQuery('python') === $empty && $ai->getLastStatus() === 'disabled' && $calls === 0);
$ai = $svc($counting);
Check::that('empty query -> emptyFilters(), status "skipped", no HTTP call',
    $ai->analyzeQuery('   ') === $empty && $ai->getLastStatus() === 'skipped' && $calls === 0);

$newErrors = array_slice(Check::$phpErrors, $errorsBefore);
Check::that('no PHP warnings/notices in AI parsing & fallback paths', $newErrors === [], implode(' | ', $newErrors));

// 1.5 optional live smoke test
if (!$runLive) {
    Check::skip('live Gemini smoke test', 'run with --live or set GEMINI_API_KEY');
} elseif (trim((string) $config['gemini_api_key']) === '') {
    Check::skip('live Gemini smoke test', 'no API key in config/database.php or GEMINI_API_KEY');
} else {
    $live = new AiSearchService($pdo, (string) $config['gemini_api_key']);
    $t = microtime(true);
    $r = $live->analyzeQuery('darmowy kurs frontend dla początkujących');
    $ms = (int) round((microtime(true) - $t) * 1000);
    Check::that("live: \"darmowy kurs frontend dla początkujących\" ({$ms} ms)",
        $live->getLastStatus() === 'ok' && $r['ai_price_type'] === 'free' && in_array('Beginner', $r['ai_levels'], true)
        && array_intersect([3, 6], $r['ai_tech_ids']) !== [],
        $live->getLastStatus() . ' ' . Check::export($r));
    $r = $live->analyzeQuery('build 3D games');
    Check::that('live: "build 3D games" -> no technology filters (keyword fallback)',
        $live->getLastStatus() === 'ok' && $r['ai_tech_ids'] === [], $live->getLastStatus() . ' ' . Check::export($r));
}

// ================================================================ 2. SQL filtering & sorting

Check::section('2. CourseModel::findCourses() — filtering & sorting');

$all = $model->findCourses([]);
Check::that('no filters -> 22 courses', count($all) === 22, (string) count($all));
Check::that('each course carries platform_name and technologies[]',
    $all !== [] && array_filter($all, static fn($c) => !isset($c['platform_name']) || !is_array($c['technologies'])) === []);

$free = $model->findCourses(['price_type' => 'free']);
Check::that('price_type=free -> 8 courses, all price 0',
    count($free) === 8 && array_filter($free, static fn($c) => (float) $c['price'] !== 0.0) === [], Check::export($ids($free)));
$paid = $model->findCourses(['price_type' => 'paid']);
Check::that('price_type=paid -> 14 courses, all price > 0',
    count($paid) === 14 && array_filter($paid, static fn($c) => (float) $c['price'] <= 0.0) === []);

$udemy = $model->findCourses(['platform_ids' => [2]]);
Check::that('platform_ids=[Udemy] -> 9 courses, all Udemy',
    count($udemy) === 9 && array_filter($udemy, static fn($c) => $c['platform_name'] !== 'Udemy') === []);
Check::that('platform_ids=[Coursera, Pluralsight] -> 13 courses', count($model->findCourses(['platform_ids' => [1, 3]])) === 13);

$php = $ids($model->findCourses(['tech_ids' => [1]]));
sort($php);
Check::that('tech_ids=[PHP] -> courses 13, 14, 19, 20', $php === [13, 14, 19, 20], Check::export($php));
$reactOrAngular = $model->findCourses(['tech_ids' => [7, 8]]);
Check::that('tech_ids=[React, Angular] uses OR semantics (5 courses)', count($reactOrAngular) === 5, Check::export($ids($reactOrAngular)));

$backend = $ids($model->findCourses(['tech_ids' => [1, 9, 5, 2, 12]]));
sort($backend);
Check::that('broad backend tech list matches ANY technology (12 courses)',
    $backend === [2, 8, 10, 11, 12, 13, 14, 18, 19, 20, 21, 22], Check::export($backend));

$wanted = ['tech_ids' => [1, 9, 5, 2, 12], 'levels' => ['Beginner'], 'price_type' => 'free', 'platform_ids' => [3]];
$close = $model->findCoursesWithFallback($wanted, ['price_type', 'levels']);
$closeIds = $ids($close['courses']);
sort($closeIds);
Check::that('fallback: free Beginner backend on Pluralsight -> paid, price relaxed',
    $close['relaxed'] === ['price_type'] && $closeIds === [13, 18]
    && $close['filters']['price_type'] === null && $close['filters']['levels'] === ['Beginner'],
    Check::export([$close['relaxed'], $closeIds]));
$strict = $model->findCoursesWithFallback($wanted, []);
Check::that('fallback: manual criteria are never dropped', $strict['courses'] === [] && $strict['relaxed'] === []);
$byLevel = $model->findCoursesWithFallback(['tech_ids' => [6], 'levels' => ['Advanced'], 'price_type' => 'free'], ['price_type', 'levels']);
Check::that('fallback: drops levels when dropping price is not enough', $byLevel['relaxed'] === ['levels'], Check::export($byLevel['relaxed']));
$exact = $model->findCoursesWithFallback(['tech_ids' => [6], 'price_type' => 'free'], ['price_type']);
Check::that('fallback: exact matches are returned unchanged', $exact['relaxed'] === [] && count($exact['courses']) === 4);

$adv = $ids($model->findCourses(['levels' => ['Advanced']]));
Check::that('levels=[Advanced] -> course 17', $adv === [17], Check::export($adv));
Check::that('levels=[Beginner, Intermediate] -> 21 courses', count($model->findCourses(['levels' => ['Beginner', 'Intermediate']])) === 21);
Check::that('invalid level value is ignored, not an error', count($model->findCourses(['levels' => ['Expert']])) === 22);

$combo = $ids($model->findCourses(['price_type' => 'free', 'levels' => ['Beginner'], 'tech_ids' => [6, 3], 'platform_ids' => [1]]));
sort($combo);
Check::that('combined: Coursera + free + Beginner + (HTML/CSS|JavaScript) -> 1, 3, 5, 6, 22', $combo === [1, 3, 5, 6, 22], Check::export($combo));
$combo2 = $ids($model->findCourses(['platform_ids' => [3], 'levels' => ['Intermediate'], 'tech_ids' => [7]]));
Check::that('combined: Pluralsight + Intermediate + React -> 16', $combo2 === [16], Check::export($combo2));

$docker = $model->findCourses(['q' => 'docker']);
Check::that('keyword q="docker" matches course 17', in_array(17, $ids($docker), true), Check::export($ids($docker)));
$sqlTech = $ids($model->findCourses(['q' => 'SQL']));
Check::that('keyword q also matches technology names (q="SQL" includes 10 and 14)',
    in_array(10, $sqlTech, true) && in_array(14, $sqlTech, true), Check::export($sqlTech));
Check::that('keyword with LIKE wildcards is escaped (q="%" -> 0)', $model->findCourses(['q' => '%']) === []);

$isMonotonic = static function (array $values, bool $ascending): bool {
    for ($i = 1, $n = count($values); $i < $n; $i++) {
        if ($ascending ? $values[$i] < $values[$i - 1] : $values[$i] > $values[$i - 1]) {
            return false;
        }
    }
    return true;
};
$col = static fn(array $courses, string $key): array => array_map(static fn($c) => $c[$key], $courses);

$byRating = $model->findCourses(['sort' => 'rating_desc']);
Check::that('sort=rating_desc -> ratings non-increasing', $isMonotonic(array_map('floatval', $col($byRating, 'rating')), false));
Check::that('sort=price_asc -> prices non-decreasing', $isMonotonic(array_map('floatval', $col($model->findCourses(['sort' => 'price_asc']), 'price')), true));
Check::that('sort=price_desc -> prices non-increasing', $isMonotonic(array_map('floatval', $col($model->findCourses(['sort' => 'price_desc']), 'price')), false));
$newest = $model->findCourses(['sort' => 'newest']);
Check::that('sort=newest -> created_at non-increasing', $isMonotonic(array_map('strtotime', $col($newest, 'created_at')), false));
Check::that('unknown sort falls back to rating_desc',
    $ids($model->findCourses(['sort' => 'title; DROP TABLE courses'])) === $ids($byRating));

$inj = Check::noThrow('SQL injection in q does not error', static fn() => $model->findCourses(['q' => "' OR 1=1 --"]));
Check::that("SQL injection q=\"' OR 1=1 --\" -> 0 rows", $inj === []);
$inj2 = Check::noThrow('SQL injection in id lists does not error',
    static fn() => $model->findCourses(['platform_ids' => ['1) OR (1=1'], 'tech_ids' => ['0 UNION SELECT 1']]));
Check::that('injection strings in id lists are cast/ignored', is_array($inj2) && count($inj2) <= 22);
Check::that('courses table intact after injection attempts', $count('SELECT COUNT(*) FROM courses') === 22);

// ================================================================ 3. Admin auth & CRUD integrity

Check::section('3. Admin authentication & CRUD integrity');

$st = $pdo->prepare('SELECT password_hash FROM admins WHERE username = ?');
$st->execute(['admin']);
$hash = (string) $st->fetchColumn();
Check::that('seeded admin uses a bcrypt hash', str_starts_with($hash, '$2y$') && password_get_info($hash)['algoName'] === 'bcrypt');

// The documented dev password lives in a comment of database/seed.sql ("--   password: …").
$seedSql = (string) file_get_contents(__DIR__ . '/../database/seed.sql');
if (preg_match('/^--\s*password:\s*(\S+)/m', $seedSql, $m) === 1) {
    Check::that('password_verify() accepts the documented dev password', password_verify($m[1], $hash));
} else {
    Check::skip('password_verify() with dev password', 'no "-- password:" comment in seed.sql');
}
Check::that('password_verify() rejects a wrong password', !password_verify('definitely-wrong', $hash));
Check::that('dummy hash for unknown users has the same bcrypt cost as the stored hash',
    (password_get_info(DUMMY_BCRYPT_HASH)['options']['cost'] ?? null) === (password_get_info($hash)['options']['cost'] ?? 0)
    && !str_contains((string) file_get_contents(__DIR__ . '/../public/api/auth.php'), 'password_hash('));

$coursesBefore = $count('SELECT COUNT(*) FROM courses');
$linksBefore = $count('SELECT COUNT(*) FROM course_technologies');
$valid = [
    'title'       => '[TEST] Verification course',
    'platform_id' => 2,
    'url'         => 'https://www.udemy.com/course/the-complete-sql-bootcamp/',
    'price'       => '19.99',
    'rating'      => '4.1',
    'duration'    => '3h',
    'level'       => 'Intermediate',
    'description' => 'Temporary row created by tests/verify_system.php.',
];

try {
    $newId = Check::noThrow('createCourse() with valid data', static fn() => $model->createCourse($valid, [12, 2]));
    Check::that('createCourse() returns a new id', is_int($newId) && $newId > 0);
    $created = is_int($newId) ? $model->getCourseById($newId) : null;
    $techNames = array_column($created['technologies'] ?? [], 'name');
    sort($techNames);
    Check::that('course row + 2 tech links stored',
        $created !== null && $created['title'] === $valid['title'] && (float) $created['price'] === 19.99
        && $techNames === ['MySQL', 'SQL'] && $count('SELECT COUNT(*) FROM course_technologies') === $linksBefore + 2,
        Check::export($techNames));

    // Invalid technology id -> FK violation inside the transaction -> rollback.
    $rolledBack = false;
    try {
        $model->createCourse(array_merge($valid, ['title' => '[TEST] Rollback course']), [1, 99999]);
    } catch (PDOException) {
        $rolledBack = true;
    }
    Check::that('createCourse() with invalid tech id throws PDOException', $rolledBack);
    Check::that('...and rolls back (no course row, no orphan links)',
        $count('SELECT COUNT(*) FROM courses WHERE title = ?', ['[TEST] Rollback course']) === 0
        && $count('SELECT COUNT(*) FROM courses') === $coursesBefore + 1
        && $count('SELECT COUNT(*) FROM course_technologies') === $linksBefore + 2);
    Check::that('no open transaction left behind', !$pdo->inTransaction());

    $invalidCases = [
        'rating 6.0'          => ['rating' => '6.0'],
        'negative price'      => ['price' => '-1'],
        'javascript: URL'     => ['url' => 'javascript:alert(1)'],
        'unknown level'       => ['level' => 'Expert'],
        'empty description'   => ['description' => '   '],
    ];
    foreach ($invalidCases as $label => $override) {
        $threw = false;
        try {
            $model->createCourse(array_merge($valid, ['title' => '[TEST] Invalid'], $override), []);
        } catch (InvalidArgumentException) {
            $threw = true;
        }
        Check::that("validation rejects {$label}", $threw);
    }
    Check::that('no rows created by invalid input', $count('SELECT COUNT(*) FROM courses WHERE title = ?', ['[TEST] Invalid']) === 0);

    if (is_int($newId)) {
        Check::that('deleteCourse() returns true for an existing course', $model->deleteCourse($newId) === true);
        Check::that('course gone and junction rows cascaded',
            $model->getCourseById($newId) === null
            && $count('SELECT COUNT(*) FROM course_technologies WHERE course_id = ?', [$newId]) === 0
            && $count('SELECT COUNT(*) FROM course_technologies') === $linksBefore);
        Check::that('deleteCourse() on the same id again returns false', $model->deleteCourse($newId) === false);
    }
    Check::that('deleteCourse() on a non-existent id returns false', $model->deleteCourse(999999999) === false);
} finally {
    $cleanup = $pdo->prepare('DELETE FROM courses WHERE title LIKE ?');
    $cleanup->execute(['[TEST]%']);
}
Check::that('catalog restored to its original size', $count('SELECT COUNT(*) FROM courses') === $coursesBefore
    && $count('SELECT COUNT(*) FROM course_technologies') === $linksBefore);

// ================================================================ 4. HTTP checks (optional)

Check::section('4. HTTP API (anonymous client)');

/** @return array{status:int, json:mixed} */
$http = static function (string $method, string $path, ?string $body = null, string $contentType = 'application/json') use ($baseUrl): array {
    $ch = curl_init($baseUrl . $path);
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: ' . $contentType;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);
    return ['status' => $status, 'json' => is_string($raw) ? json_decode($raw, true) : null];
};

if ($baseUrl === '') {
    Check::skip('HTTP checks', 'set EDUSTACK_BASE_URL, e.g. http://localhost/edustack/public');
} elseif (!function_exists('curl_init')) {
    Check::skip('HTTP checks', 'cURL extension not available');
} else {
    $r = $http('POST', '/api/admin_courses.php', json_encode($valid));
    Check::that('anonymous POST admin_courses.php -> 401 Unauthorized',
        $r['status'] === 401 && ($r['json']['success'] ?? null) === false, 'HTTP ' . $r['status']);
    $r = $http('DELETE', '/api/admin_courses.php?id=1');
    Check::that('anonymous DELETE admin_courses.php -> 401 Unauthorized', $r['status'] === 401, 'HTTP ' . $r['status']);
    Check::that('course 1 still exists after anonymous DELETE', $model->getCourseById(1) !== null);
    $r = $http('GET', '/api/admin_courses.php');
    Check::that('GET admin_courses.php -> 405 Method Not Allowed', $r['status'] === 405, 'HTTP ' . $r['status']);
    $r = $http('POST', '/api/auth.php', 'action=login&username=admin&password=x', 'application/x-www-form-urlencoded');
    Check::that('form-encoded POST auth.php -> 415 (CSRF guard)', $r['status'] === 415, 'HTTP ' . $r['status']);
    $r = $http('POST', '/api/auth.php', json_encode(['action' => 'login', 'username' => 'admin', 'password' => 'definitely-wrong']));
    Check::that('wrong password -> 401 with generic message',
        $r['status'] === 401 && ($r['json']['error'] ?? '') === 'Invalid username or password.', 'HTTP ' . $r['status']);
    $r = $http('GET', '/api/auth.php');
    Check::that('GET auth.php -> not authenticated', $r['status'] === 200 && ($r['json']['authenticated'] ?? null) === false);
    $r = $http('GET', '/api/search.php?meta=1');
    Check::that('GET search.php?meta=1 -> platforms + technologies',
        $r['status'] === 200 && count($r['json']['platforms'] ?? []) === 3 && count($r['json']['technologies'] ?? []) === 12);
    $r = $http('GET', '/api/search.php?price_type=free&sort=price_asc');
    Check::that('GET search.php?price_type=free -> 8 courses', $r['status'] === 200 && ($r['json']['count'] ?? null) === 8);
    $r = $http('GET', '/api/search.php?q=' . rawurlencode(str_repeat('a', 201)));
    Check::that('GET search.php with q > 200 chars -> 400', $r['status'] === 400, 'HTTP ' . $r['status']);
}

// ================================================================ 5. preview, file protection, performance, UI

Check::section('5. FR-07, NFR-04, NFR-06, NFR-07');

$source = static fn(string $path): string => (string) file_get_contents(__DIR__ . '/../' . $path);
$hasAll = static fn(string $haystack, array $needles): bool
    => array_filter($needles, static fn(string $n): bool => !str_contains($haystack, $n)) === [];
$view = $source('views/home.php');
$js = $source('public/assets/js/app.js');

// FR-07 course preview (static: payload and markup, not behaviour in a browser)
$previewFields = ['title', 'platform_name', 'description', 'level', 'price', 'rating', 'duration', 'url'];
Check::that('FR-07: every course carries all fields shown in the preview',
    array_filter($model->findCourses([]), static fn(array $c): bool => $c['technologies'] === []
        || array_filter($previewFields, static fn(string $f): bool => (string) ($c[$f] ?? '') === '') !== []) === []);
Check::that('FR-07: preview modal has an element for each field', $hasAll($view, [
    'id="course-modal-platform"', 'id="course-modal-title"', 'id="course-modal-badges"', 'id="course-modal-description"',
    'id="course-modal-techs"', 'id="course-modal-domain"', 'id="course-modal-url"', 'id="course-modal-cta"',
]));
Check::that('FR-07: app.js fills the modal from the course object', $hasAll($js, [
    'function openCoursePreview(', 'm.title.textContent = course.title', 'm.description.textContent = course.description',
    'course.technologies.map(', 'safeExternalUrl(course.url)',
]));
Check::that('FR-07: course site opens only from the link, in a new tab',
    str_contains($view, 'id="course-modal-cta" target="_blank" rel="noopener noreferrer"')
    && str_contains($js, 'onclick: () => openCoursePreview(course, previewButton)'));

// NFR-04 server file protection
Check::that('NFR-04: root .htaccess denies all HTTP access',
    preg_match('/^Require all denied\s*$/m', $source('.htaccess')) === 1);
Check::that('NFR-04: public/.htaccess re-allows the web root',
    preg_match('/^Require all granted\s*$/m', $source('public/.htaccess')) === 1);
$isApache = false;
if (str_ends_with($baseUrl, '/public') && function_exists('curl_init')) {
    $headers = @get_headers($baseUrl . '/', true);
    $isApache = is_array($headers) && str_contains(Check::export($headers['Server'] ?? ''), 'Apache');
}
foreach (['config/database.php', 'database/seed.sql'] as $protected) {
    $label = "NFR-04: Apache answers 403 for {$protected}";
    if (!$isApache) {
        Check::skip($label, 'needs EDUSTACK_BASE_URL pointing at Apache, ending in /public');
        continue;
    }
    $ch = curl_init(substr($baseUrl, 0, -strlen('/public')) . '/' . $protected);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);
    Check::that($label, $status === 403, 'HTTP ' . $status);
}

// NFR-06 performance
Check::that('NFR-06: model call is bounded (5 s connect, 10 s total, 256 tokens, minimal thinking)',
    AiSearchService::CONNECT_TIMEOUT === 5 && AiSearchService::TOTAL_TIMEOUT === 10
    && ($req['generationConfig']['maxOutputTokens'] ?? null) === 256
    && ($req['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null) === 'minimal');
$indexed = static fn(string $table): array => array_column(
    array_filter($pdo->query("SHOW INDEX FROM {$table}")->fetchAll(PDO::FETCH_ASSOC),
        static fn(array $i): bool => (int) $i['Seq_in_index'] === 1),
    'Column_name'
);
Check::that('NFR-06: filter columns are indexed',
    array_diff(['platform_id', 'level', 'price', 'rating'], $indexed('courses')) === []
    && in_array('technology_id', $indexed('course_technologies'), true));
Check::that('NFR-06: a new search aborts the unfinished one',
    $hasAll($js, ['state.controller?.abort()', 'signal: controller.signal']));
$started = microtime(true);
$found = $baseUrl !== '' && function_exists('curl_init')
    ? $http('GET', '/api/search.php?q=SQL&sort=price_asc')['status'] === 200
    : $model->findCourses(['q' => 'SQL', 'sort' => 'price_asc']) !== [];
$ms = (int) round((microtime(true) - $started) * 1000);
Check::that("NFR-06: search without AI answers in under 1000 ms ({$ms} ms)", $found && $ms < 1000);

// NFR-07 usability and responsiveness (static markers)
Check::that('NFR-07: responsive layout with a collapsible filter panel', $hasAll($view, [
    'name="viewport" content="width=device-width, initial-scale=1"', 'id="filters-toggle"', 'lg:hidden',
    'id="filters-panel" class="hidden w-full shrink-0 lg:block', 'sm:grid-cols-2 xl:grid-cols-3',
]));
Check::that('NFR-07: dialogs handle Escape and Tab; counts and AI bar are aria-live',
    $hasAll($js, ["event.key === 'Escape'", "event.key !== 'Tab'"])
    && preg_match('/id="results-count"[^>]*aria-live="polite"/', $view) === 1
    && preg_match('/id="ai-bar"[^>]*aria-live="polite"/', $view) === 1
    && substr_count($view, 'role="dialog"') === 2);
Check::that('NFR-07: main controls are labelled in Polish and English', $hasAll($view, [
    'Szukaj z AI', '/ AI Search', 'Filtry / Filters', 'Sortuj / Sort', 'Poziom / Difficulty level', 'Cena / Price',
    'Dodaj kurs / Add course', 'Zaloguj / Log in', 'Przejdź do kursu / Go to Course',
]));
Check::that('NFR-07: status messages exist in Polish and English', $hasAll($js, [
    'AI jest wyłączone', 'AI is disabled', 'AI chwilowo niedostępne', 'AI temporarily unavailable',
    'Brak dokładnych wyników', 'No exact matches', 'Znaleziono', 'found', 'Sesja wygasła', 'Session expired',
]));

// ================================================================ summary

Check::section('Summary');
if (Check::$phpErrors !== []) {
    Check::that('no PHP warnings/notices during the whole run', false, implode(' | ', Check::$phpErrors));
}
restore_error_handler();
if ($aiLogFile !== false && is_file($aiLogFile)) {
    unlink($aiLogFile);
}

printf("%d passed, %d failed, %d skipped%s", Check::$pass, Check::$fail, Check::$skip, PHP_EOL);
if (Check::$fail > 0) {
    echo 'Failed checks:', PHP_EOL, '  - ', implode(PHP_EOL . '  - ', Check::$failures), PHP_EOL;
    exit(1);
}
echo 'ALL CHECKS PASSED', PHP_EOL;
exit(0);
