<?php
/**
 * The questions as a student answers them. Shared by the real attempt and the teacher's preview.
 * Expects: $presented (from Grader::present), $saved (question id => response), $e, $pts.
 */
?>
        <?php foreach ($presented as $number => $question): ?>
            <?php
            $id = (int) $question['id'];
            $value = $saved[$id] ?? null;
            $name = 'answer[' . $id . ']';
            ?>
            <div class="card question-card" data-question="<?= $id ?>" data-type="<?= $e($question['type']) ?>">
                <div class="card-content card-content-padding">
                    <fieldset class="question-fieldset">
                        <legend>
                            <span class="question-number">Question <?= $number + 1 ?> of <?= count($presented) ?></span>
                            <span class="question-points"><?= $e($pts((float) $question['points'])) ?> pt<?= (float) $question['points'] === 1.0 ? '' : 's' ?></span>
                        </legend>
                        <div class="question-prompt-body"><?= $question['prompt_html'] ?></div>

                        <?php if (in_array($question['type'], ['multiple_choice', 'multiple_select'], true)): ?>
                            <?php $multi = $question['type'] === 'multiple_select'; ?>
                            <?php if ($multi): ?><p class="form-hint">Select all that apply.</p><?php endif; ?>
                            <div class="list list-strong list-outline-ios list-dividers-ios">
                                <ul>
                                    <?php foreach ($question['choice_order'] as $index): ?>
                                        <?php
                                        $checked = $multi
                                            ? is_array($value) && in_array($index, $value, true)
                                            : $value === $index;
                                        ?>
                                        <li>
                                            <label class="item-<?= $multi ? 'checkbox' : 'radio' ?> item-content">
                                                <input type="<?= $multi ? 'checkbox' : 'radio' ?>"
                                                       name="<?= $e($name . ($multi ? '[]' : '')) ?>"
                                                       value="<?= (int) $index ?>" <?= $checked ? 'checked' : '' ?>>
                                                <i class="icon-<?= $multi ? 'checkbox' : 'radio' ?>"></i>
                                                <div class="item-inner"><div class="item-title"><?= $e($question['choices'][$index]) ?></div></div>
                                            </label>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php elseif ($question['type'] === 'true_false'): ?>
                            <div class="list list-strong list-outline-ios list-dividers-ios">
                                <ul>
                                    <?php foreach (['true' => 'True', 'false' => 'False'] as $v => $label): ?>
                                        <li>
                                            <label class="item-radio item-content">
                                                <input type="radio" name="<?= $e($name) ?>" value="<?= $v ?>" <?= $value === $v ? 'checked' : '' ?>>
                                                <i class="icon-radio"></i>
                                                <div class="item-inner"><div class="item-title"><?= $label ?></div></div>
                                            </label>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <div class="list list-strong list-outline-ios list-dividers-ios">
                                <ul>
                                    <li class="item-content item-input">
                                        <div class="item-inner">
                                            <div class="item-input-wrap">
                                                <input type="<?= $question['type'] === 'numeric' ? 'number' : 'text' ?>"
                                                       <?= $question['type'] === 'numeric' ? 'step="any" inputmode="decimal"' : 'maxlength="500"' ?>
                                                       name="<?= $e($name) ?>" autocomplete="off"
                                                       aria-label="Your answer to question <?= $number + 1 ?>"
                                                       placeholder="<?= $question['type'] === 'numeric' ? 'Enter a number' : 'Type your answer' ?>"
                                                       value="<?= $value === null ? '' : $e((string) $value) ?>">
                                            </div>
                                        </div>
                                    </li>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </fieldset>
                </div>
            </div>
        <?php endforeach; ?>
