<?php

declare(strict_types=1);

use QuizMyClass\Auth\Session;
use QuizMyClass\Support\AttemptRepository;
use QuizMyClass\Support\Csrf;
use QuizMyClass\Support\Endpoint;
use QuizMyClass\Support\Grader;
use QuizMyClass\Support\Http;
use QuizMyClass\Support\QuizRepository;
use QuizMyClass\Support\QuizSettings;
use QuizMyClass\Support\ResultsRepository;
use QuizMyClass\Support\RoomRepository;
use QuizMyClass\Support\View;

$runtime = require dirname(__DIR__, 2) . '/app/bootstrap.php';
$user = Endpoint::pageUser($runtime);

$attempts = new AttemptRepository($runtime['database']);
try {
    $attempt = $attempts->findOwned((int) ($_GET['id'] ?? 0), (int) $user['id']);
    $room = (new RoomRepository($runtime['database']))->findById((int) $attempt['room_id']);
    $revision = (new QuizRepository($runtime['database']))->revision((int) $attempt['revision_id']);
    if ($room === null || $revision === null) {
        throw new RuntimeException('Quiz not found.');
    }
} catch (Throwable $exception) {
    Session::set('flash_error', Http::safeMessage($exception));
    Http::redirect('/');
}

$e = View::e(...);
$settings = QuizRepository::revisionSettings($revision);
$snapshot = QuizRepository::revisionQuestions($revision);
$presented = Grader::present($snapshot, $settings, (int) $attempt['seed']);
$backUrl = '/q/' . rawurlencode((string) $room['slug']);
$inProgress = $attempt['status'] === 'in_progress';
$pts = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';

View::begin($runtime, [
    'title' => $room['name'],
    'heading' => 'Attempt ' . (int) $attempt['attempt_number'],
    'user' => $user,
    'back' => $backUrl,
    'backLabel' => 'Quiz',
    'wide' => true,
]);

if ($inProgress):
    $saved = $attempts->answers((int) $attempt['id']);
    $remaining = empty($attempt['deadline_at']) ? null : max(0, strtotime((string) $attempt['deadline_at']) - time());
    ?>
    <form action="/quiz/submit.php" method="post" id="attempt-form"
          data-attempt-id="<?= (int) $attempt['id'] ?>"
          data-csrf="<?= $e(Csrf::token()) ?>"
          <?= $remaining === null ? '' : 'data-remaining="' . (int) $remaining . '"' ?>>
        <input type="hidden" name="csrf_token" value="<?= $e(Csrf::token()) ?>">
        <input type="hidden" name="attempt_id" value="<?= (int) $attempt['id'] ?>">

        <div class="attempt-bar">
            <div>
                <h1><?= $e($room['name']) ?></h1>
                <div class="meta"><span data-answered-count>0</span> of <?= count($presented) ?> answered ·
                    <span data-save-status role="status" aria-live="polite">Answers save as you go</span></div>
            </div>
            <?php if ($remaining !== null): ?>
                <div class="timer" role="timer" aria-label="Time remaining" data-timer>--:--</div>
            <?php endif; ?>
        </div>

        <?php require dirname(__DIR__, 2) . '/app/Views/question_fields.php'; ?>

        <div class="editor-actions">
            <button class="button button-fill button-large" type="submit">Submit quiz</button>
        </div>
    </form>
    <?php
    View::end('', ['/assets/js/attempt.js']);
    return;
endif;

// ---- Finished attempt: score and whatever feedback the quiz allows ----
$now = QuizRepository::now();
// While the quiz is live, what matters is the version students can take now.
$live = $room['state'] === 'active'
    ? (new QuizRepository($runtime['database']))->latestRevision((int) $room['id']) ?? $revision
    : $revision;
$attemptsLeft = $attempts->hasAttemptsLeft($live, (int) $user['id']);
$released = (new ResultsRepository($runtime['database']))->releasedFeedback((int) $revision['id']);
$flags = QuizSettings::feedback($settings, (string) $room['state'], $now, $attemptsLeft, $released);
if ($room['state'] === 'active'
    && !QuizSettings::keyReleasable(QuizRepository::revisionSettings($live), $now, $attemptsLeft)
) {
    $flags['correct_answers'] = $flags['explanations'] = false;
}
$reviewAnswers = $attempts->gradedAnswers((int) $attempt['id']);
?>
<div class="page-header">
    <div>
        <h1><?= $e($room['name']) ?></h1>
        <div class="meta">
            Attempt <?= (int) $attempt['attempt_number'] ?>
            <?= $attempt['status'] === 'expired' ? '· time ran out' : '' ?>
        </div>
    </div>
</div>
<?php if ($flags['score']): ?>
    <div class="block block-strong inset score-card">
        <div class="score-number"><?= $e($pts((float) $attempt['score'])) ?> <small>/ <?= $e($pts((float) $attempt['max_score'])) ?></small></div>
        <?php if ((float) $attempt['max_score'] > 0): ?>
            <div class="score-percent"><?= (int) round(100 * (float) $attempt['score'] / (float) $attempt['max_score']) ?>%</div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="block block-strong inset">
        <?= View::chip('Submitted', 'green') ?>
        <?= $settings['feedback_when'] === 'after_close'
            ? 'Your answers are in. Results appear after the quiz closes.'
            : 'Your answers are in.' ?>
    </div>
<?php endif; ?>
<?php if ($settings['feedback_when'] !== 'never' && !$flags['correct_answers'] && !$flags['explanations']
    && (!empty($settings['show_correct_answers']) || !empty($settings['show_explanations']))): ?>
    <p class="form-hint">Correct answers and explanations appear once you have no attempts left or the quiz closes.</p>
<?php endif; ?>
<a class="button button-large external review-back" href="<?= $e($backUrl) ?>">Back to quiz</a>
<?php
if ($flags['correctness'] || $flags['correct_answers'] || $flags['explanations']) {
    $reviewQuestions = $presented;
    // Re-attach answer keys and explanations from the snapshot; presented copies deliberately omit them.
    $byId = [];
    foreach ($snapshot as $q) {
        $byId[(int) $q['id']] = $q;
    }
    foreach ($reviewQuestions as $i => $q) {
        $reviewQuestions[$i] = $byId[(int) $q['id']];
    }
    $reviewFlags = $flags;
    require dirname(__DIR__, 2) . '/app/Views/review.php';
}
View::end();
