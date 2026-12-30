<?php
/**
 * Sheet where the teacher says what a question needs. Included by public/q.php for the owner while editing;
 * expects $room, $e and $csrf. public/assets/js/room.js fills in the question id and opens it.
 */

use QuizMyClass\Support\QuestionRepository;

$phrases = [
    'Needs more thinking than recall',
    'Wrong options are too easy to rule out',
    'Check the answer',
    'Unclear wording',
    'Spelling/Grammar',
    'Too similar to another question',
];
?>
<div class="popup" id="needs-changes" role="dialog" aria-label="Needs changes">
    <div class="view">
        <div class="page">
            <div class="navbar">
                <div class="navbar-bg"></div>
                <div class="navbar-inner">
                    <div class="left"><a class="link popup-close" href="#">Cancel</a></div>
                    <div class="title">Needs changes</div>
                </div>
            </div>
            <div class="page-content">
                <form action="/questions/moderate.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="room_slug" value="<?= $e($room['slug']) ?>">
                    <input type="hidden" name="question_id" value="">
                    <input type="hidden" name="status" value="rejected">
                    <div class="list list-strong list-outline-ios inset">
                        <ul>
                            <li class="item-content item-input">
                                <div class="item-inner">
                                    <label class="item-title item-label" for="feedback-note">What should change?</label>
                                    <div class="item-input-wrap">
                                        <textarea id="feedback-note" name="feedback" rows="4" required
                                                  maxlength="<?= QuestionRepository::MAX_FEEDBACK ?>"></textarea>
                                    </div>
                                </div>
                            </li>
                        </ul>
                    </div>
                    <p class="form-hint">The whole class can see this note.</p>
                    <div class="phrase-list" role="group" aria-label="Quick phrases">
                        <?php foreach ($phrases as $phrase): ?>
                            <button class="button button-small button-tonal" type="button" data-phrase="<?= $e($phrase) ?>"><?= $e($phrase) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="block">
                        <button class="button button-fill button-large" type="submit">Send to author</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
