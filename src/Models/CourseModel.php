<?php
/**
 * EduStack — CourseModel (data-access layer for the course catalog).
 *
 * Security invariant: every statement goes through PDO::prepare() +
 * PDOStatement::execute(). User input never reaches the SQL text; IN-lists
 * use generated "?" placeholders and ORDER BY uses a fixed whitelist map.
 */

declare(strict_types=1);

namespace EduStack\Models;

use InvalidArgumentException;
use PDO;
use Throwable;

final class CourseModel
{
    /** Allowed values of courses.level (mirrors the ENUM in schema.sql). */
    public const LEVELS = ['Beginner', 'Intermediate', 'Advanced'];

    /** Allowed price filter values: free -> price = 0, paid -> price > 0. */
    public const PRICE_TYPES = ['free', 'paid'];

    /** Sort key => fixed ORDER BY clause (never built from user input). */
    public const SORT_OPTIONS = [
        'rating_desc' => 'c.rating DESC, c.title ASC',
        'price_asc'   => 'c.price ASC, c.rating DESC',
        'price_desc'  => 'c.price DESC, c.rating DESC',
        'newest'      => 'c.created_at DESC, c.id DESC',
    ];

    public const DEFAULT_SORT = 'rating_desc';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Searches the catalog with optional, combinable filters.
     *
     * @param array{
     *     q?: string|null,
     *     platform_ids?: array<int|string>,
     *     tech_ids?: array<int|string>,
     *     levels?: array<string>,
     *     price_type?: string|null,
     *     sort?: string|null
     * } $filters
     * @return list<array<string, mixed>> courses with platform_name and technologies[]
     */
    public function findCourses(array $filters): array
    {
        $sql = 'SELECT c.id, c.title, c.platform_id, c.url, c.price, c.rating, c.duration,'
             . ' c.level, c.description, c.created_at, p.name AS platform_name'
             . ' FROM courses c'
             . ' JOIN platforms p ON p.id = c.platform_id'
             . ' WHERE 1=1';
        $params = [];

        $platformIds = self::toIntList($filters['platform_ids'] ?? []);
        if ($platformIds !== []) {
            $sql .= ' AND c.platform_id IN (' . self::placeholders($platformIds) . ')';
            array_push($params, ...$platformIds);
        }

        $techIds = self::toIntList($filters['tech_ids'] ?? []);
        if ($techIds !== []) {
            $sql .= ' AND c.id IN (SELECT ct.course_id FROM course_technologies ct'
                  . ' WHERE ct.technology_id IN (' . self::placeholders($techIds) . '))';
            array_push($params, ...$techIds);
        }

        $levels = self::normalizeLevels($filters['levels'] ?? []);
        if ($levels !== []) {
            $sql .= ' AND c.level IN (' . self::placeholders($levels) . ')';
            array_push($params, ...$levels);
        }

        $priceType = $filters['price_type'] ?? null;
        if ($priceType === 'free') {
            $sql .= ' AND c.price = 0';
        } elseif ($priceType === 'paid') {
            $sql .= ' AND c.price > 0';
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . self::escapeLike($q) . '%';
            $sql .= ' AND (c.title LIKE ? OR c.description LIKE ?'
                  . ' OR EXISTS (SELECT 1 FROM course_technologies ct2'
                  . ' JOIN technologies t2 ON t2.id = ct2.technology_id'
                  . ' WHERE ct2.course_id = c.id AND t2.name LIKE ?))';
            array_push($params, $like, $like, $like);
        }

        $sort = (string) ($filters['sort'] ?? '');
        $orderBy = self::SORT_OPTIONS[$sort] ?? self::SORT_OPTIONS[self::DEFAULT_SORT];
        $sql .= ' ORDER BY ' . $orderBy;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $courses = array_map([self::class, 'castCourse'], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return $this->attachTechnologies($courses);
    }

    /**
     * findCourses() with a "close matches" fallback: when nothing matches exactly,
     * retries without the price type, then without levels, then without both, and
     * returns the first non-empty result. Only criteria named in $relaxable may be
     * dropped; technologies and platforms are always kept.
     *
     * @param array<string, mixed> $filters  same shape as findCourses()
     * @param list<string>         $relaxable subset of ['price_type', 'levels']
     * @return array{courses: list<array<string, mixed>>, filters: array<string, mixed>, relaxed: list<string>}
     *         filters = the ones actually applied; relaxed = [] for exact (or no) results
     */
    public function findCoursesWithFallback(array $filters, array $relaxable): array
    {
        $courses = $this->findCourses($filters);
        if ($courses === []) {
            $dropped = ['price_type' => null, 'levels' => []];
            foreach ([['price_type'], ['levels'], ['price_type', 'levels']] as $attempt) {
                if (array_diff($attempt, $relaxable) !== []) {
                    continue;
                }
                $relaxedFilters = array_replace($filters, array_intersect_key($dropped, array_flip($attempt)));
                $matches = $this->findCourses($relaxedFilters);
                if ($matches !== []) {
                    return ['courses' => $matches, 'filters' => $relaxedFilters, 'relaxed' => $attempt];
                }
            }
        }
        return ['courses' => $courses, 'filters' => $filters, 'relaxed' => []];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCourseById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.title, c.platform_id, c.url, c.price, c.rating, c.duration,'
            . ' c.level, c.description, c.created_at, p.name AS platform_name'
            . ' FROM courses c JOIN platforms p ON p.id = c.platform_id'
            . ' WHERE c.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return $this->attachTechnologies([self::castCourse($row)])[0];
    }

    /**
     * @return list<array{id: int, name: string, website_url: string}>
     */
    public function getPlatforms(): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, website_url FROM platforms ORDER BY name ASC');
        $stmt->execute();
        return array_map(
            static fn(array $r): array => [
                'id'          => (int) $r['id'],
                'name'        => (string) $r['name'],
                'website_url' => (string) $r['website_url'],
            ],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getTechnologies(): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM technologies ORDER BY name ASC');
        $stmt->execute();
        return array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * Inserts a course and its technology links atomically.
     *
     * @param array<string, mixed> $data title, platform_id, url, price, rating, duration, level, description
     * @param array<int|string>    $techIds technologies.id values
     * @return int new courses.id
     * @throws InvalidArgumentException on invalid input (nothing is written)
     * @throws \PDOException on DB errors (transaction rolled back)
     */
    public function createCourse(array $data, array $techIds): int
    {
        $course = self::validateCourseData($data);
        $techIds = self::toIntList($techIds);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO courses (title, platform_id, url, price, rating, duration, level, description)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $course['title'],
                $course['platform_id'],
                $course['url'],
                $course['price'],
                $course['rating'],
                $course['duration'],
                $course['level'],
                $course['description'],
            ]);
            $courseId = (int) $this->pdo->lastInsertId();

            if ($techIds !== []) {
                $link = $this->pdo->prepare(
                    'INSERT INTO course_technologies (course_id, technology_id) VALUES (?, ?)'
                );
                foreach ($techIds as $techId) {
                    $link->execute([$courseId, $techId]);
                }
            }

            $this->pdo->commit();
            return $courseId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Deletes a course; course_technologies rows are removed by ON DELETE CASCADE.
     *
     * @return bool true when a row was deleted, false when the id did not exist
     */
    public function deleteCourse(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM courses WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * Adds "technologies" => [{id, name}, ...] to every course with ONE query.
     *
     * @param list<array<string, mixed>> $courses
     * @return list<array<string, mixed>>
     */
    private function attachTechnologies(array $courses): array
    {
        if ($courses === []) {
            return [];
        }

        $ids = array_column($courses, 'id');
        $stmt = $this->pdo->prepare(
            'SELECT ct.course_id, t.id, t.name'
            . ' FROM course_technologies ct'
            . ' JOIN technologies t ON t.id = ct.technology_id'
            . ' WHERE ct.course_id IN (' . self::placeholders($ids) . ')'
            . ' ORDER BY t.name ASC'
        );
        $stmt->execute($ids);

        $byCourse = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byCourse[(int) $row['course_id']][] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        foreach ($courses as &$course) {
            $course['technologies'] = $byCourse[$course['id']] ?? [];
        }
        unset($course);

        return $courses;
    }

    /**
     * Validates and normalises input for createCourse().
     *
     * @param array<string, mixed> $data
     * @return array{title: string, platform_id: int, url: string, price: string, rating: string,
     *               duration: string, level: string, description: string}
     */
    private static function validateCourseData(array $data): array
    {
        $errors = [];

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            $errors[] = 'title is required (max 255 characters)';
        }

        $platformId = filter_var($data['platform_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($platformId === false) {
            $errors[] = 'platform_id must be a positive integer';
        }

        $url = trim((string) ($data['url'] ?? ''));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($url === '' || mb_strlen($url) > 500
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array($scheme, ['http', 'https'], true)) {
            $errors[] = 'url must be a valid http(s) URL (max 500 characters)';
        }

        $price = filter_var($data['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($price === false || $price < 0 || $price > 99999999.99) {
            $errors[] = 'price must be a number >= 0';
        }

        $rating = filter_var($data['rating'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($rating === false || $rating < 1.0 || $rating > 5.0) {
            $errors[] = 'rating must be between 1.0 and 5.0';
        }

        $duration = trim((string) ($data['duration'] ?? ''));
        if ($duration === '' || mb_strlen($duration) > 20) {
            $errors[] = 'duration is required (max 20 characters, e.g. "42h")';
        }

        $level = (string) ($data['level'] ?? '');
        if (!in_array($level, self::LEVELS, true)) {
            $errors[] = 'level must be one of: ' . implode(', ', self::LEVELS);
        }

        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            $errors[] = 'description is required';
        }

        if ($errors !== []) {
            throw new InvalidArgumentException('Invalid course data: ' . implode('; ', $errors) . '.');
        }

        return [
            'title'       => $title,
            'platform_id' => (int) $platformId,
            'url'         => $url,
            'price'       => number_format((float) $price, 2, '.', ''),
            'rating'      => number_format((float) $rating, 1, '.', ''),
            'duration'    => $duration,
            'level'       => $level,
            'description' => $description,
        ];
    }

    /**
     * Casts DB row values to JSON-friendly scalar types.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function castCourse(array $row): array
    {
        $row['id']          = (int) $row['id'];
        $row['platform_id'] = (int) $row['platform_id'];
        $row['price']       = (float) $row['price'];
        $row['rating']      = (float) $row['rating'];
        return $row;
    }

    /**
     * Keeps only positive integers, de-duplicated.
     *
     * @param mixed $values
     * @return list<int>
     */
    private static function toIntList(mixed $values): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }
        $ints = [];
        foreach ($values as $value) {
            $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($int !== false) {
                $ints[$int] = $int;
            }
        }
        return array_values($ints);
    }

    /**
     * Keeps only whitelisted ENUM levels (case-insensitive input), de-duplicated.
     *
     * @param mixed $values
     * @return list<string>
     */
    private static function normalizeLevels(mixed $values): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }
        $levels = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }
            foreach (self::LEVELS as $allowed) {
                if (strcasecmp(trim($value), $allowed) === 0) {
                    $levels[$allowed] = $allowed;
                }
            }
        }
        return array_values($levels);
    }

    /** "?, ?, ?" for an IN (...) list of the given size. */
    private static function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /** Escapes LIKE wildcards so user text is matched literally (default escape char "\"). */
    private static function escapeLike(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
    }
}
