# Classroom flow: review and build plan

Written 30 December 2026 after playing the full lesson as one teacher and three students, over HTTP
and in a browser at phone (375 px) and laptop (1280 px) widths.

**Status:** all six steps below were built on 30 December 2026. Sections 1 onward describe the app as it
was before that work.

The lesson: the class researches a topic, students write questions into a shared quiz, the teacher
approves them or asks for a rewrite, the quiz goes live, students take it, the teacher watches and
then marks, adjusts and follows up.

## 1. What the app does today

| Stage | Works | Missing for this lesson |
| --- | --- | --- |
| Set up | Quiz with its own link, question caps, minimum approved count | Nowhere to state the topic or what makes a good question |
| Write | Five question types, explanations, points; students edit only their own | Classmates' answers are hidden; own questions are mixed into the list; no delete |
| Review | Approve, reject, hide, return to draft, approve all, reorder | No written feedback; no sign that a rejected question was rewritten |
| Go live | Approved questions are frozen; editing and answers disappear for students | A closed quiz can only return by making a new version |
| Take | Autosave, resume, timer, shuffle, attempt limit, open and close times | See bugs 1, 2 and 6 |
| Watch | Counts of students, submitted, in progress, average | No names, no per-student progress, no "not started", no refresh |
| Follow up | Best score, attempt detail, item analysis, CSV, reset student or everyone | No sorting, no mark override; reset deletes the student's history |

## 2. How to test

Start the server (`php -S 127.0.0.1:8080 -t public public/router.php`), then:

```bash
php tests/classroom.php                 # whole lesson
php tests/classroom.php --slow          # also lets a timer run out
php tests/classroom.php --stop=review   # leaves a quiz waiting for review
php tests/classroom.php --stop=live     # leaves a quiz mid-attempt
```

`PASS` works, `FAIL` is a bug, `GAP` is a feature below that is not built yet. The script prints a
link to the quiz it made; open it with the local test accounts for the part a script cannot judge.
Use a private window to be teacher and student at once.

Browser checklist, at 375 px and at laptop width:

1. **Student writing:** can I find my own questions, see their status, and read a classmate's whole question?
2. **Teacher reviewing:** can I judge and answer a question without leaving the list? How many taps each?
3. **Student rewriting:** is it obvious what the teacher wants and what to press?
4. **Student taking:** is every word readable, and is saving or time left clear?
5. **Teacher watching:** can I see who is stuck without touching anything?
6. **Teacher marking:** can I find a wrongly marked answer, fix it, and see the score change?

## 3. Findings

### Bugs (all reproduced)

1. **Long answer choices are cut off with "…" while taking a quiz**, so students cannot read them.
   `public/quiz/attempt.php`, choice `.item-title`.
2. **Text typed as time runs out is lost.** The page submits at 0:00, but `AttemptRepository::submit()`
   closes the attempt as expired before saving the answers sent with it.
3. **A student who walks away from a timed quiz stays "in progress".** Attempts are only expired when
   that student returns, so they are missing from the teacher's results.
4. **The Print button does nothing.** `public/results.php` uses an inline `onclick`, which the site's
   own Content-Security-Policy blocks.
5. **Status chips are close to unreadable in dark mode:** white on light orange or blue measured at
   1.7:1; the project's AA target is 4.5:1.
6. **The answer key is shown before a retry.** With retries and "Show correct answers" both on, attempt 1
   reveals everything needed for attempt 2.

### Experience

1. **The teacher cannot review from the review list.** Prompts are cut to two lines on a phone and the
   wrong options are never shown. Judging a question means opening the editor, which has no Approve button.
2. **A teacher fixing a typo un-approves the question.** Any save returns it to draft.
3. **Reject is a dead end** for a student: a red chip with no reason and no next step.
4. Setup, sharing and four counters fill the teacher's first screen; questions start below it.
5. The "Add question" button covers the last question's details on a phone.
6. On a phone the results table scrolls sideways and hides the last column.
7. The teacher's view of a student says "Your answer".
8. While a new version is being edited, students cannot reach their earlier attempts from the quiz page.

## 4. Decisions built into the plan

- **Classmates' answers and explanations are visible while writing**, as requested. This reverses a rule
  in `AGENTS.md`, so step 3 updates that file. It is a quiz setting, on by default.
- **Feedback is one current note per question**, visible to the whole class. Earlier notes stay in the audit log.
- **"Reject" becomes "Needs changes"** and requires a note. The stored status stays `rejected`.
- **"Resubmitted" is worked out, not stored:** a `draft` that has feedback. This avoids rebuilding the
  `questions` table to change its status constraint.
- **Correct answers and explanations wait until a student has no attempts left, or the quiz closes.** Score and
  right/wrong still show at once. With unlimited attempts they wait for the close.
- **Overrides sit beside the automatic mark**, never replacing it, so they can be undone.
- **"Allow another attempt" is separate from "Delete attempts"**, so letting a student retry keeps the history.

## 5. Build steps

One commit per step. After each, run all three and update tests whose rule deliberately changed:

```bash
php -d zend.assertions=1 -d assert.exception=1 tests/run.php
php tests/http.php
php tests/classroom.php --slow
```

Each step lists the `classroom.php` checks that should turn to PASS. Follow `AGENTS.md`: check the owner on the
server, CSRF on every POST, escape output, Framework7 components first.

### Step 1: Fix the bugs

- Let choice text wrap in `attempt.php` (scoped rule in `app.css`).
- In `submit()`, accept the final answers up to `GRACE_SECONDS` after the deadline, then grade as `expired`.
  Later than that, ignore them as now.
- Add `AttemptRepository::finalizeDueForRoom()`, using the same grace period. Call it at the top of
  `results.php`, `results/export.php` and the owner branch of `quiz_mode.php`.
- Replace the inline `onclick` with `data-print` and a listener in `app.js`.
- Give chips a dark text colour (or darker background) that reaches 4.5:1 in light and dark mode.
- Extend `QuizSettings::feedback()` with whether the student has attempts left; apply the rule in section 4.
- Pass a label to `review.php` so the teacher sees "Student's answer".

Checks: print button; text typed as time runs out; walked away; correct answers stay hidden while a retry is left.

### Step 2: Feedback and rewriting

- Migration `006_question_feedback.sql`: add `feedback_text TEXT NOT NULL DEFAULT ''` and `feedback_at TEXT` to `questions`.
  Update the migration list and count asserted in `tests/run.php`.
- `moderate()` takes an optional `feedback` (plain text, up to 1000 characters). `rejected` requires it. Approving
  clears it unless a new note is sent. Put the note in the audit details.
- One helper for labels, used everywhere: Waiting, Resubmitted, Needs changes, Approved, Hidden.
- "Needs changes" opens a sheet with a text box and quick phrases: "Needs more thinking than recall",
  "Wrong options are too easy to rule out", "Check the answer", "Unclear wording", "Too similar to another question".
- Show the note on the question and at the top of the student's editor, whose button becomes "Resubmit".
- A teacher's edit keeps the current status. A student editing an approved question is warned it goes back for review.

Checks: author sees feedback; classmates see it; rewrite vs new question; teacher's small edit stays approved.

### Step 3: A question list you can work from

- Question cards show the full prompt, every option with the correct one marked in words, the explanation,
  author, status and feedback.
- Students get "Your questions" (`data-group="mine"`), needs-changes first, then "Class questions" (`data-group="class"`).
- Teachers get filter buttons with counts (To review, Needs changes, Approved, All) and Approve / Needs changes
  buttons on each card. Return to the same scroll position after an action. Reordering is offered under All only.
- Setting `share_answers` (default on) controls whether classmates see answers and explanations. Hidden questions stay
  visible only to the teacher and author. Enforce this in `listForRoom()`.
- `POST /questions/delete.php`: students may delete their own unapproved questions, the teacher any, while editing.
  Confirm first and audit it.
- Move sharing and publishing into one compact block, so questions appear on the first phone screen.
- Leave room under the list for the "Add question" button.
- Change the matching rule in `AGENTS.md`. `http.php` and `run.php` assert the old rule: test both setting values.

Checks: classmates' answers; classmates' explanations; own questions first; delete own question.

### Step 4: Watching the quiz live

- Signing in and opening a quiz link adds a student to the quiz, so the class list includes students who wrote nothing.
- Results lists every student: Not started, Working (`2 of 6` answered), Finished, with time left if timed.
- Wrap it in `data-live-results` and refetch that part every 5 seconds while the quiz is active and the tab is visible.
  Do not replace it while the teacher is typing or has a menu open. Show "Updated just now" and say so if refreshing fails.

Checks: who is working; who has not started; updates without a reload.

### Step 5: Marking and follow-up

- `?sort=name|score|attempts|last&dir=asc|desc`, chosen from a fixed list, with sortable headings. On a phone use
  stacked rows instead of a sideways table.
- Migration `007_marking.sql`: add `override_points`, `override_note`, `overridden_at` to `quiz_answers`, and create
  `quiz_extra_attempts (revision_id, user_id, extra)`.
- `POST /results/override.php`: `attempt_id`, `question_id`, `points` (0 to the question's points, blank to undo), `note`.
  Check the attempt belongs to the owner's quiz. Create the answer row if the student left it blank. Recalculate the
  attempt score from the override or automatic mark. Show "Adjusted by teacher" and the note to the student.
- Item analysis lists what students typed for short and numeric answers, most common first, with "Accept this answer":
  it applies full-mark overrides to every matching answer in that version. Count overrides in the percent correct.
- "Allow another attempt" adds one for a student and keeps the history. "Delete attempts" stays, and also works for a
  student who is only in progress.
- Lifecycle action `open` makes a closed quiz active on the same version. Refuse if its close time has passed.
- Show past attempts, labelled with their version, on the quiz page while editing.

Checks: sort; typed answers; override; student sees the changed mark; closed quiz live again; past attempts while editing.
Add checks for "Accept this answer" and "Allow another attempt".

### Step 6: Extras worth having

- **Teacher's brief:** topic and "what makes a good question", shown above the list and in the editor.
- **Preview as a student** before going live, recording no attempt.
- **Contribution summary:** questions written, approved and rewritten per student, included in the CSV.
- **Credit the author** beside each question in the feedback after the quiz.
