<?php
/**
 * One question in the editing list, shown in full so it can be judged without opening it.
 * Included by question_list.php; expects $question, $isOwner, $room, $e, $csrf.
 */

use QuizMyClass\Support\Grader;
use QuizMyClass\Support\QuestionRepository;
use QuizMyClass\Support\View;

$id = (int) $question['id'];
$plain = mb_strimwidth(
    html_entity_decode(trim(strip_tags((string) $question['prompt_html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    0, 80, '…', 'UTF-8',
);
$label = $plain !== '' ? $plain : 'Question ' . $id;
$mine = (int) $question['author_id'] === (int) $user['id'];
$canSee = (bool) $question['can_see_answer'];
$answer = $canSee ? (json_decode((string) $question['answer_json'], true) ?: []) : [];
$choices = json_decode((string) $question['choices_json'], true) ?: [];
$correct = isset($answer['correct_index']) ? [(int) $answer['correct_index']] : array_map('intval', $answer['correct_indexes'] ?? []);
$editUrl = '/questions/editor.php?room=' . rawurlencode((string) $room['slug']) . '&id=' . $id;
$points = (float) $question['points'];
?>
<li data-question-id="<?= $id ?>" data-status="<?= $e($question['status']) ?>" data-author-id="<?= (int) $question['author_id'] ?>" <?= $isOwner ? '' : 'class="no-sorting"' ?>>
    <div class="item-content">
        <div class="item-inner question-item">
            <div class="question-meta">
                <?= View::chip(...QuestionRepository::reviewLabel($question)) ?>
                <span><?= $mine ? 'You' : $e($question['author_name']) ?> · <?= $e(ucfirst(str_replace('_', ' ', (string) $question['type']))) ?> · <?= $e($question['points']) ?> pt<?= $points === 1.0 ? '' : 's' ?></span>
            </div>
            <div class="question-prompt-body"><?= $question['prompt_html'] ?></div>
            <?php if ($choices !== []): ?>
                <ul class="answer-options">
                    <?php foreach ($choices as $index => $choice): ?>
                        <li>
                            <?= $e($choice) ?>
                            <?php if (in_array($index, $correct, true)): ?><?= View::chip('✓ Correct', 'green') ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($canSee): ?>
                <p class="answer-line">Answer: <strong><?= $e(Grader::describeCorrect(['type' => $question['type'], 'answer' => $answer])) ?></strong></p>
            <?php endif; ?>
            <?php if ($canSee && trim((string) $question['explanation_html']) !== ''): ?>
                <div class="review-explanation"><?= $question['explanation_html'] ?></div>
            <?php endif; ?>
            <?php if ($question['feedback_text'] !== ''): ?>
                <div class="feedback-note"><strong>Teacher:</strong> <?= nl2br($e($question['feedback_text'])) ?></div>
            <?php endif; ?>
            <div class="card-actions">
                <span class="card-review">
                    <?php if ($isOwner && $question['status'] !== 'approved'): ?>
                        <form action="/questions/moderate.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
                            <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
                            <input type="hidden" name="question_id" value="<?= $id ?>">
                            <input type="hidden" name="status" value="approved">
                            <button class="button button-small button-tonal color-green" type="submit"
                                    aria-label="Approve: <?= $e($label) ?>"><?= View::icon('check', 18) ?><span>Approve</span></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($isOwner): ?>
                        <button class="button button-small button-tonal color-orange" type="button" data-needs-changes="<?= $id ?>"
                                aria-label="Needs changes: <?= $e($label) ?>"><span>Needs changes</span></button>
                    <?php endif; ?>
                </span>
                <span class="card-icons">
                    <?php if ($question['can_edit']): ?>
                        <a class="link icon-only external" href="<?= $e($editUrl) ?>"
                           aria-label="Edit: <?= $e($label) ?>" title="Edit"><?= View::icon('edit') ?></a>
                    <?php endif; ?>
                    <?php if ($isOwner || ($mine && $question['status'] !== 'approved')): ?>
                        <form action="/questions/delete.php" method="post" data-confirm="Delete this question for good?">
                            <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
                            <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
                            <input type="hidden" name="question_id" value="<?= $id ?>">
                            <button class="link icon-only" type="submit" aria-label="Delete: <?= $e($label) ?>" title="Delete"><?= View::icon('close') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($isOwner): ?>
                        <button class="link icon-only" type="button" data-question-menu
                                data-question-id="<?= $id ?>" data-status="<?= $e($question['status']) ?>"
                                aria-label="Review options: <?= $e($label) ?>" title="Review options"><?= View::icon('more') ?></button>
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>
    <?php if ($isOwner): ?>
        <div class="sortable-handler" aria-label="Drag to reorder"></div>
    <?php endif; ?>
</li>
