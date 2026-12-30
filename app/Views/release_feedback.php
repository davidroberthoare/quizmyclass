<?php
/**
 * Lets the teacher show students more once a quiz is over. Included by public/results.php;
 * expects $revision, $revisionId, $results, $room, $e and $csrf.
 */

use QuizMyClass\Support\QuizRepository;

$versionSettings = QuizRepository::revisionSettings($revision);
$released = $results->releasedFeedback($revisionId);
$items = [
    'score' => 'Score',
    'correctness' => 'Which answers were right or wrong',
    'correct_answers' => 'Correct answers',
    'explanations' => 'Explanations',
];
$fromSettings = array_map(
    static fn (string $key): bool => $versionSettings['feedback_when'] !== 'never' && !empty($versionSettings['show_' . $key]),
    array_combine(array_keys($items), array_keys($items)),
);
?>
<div class="section-heading no-print" id="release"><h2>What students can see</h2></div>
<?php if (!in_array(false, $fromSettings, true)): ?>
    <p class="form-hint no-print">The quiz settings already show students everything: score, right or wrong, correct answers and explanations.</p>
    <?php
    return;
endif;
?>
<form action="/results/release.php" method="post" class="no-print"
      data-confirm="Change what students can see for their submitted attempts? What you release is hidden while the quiz is live again, but they may remember what they have seen.">
    <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
    <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
    <input type="hidden" name="revision_id" value="<?= $revisionId ?>">
    <div class="list list-strong list-outline-ios list-dividers-ios inset">
        <ul>
            <?php foreach ($items as $key => $text): ?>
                <?php $already = $fromSettings[$key]; ?>
                <li class="item-content">
                    <div class="item-inner">
                        <div class="item-title"><?= $e($text) ?><?php if ($already): ?><div class="item-footer">Shown by the quiz settings</div><?php endif; ?></div>
                        <div class="item-after">
                            <label class="toggle<?= $already ? ' disabled' : '' ?>"><input type="checkbox" name="release[]" value="<?= $key ?>" aria-label="<?= $e($text) ?>"
                                <?= $already ? 'checked disabled' : ($released[$key] ? 'checked' : '') ?>><i class="toggle-icon"></i></label>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="block"><button class="button button-tonal" type="submit">Save what students see</button></div>
</form>
