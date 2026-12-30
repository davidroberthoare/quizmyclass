<?php
/**
 * The editing-mode question list. Students see their own questions first, then the class's; the teacher
 * sees one ordered list with filters. Included by public/q.php; expects $room, $roomQuestions, $counts,
 * $isOwner, $user, $e, $csrf.
 */

use QuizMyClass\Support\View;

$editorUrl = '/questions/editor.php?room=' . rawurlencode((string) $room['slug']);
$listClass = 'list media-list list-strong list-outline-ios list-dividers-ios inset question-list';

if ($isOwner) {
    $groups = ['all' => ['Questions', $roomQuestions]];
} else {
    $mine = array_values(array_filter($roomQuestions, static fn (array $q): bool => (int) $q['author_id'] === (int) $user['id']));
    // What needs the student's attention comes first; otherwise keep the quiz order (usort is stable).
    usort($mine, static fn (array $a, array $b): int => ($b['status'] === 'rejected') <=> ($a['status'] === 'rejected'));
    $class = array_values(array_filter($roomQuestions, static fn (array $q): bool => (int) $q['author_id'] !== (int) $user['id']));
    $groups = ['mine' => ['Your questions', $mine], 'class' => ['Class questions', $class]];
}
?>
<?php if ($isOwner && $roomQuestions !== []): ?>
    <?php
    $authors = [];
    foreach ($roomQuestions as $q) {
        $authorId = (int) $q['author_id'];
        $authors[$authorId] ??= ['name' => $authorId === (int) $user['id'] ? 'You' : (string) $q['author_name'], 'count' => 0];
        $authors[$authorId]['count']++;
    }
    uasort($authors, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    ?>
    <?php if (count($authors) > 1): ?>
        <label class="author-filter">
            <span>Written by</span>
            <select data-author-filter>
                <option value="">Everyone (<?= count($roomQuestions) ?>)</option>
                <?php foreach ($authors as $authorId => $author): ?>
                    <option value="<?= $authorId ?>"><?= $e($author['name']) ?> (<?= $author['count'] ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <div class="toolbar-actions" role="group" aria-label="Show questions">
        <?php foreach ([
            'all' => ['All', count($roomQuestions)],
            'draft' => ['To review', $counts['draft']],
            'rejected' => ['Needs changes', $counts['rejected']],
            'approved' => ['Approved', $counts['approved']],
        ] as $key => [$text, $count]): ?>
            <button class="button button-small <?= $key === 'all' ? 'button-fill' : 'button-tonal' ?>" type="button"
                    data-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"><?= $e($text) ?> (<span data-filter-count><?= $count ?></span>)</button>
        <?php endforeach; ?>
    </div>
<?php elseif (!$isOwner): ?>
    <p class="form-hint"><?= count($roomQuestions) ?> of <?= (int) $room['max_questions'] ?> questions written · <?= $counts['approved'] ?> approved</p>
<?php endif; ?>

<?php foreach ($groups as $group => [$heading, $items]): ?>
    <section data-group="<?= $group ?>">
        <div class="section-heading"><h2><?= $e($heading) ?></h2></div>
        <?php if ($items === []): ?>
            <div class="empty-state">
                <?= View::icon('quiz', 40) ?>
                <p><?= $group === 'class' ? 'Nobody else has added a question yet.' : ($group === 'mine' ? 'You have not written a question yet.' : 'No questions yet. Add the first one, or share the link with your class.') ?></p>
                <?php if ($group !== 'class'): ?>
                    <a class="button button-fill external" href="<?= $e($editorUrl) ?>">Add a question</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="<?= $listClass ?> <?= $isOwner ? 'sortable sortable-opposite' : '' ?>"
                 <?= $isOwner ? 'data-question-sortable' : '' ?>>
                <ul>
                    <?php foreach ($items as $question): ?>
                        <?php require __DIR__ . '/question_card.php'; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<p class="form-hint" data-filter-empty hidden>No questions in this list.</p>

<?php if ($isOwner): ?>
    <?php if ($roomQuestions !== []): ?>
        <div class="toolbar-actions">
            <?php foreach (['approve_all' => ['Approve all waiting', 'color-green'], 'unapprove_all' => ['Return approved to waiting', 'color-orange']] as $action => [$text, $color]): ?>
                <form action="/questions/moderate.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
                    <input type="hidden" name="action" value="<?= $action ?>">
                    <button class="button button-small button-tonal <?= $color ?>" type="submit"><?= $e($text) ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form action="/questions/moderate.php" method="post" id="moderate-form" hidden>
        <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
        <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
        <input type="hidden" name="question_id" value="">
        <input type="hidden" name="status" value="">
    </form>
    <form action="/questions/move.php" method="post" id="move-form" hidden>
        <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
        <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
        <input type="hidden" name="question_id" value="">
        <input type="hidden" name="direction" value="">
    </form>
<?php endif; ?>
