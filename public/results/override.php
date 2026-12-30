<?php

declare(strict_types=1);

use QuizMyClass\Auth\Session;
use QuizMyClass\Support\Endpoint;
use QuizMyClass\Support\Http;
use QuizMyClass\Support\ResultsRepository;
use QuizMyClass\Support\RoomRepository;

$runtime = require dirname(__DIR__, 2) . '/app/bootstrap.php';

$redirect = '/';
try {
    $user = Endpoint::postUser($runtime);
    $room = (new RoomRepository($runtime['database']))->findBySlug((string) ($_POST['room_slug'] ?? ''));
    if ($room === null) {
        throw new RuntimeException('Quiz not found.');
    }
    $slug = rawurlencode((string) $room['slug']);
    $redirect = '/results.php?room=' . $slug;
    // Blank points (or the undo button) returns to the automatic mark.
    $raw = isset($_POST['undo']) ? '' : trim((string) ($_POST['points'] ?? ''));
    $points = $raw === '' ? null : filter_var($raw, FILTER_VALIDATE_FLOAT);
    if ($points === false) {
        throw new RuntimeException('Points must be a number.');
    }
    $attempt = (new ResultsRepository($runtime['database']))->override(
        (int) $room['id'],
        (int) $user['id'],
        (int) ($_POST['attempt_id'] ?? 0),
        (int) ($_POST['question_id'] ?? 0),
        $points,
        is_string($_POST['note'] ?? null) ? $_POST['note'] : '',
    );
    $redirect .= '&rev=' . (int) $attempt['revision_id'] . '&student=' . (int) $attempt['user_id']
        . '&attempt=' . (int) $attempt['id'];
    Session::set('flash_success', $points === null ? 'Automatic mark restored.' : 'Mark changed.');
} catch (Throwable $exception) {
    Session::set('flash_error', Http::safeMessage($exception));
}
Http::redirect($redirect);
