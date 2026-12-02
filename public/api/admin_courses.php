<?php
/**
 * EduStack — /api/admin_courses.php  (admin CRUD, session-protected)
 *
 *   POST   (application/json)
 *          {title, platform_id, url, price, rating, duration, level,
 *           description, tech_ids: int[]}       -> 201 {success, id, course}
 *   DELETE ?id=N                               -> 200 {success, id} | 404
 *
 * Every request without an authenticated admin session is rejected with
 * HTTP 401 Unauthorized before any input is processed.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

use EduStack\Models\CourseModel;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!in_array($method, ['POST', 'DELETE'], true)) {
    edustack_json_error('Method Not Allowed', 405, ['Allow' => 'POST, DELETE']);
}

$admin = edustack_current_admin();
session_write_close(); // release the session lock; nothing else is written
if ($admin === null) {
    edustack_json_error('Unauthorized', 401);
}

try {
    $model = new CourseModel(edustack_config()['pdo']);

    if ($method === 'POST') {
        $body = edustack_read_json_body();

        $techIds = $body['tech_ids'] ?? [];
        if (!is_array($techIds)) {
            edustack_json_error('tech_ids must be an array of technology ids.', 400);
        }

        try {
            $id = $model->createCourse($body, $techIds);
        } catch (InvalidArgumentException $e) {
            edustack_json_error($e->getMessage(), 400);
        } catch (PDOException $e) {
            // 23000 = integrity constraint violation (unknown platform/technology id)
            if ($e->getCode() === '23000') {
                edustack_json_error('Unknown platform_id or technology id.', 400);
            }
            throw $e;
        }

        edustack_json([
            'success' => true,
            'id'      => $id,
            'course'  => $model->getCourseById($id),
        ], 201);
    }

    // DELETE ?id=N
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        edustack_json_error('Query parameter id must be a positive integer.', 400);
    }
    if (!$model->deleteCourse($id)) {
        edustack_json_error('Course not found.', 404);
    }
    edustack_json(['success' => true, 'id' => $id]);
} catch (Throwable $e) {
    error_log('[EduStack] admin_courses.php: ' . $e->getMessage());
    edustack_json_error('Internal Server Error', 500);
}
