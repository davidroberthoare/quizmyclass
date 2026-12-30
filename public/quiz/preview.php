<?php

declare(strict_types=1);

use QuizMyClass\Auth\Session;
use QuizMyClass\Support\Endpoint;
use QuizMyClass\Support\Grader;
use QuizMyClass\Support\Http;
use QuizMyClass\Support\QuizRepository;
use QuizMyClass\Support\RoomRepository;
use QuizMyClass\Support\View;

$runtime = require dirname(__DIR__, 2) . '/app/bootstrap.php';
$user = Endpoint::pageUser($runtime);

$room = (new RoomRepository($runtime['database']))->findBySlug((string) ($_GET['room'] ?? ''));
if ($room === null || (int) $room['owner_id'] !== (int) $user['id'] || $room['state'] !== 'editing') {
    Session::set('flash_error', 'Only the teacher can preview a quiz that is being edited.');
    Http::redirect('/');
}

// Read-only: shows what activating now would publish, and records nothing.
$snapshot = (new QuizRepository($runtime['database']))->approvedSnapshot((int) $room['id']);
$presented = Grader::present($snapshot, QuizRepository::settingsFor($room), random_int(1, PHP_INT_MAX >> 33));
$saved = [];
$e = View::e(...);
$pts = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';

View::begin($runtime, [
    'title' => $room['name'],
    'heading' => 'Preview',
    'user' => $user,
    'back' => '/q/' . rawurlencode((string) $room['slug']),
    'backLabel' => 'Quiz',
    'wide' => true,
]);
?>
<p class="block block-strong inset">
    <?php if ($presented === []): ?>
        Nothing to preview yet. Approve a question and it appears here.
    <?php else: ?>
        This is how students will see the <?= count($presented) ?> approved
        question<?= count($presented) === 1 ? '' : 's' ?>. Nothing you pick here is saved or marked.
    <?php endif; ?>
</p>
<?php require dirname(__DIR__, 2) . '/app/Views/question_fields.php'; ?>
<?php View::end();
