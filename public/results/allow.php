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
    $revisionId = (int) ($_POST['revision_id'] ?? 0);
    $redirect = '/results.php?room=' . rawurlencode((string) $room['slug']) . '&rev=' . $revisionId;
    $results = new ResultsRepository($runtime['database']);
    $studentId = (int) ($_POST['user_id'] ?? 0);
    $results->allowAttempt((int) $room['id'], (int) $user['id'], $revisionId, $studentId);
    $redirect .= '&student=' . $studentId;
    Session::set('flash_success', 'This student can take one more attempt.');
} catch (Throwable $exception) {
    Session::set('flash_error', Http::safeMessage($exception));
}
Http::redirect($redirect);
