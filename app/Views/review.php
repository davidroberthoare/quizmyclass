<?php
/**
 * Graded question list for a finished attempt.
 * Expects: $reviewQuestions (presented order, snapshot questions incl. answer + explanation),
 * $reviewAnswers (question id => graded answer row), $reviewFlags (correctness, correct_answers, explanations).
 */

use QuizMyClass\Support\Grader;
use QuizMyClass\Support\View;

foreach ($reviewQuestions as $number => $question):
    $row = $reviewAnswers[(int) $question['id']] ?? null;
    $given = $row['answer'] ?? null;
    $full = (float) $question['points'];
    $overridden = $row !== null && ($row['override_points'] ?? null) !== null;
    $awarded = (float) ($overridden ? $row['override_points'] : ($row['points_awarded'] ?? 0));
    $correct = $overridden ? $awarded >= $full - 1e-9 : $row !== null && (int) ($row['is_correct'] ?? 0) === 1;
    ?>
    <div class="card review-card">
        <div class="card-content card-content-padding">
            <div class="review-head">
                <strong>Question <?= $number + 1 ?></strong>
                <?php if ($reviewFlags['correctness']): ?>
                    <?= $correct ? View::chip('✓ Correct', 'green') : ($awarded > 0 ? View::chip('Part marks', 'orange') : View::chip('✗ Incorrect', 'red')) ?>
                    <span class="review-points"><?= rtrim(rtrim(number_format($awarded, 2, '.', ''), '0'), '.') ?: '0' ?> / <?= rtrim(rtrim(number_format((float) $question['points'], 2, '.', ''), '0'), '.') ?> <?= (float) $question['points'] === 1.0 ? 'pt' : 'pts' ?></span>
                <?php endif; ?>
            </div>
            <div class="review-prompt"><?= $question['prompt_html'] ?></div>
            <?php if (($question['author'] ?? '') !== ''): ?>
                <p class="form-hint review-author">Written by <?= View::e($question['author']) ?></p>
            <?php endif; ?>
            <p class="review-line"><span><?= View::e($reviewAnswerLabel ?? 'Your answer') ?>:</span> <strong><?= View::e(Grader::describeResponse($question, $given)) ?></strong></p>
            <?php if ($reviewFlags['correct_answers'] && !$correct): ?>
                <p class="review-line"><span>Correct answer:</span> <strong><?= View::e(Grader::describeCorrect($question)) ?></strong></p>
            <?php endif; ?>
            <?php if ($reviewFlags['explanations'] && trim((string) ($question['explanation_html'] ?? '')) !== ''): ?>
                <div class="review-explanation"><?= $question['explanation_html'] ?></div>
            <?php endif; ?>
            <?php if ($overridden && ($reviewFlags['correctness'] || isset($reviewOverride))): ?>
                <div class="feedback-note"><strong>Adjusted by teacher.</strong> <?= View::e($row['override_note']) ?></div>
            <?php endif; ?>
            <?php if (isset($reviewOverride)): ?>
                <form action="/results/override.php" method="post" class="override-form no-print">
                    <input type="hidden" name="csrf_token" value="<?= View::e($reviewOverride['csrf']) ?>">
                    <input type="hidden" name="room_slug" value="<?= View::e($reviewOverride['slug']) ?>">
                    <input type="hidden" name="attempt_id" value="<?= (int) $reviewOverride['attempt_id'] ?>">
                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                    <label>Points
                        <input type="number" name="points" min="0" max="<?= View::e($full) ?>" step="0.1" value="<?= View::e($awarded) ?>">
                    </label>
                    <label class="override-note">Note to student
                        <input type="text" name="note" maxlength="500" value="<?= View::e($overridden ? $row['override_note'] : '') ?>">
                    </label>
                    <button class="button button-small button-tonal" type="submit">Change mark</button>
                    <?php if ($overridden): ?>
                        <button class="button button-small" type="submit" name="undo" value="1">Undo</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
