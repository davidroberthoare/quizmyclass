<?php

declare(strict_types=1);

use QuizMyClass\Support\Endpoint;
use QuizMyClass\Support\Http;
use QuizMyClass\Support\RoomRepository;

$runtime = require dirname(__DIR__, 2) . '/app/bootstrap.php';

// Sent by the quiz page itself. A POST with a CSRF token, so that another page cannot put a signed-in
// student on a class list (and show that teacher their name) just by embedding the quiz address.
try {
    $user = Endpoint::postUser($runtime);
    $rooms = new RoomRepository($runtime['database']);
    $room = $rooms->findBySlug((string) ($_POST['room_slug'] ?? ''));
    if ($room === null) {
        throw new RuntimeException('Quiz not found.');
    }
    if ((int) $room['owner_id'] !== (int) $user['id']) {
        $rooms->join((int) $room['id'], (int) $user['id']);
    }
    Http::json(['status' => 'ok']);
} catch (Throwable $exception) {
    Http::json(['status' => 'error', 'message' => Http::safeMessage($exception)], 400);
}
