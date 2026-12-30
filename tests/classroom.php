<?php

declare(strict_types=1);

/**
 * Plays a whole lesson against a RUNNING local server: one teacher and three students write, review,
 * take and mark a quiz. Uses only HTTP and the local test accounts (app/Auth/LocalTestLogin.php).
 *
 *   php tests/classroom.php                 full run
 *   php tests/classroom.php --stop=review   stop with questions waiting for the teacher
 *   php tests/classroom.php --stop=live     stop mid-quiz, one student finished and one still working
 *   php tests/classroom.php --slow          also test the timer running out (adds about 75 seconds)
 *   php tests/classroom.php --url=http://127.0.0.1:8080
 *
 * Every run creates a new quiz and leaves it in the local database, so you can open the printed link
 * and look at that stage in a browser.
 *
 * PASS  works        FAIL  should work today, but does not        GAP  wanted (docs/CLASSROOM-PLAN.md), not built
 * Exits 1 on any FAIL. GAPs do not fail the run; each should turn into a PASS as the plan is built.
 */

$options = getopt('', ['stop:', 'url:', 'slow']);
$base = rtrim((string) ($options['url'] ?? 'http://127.0.0.1:8080'), '/');
$stop = (string) ($options['stop'] ?? '');
if (!in_array(parse_url($base, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "This script writes test data, so it only runs against a local server.\n");
    exit(2);
}

$tally = ['PASS' => 0, 'FAIL' => 0, 'GAP' => 0];
$report = static function (string $level, string $name) use (&$tally): void {
    $tally[$level]++;
    echo str_pad($level, 5) . $name . "\n";
};
$check = static fn (string $name, bool $ok) => $report($ok ? 'PASS' : 'FAIL', $name);
$wanted = static fn (string $name, bool $ok) => $report($ok ? 'PASS' : 'GAP', $name);
$finish = static function (string $slug) use (&$tally, $base): never {
    echo "\n{$tally['PASS']} pass, {$tally['FAIL']} fail, {$tally['GAP']} gap\nQuiz: $base/q/$slug\n";
    exit($tally['FAIL'] === 0 ? 0 : 1);
};

/** One signed-in browser. */
final class Person
{
    private CurlHandle $curl;
    private string $csrf = '';
    public int $status = 0;
    public string $location = '';

    public function __construct(private readonly string $base, string $account)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 15]);
        $this->get('/');
        $this->post('/auth/local.php', ['account' => $account]);
        $this->get('/');
        if ($this->status !== 200 || $this->csrf === '') {
            fwrite(STDERR, "Could not sign in as $account at $base. Is the local server running?\n");
            exit(2);
        }
    }

    public function get(string $path): string
    {
        curl_setopt_array($this->curl, [CURLOPT_URL => $this->base . $path, CURLOPT_HTTPGET => true]);
        $body = $this->send();
        // A PHP warning printed into a page is a bug even when everything expected is also there.
        if (preg_match('#<b>(Warning|Notice|Deprecated|Fatal error)</b>:.*#', $body, $w) === 1) {
            fwrite(STDERR, "FAIL PHP error on {$path}: " . strip_tags($w[0]) . "\n");
            exit(1);
        }
        if (preg_match('/name="csrf_token" value="([a-f0-9]{64})"/', $body, $m) === 1) {
            $this->csrf = $m[1];
        }
        // The quiz page's script joins a student to the class; do the same here.
        if (preg_match('/\sdata-join\s.*?data-room-slug="([^"]+)"/s', $body, $m) === 1) {
            $this->post('/rooms/join.php', ['room_slug' => $m[1]]);
        }
        return $body;
    }

    /** @param array<string, mixed> $form */
    public function post(string $path, array $form): string
    {
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $this->base . $path,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($form + ['csrf_token' => $this->csrf]),
        ]);
        return $this->send();
    }

    private function send(): string
    {
        $body = (string) curl_exec($this->curl);
        $this->status = (int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->location = str_replace($this->base, '', (string) curl_getinfo($this->curl, CURLINFO_REDIRECT_URL));
        return $body;
    }
}

$teacher = new Person($base, 'teacher');
$ana = new Person($base, 'student1');
$ben = new Person($base, 'student2');
$cai = new Person($base, 'student3');

$settings = [
    'max_questions' => 40, 'student_question_cap' => 5, 'min_approved' => 5, 'open_at' => '', 'close_at' => '',
    'duration_minutes' => '', 'max_attempts' => 2, 'feedback_when' => 'immediate', 'show_score' => 1,
    'show_correctness' => 1, 'show_correct_answers' => 1, 'show_explanations' => 1, 'share_answers' => 1, 'brief' => 'BRIEF-NOTE: water cycle, ask why not what.',
];
$newQuiz = static function (string $name, string $slug) use ($teacher): void {
    $teacher->post('/rooms/create.php', ['name' => $name, 'slug' => $slug]);
};

// ---- 1. Setup ----
echo "\n1. Teacher sets up the quiz\n";
$slug = 'water-cycle-' . gmdate('md-His') . '-' . bin2hex(random_bytes(2));
$room = '/q/' . $slug;
$newQuiz('The Water Cycle ' . gmdate('H:i:s'), $slug);
$check('teacher creates a quiz', str_contains($teacher->get($room), 'Teacher'));
$teacher->post('/rooms/settings.php', ['room_slug' => $slug, 'name' => 'The Water Cycle ' . gmdate('H:i:s'), 'slug' => $slug] + $settings);
$check('teacher saves settings', str_contains($teacher->get($room), 'Approve at least 5 questions'));

// ---- 2. Writing ----
echo "\n2. Everyone writes questions\n";
/** @return int the new question's id, or 0 */
$write = static function (Person $who, array $question) use (&$slug, &$room, $teacher): int {
    $ids = static function () use ($teacher, &$room): array {
        preg_match_all('/<li data-question-id="(\d+)"/', $teacher->get($room), $m);
        return array_map('intval', $m[1]);
    };
    $before = $ids();
    $who->post('/questions/save.php', $question + ['room_slug' => $slug, 'points' => '1']);
    return (int) (array_values(array_diff($ids(), $before))[0] ?? 0);
};
$choice = static fn (string $prompt, array $choices, array $correct, string $why = '', string $type = 'multiple_choice'): array => [
    'type' => $type, 'prompt_html' => "<p>$prompt</p>", 'choice_text' => $choices, 'choice_correct' => $correct,
    'explanation_html' => $why === '' ? '' : "<p>$why</p>",
];
$q = [];
$q['teacher'] = $write($teacher, $choice('Which process turns liquid water into vapour?', ['Condensation', 'Evaporation', 'Runoff'], [1], 'Heat gives molecules the energy to escape.'));
$q['ana1'] = $write($ana, $choice('Why is rain fresh even though most of it evaporates from the salty sea?', ['Clouds filter the salt', 'Salt is left behind when water evaporates', 'Salt sinks in the air'], [1], 'ANA-EXPLANATION Only water molecules evaporate.'));
$q['ana2'] = $write($ana, ['type' => 'true_false', 'prompt_html' => '<p>Water is wet.</p>', 'true_false_correct' => 'true']);
$q['ben1'] = $write($ben, ['type' => 'short_text', 'prompt_html' => '<p>What do we call water soaking down into the soil?</p>', 'accepted_answers' => "infiltration\npercolation"]);
$q['ben2'] = $write($ben, ['type' => 'numeric', 'prompt_html' => '<p>About what percentage of water on Earth is fresh?</p>', 'numeric_answer' => '3', 'numeric_tolerance' => '0.5']);
$q['cai1'] = $write($cai, $choice('Which of these are precipitation?', ['Hail', 'Dew', 'Snow', 'Sleet'], [0, 2, 3], '', 'multiple_select'));
$check('teacher and students can all add questions of every type', !in_array(0, $q, true));
$page = $ana->get($room);
$check('students see each other\'s questions', str_contains($page, 'soaking down into the soil') && str_contains($page, 'Test Student 2'));
$ana->post('/questions/save.php', ['room_slug' => $slug, 'question_id' => $q['ben1'], 'type' => 'short_text', 'prompt_html' => '<p>HIJACK</p>', 'accepted_answers' => 'x', 'points' => '1']);
$check('students cannot edit each other\'s questions', !str_contains($teacher->get($room), 'HIJACK'));
$wanted('students see each other\'s answers while writing', str_contains($ana->get($room), 'infiltration'));
$wanted('students see each other\'s explanations while writing', str_contains($ben->get($room), 'ANA-EXPLANATION'));
$wanted('a student\'s own questions are grouped first', preg_match('/data-group="mine".*data-group="class"/s', $cai->get($room)) === 1);
$wanted('a student can delete their own question', str_contains($ana->get($room), '/questions/delete.php'));
$wanted('students see the teacher\'s brief', str_contains($cai->get($room), 'BRIEF-NOTE'));
if ($stop === 'review') {
    $finish($slug);
}

// ---- 3. Review ----
echo "\n3. Teacher reviews, students rewrite\n";
$review = static fn (int $id, string $status, string $feedback = '') => $teacher->post('/questions/moderate.php', [
    'room_slug' => $slug, 'question_id' => $id, 'status' => $status, 'feedback' => $feedback,
]);
$statusOf = static function (Person $who, int $id) use ($room): string {
    preg_match('/<li data-question-id="' . $id . '".*?<span class="badge[^>]*>([^<]+)/s', $who->get($room), $m);
    return $m[1] ?? '';
};
foreach (['teacher', 'ana1', 'ben1', 'ben2', 'cai1'] as $key) {
    $review($q[$key], 'approved');
}
$review($q['ana2'], 'rejected', 'FEEDBACK-NOTE Ask about something we researched.');
$check('teacher approves questions', $statusOf($teacher, $q['ben1']) === 'Approved');
$check('review status is visible to the whole class', $statusOf($cai, $q['ben1']) === 'Approved');
$wanted('author sees written feedback from the teacher', str_contains($ana->get($room), 'FEEDBACK-NOTE'));
$wanted('classmates see the feedback too', str_contains($cai->get($room), 'FEEDBACK-NOTE'));
$ben->post('/questions/moderate.php', ['room_slug' => $slug, 'question_id' => $q['ana2'], 'status' => 'approved']);
$check('students cannot approve questions', $statusOf($teacher, $q['ana2']) !== 'Approved');
$ana->post('/questions/save.php', ['room_slug' => $slug, 'question_id' => $q['ana2'], 'points' => '1', 'type' => 'true_false', 'prompt_html' => '<p>Plants add water vapour to the air.</p>', 'true_false_correct' => 'true']);
$check('author can rewrite, which returns it for review', $statusOf($teacher, $q['ana2']) !== 'Approved' && str_contains($teacher->get($room), 'Plants add water vapour'));
$wanted('teacher can tell a rewrite from a new question', $statusOf($teacher, $q['ana2']) === 'Resubmitted');
$review($q['ana2'], 'approved');
$teacher->post('/questions/save.php', ['room_slug' => $slug, 'question_id' => $q['ben2'], 'points' => '1', 'type' => 'numeric', 'prompt_html' => '<p>About what percentage of Earth\'s water is fresh?</p>', 'numeric_answer' => '3', 'numeric_tolerance' => '0.5']);
$wanted('a teacher\'s own small edit keeps the question approved', $statusOf($teacher, $q['ben2']) === 'Approved');
$review($q['ben2'], 'approved');

$preview = $teacher->get('/quiz/preview.php?room=' . $slug);
$wanted('teacher can preview the quiz as a student', str_contains($preview, 'data-question=') && !str_contains($preview, 'ANA-EXPLANATION'));

// ---- 4. Live ----
echo "\n4. Quiz goes live\n";
$teacher->post('/rooms/lifecycle.php', ['room_slug' => $slug, 'action' => 'activate']);
$check('teacher activates the quiz', str_contains($teacher->get($room), 'Close quiz'));
$page = $ana->get($room);
$check('students can no longer see questions or answers', !str_contains($page, 'soaking down') && !str_contains($page, 'infiltration') && !str_contains($page, 'FEEDBACK-NOTE'));
$ana->post('/questions/save.php', ['room_slug' => $slug, 'type' => 'true_false', 'prompt_html' => '<p>LATE</p>', 'true_false_correct' => 'true', 'points' => '1']);
$ana->get('/questions/editor.php?room=' . $slug);
$check('students can no longer add or edit', $ana->status === 303);
$dashboard = $cai->get('/');
$check('the live quiz is on a contributor\'s home page', str_contains($dashboard, $slug));

$start = static function (Person $who) use (&$slug): int {
    $who->post('/quiz/start.php', ['room_slug' => $slug]);
    return preg_match('/attempt\.php\?id=(\d+)/', $who->location, $m) === 1 ? (int) $m[1] : 0;
};
$answer = static fn (Person $who, int $attempt, int $question, mixed $value): string
    => $who->post('/quiz/answer.php', ['attempt_id' => $attempt, 'question_id' => $question, 'answer' => $value]);

$anaFirst = $start($ana);
$answer($ana, $anaFirst, $q['teacher'], '1');
$answer($ana, $anaFirst, $q['ana1'], '1');
$answer($ana, $anaFirst, $q['ana2'], 'true');
$answer($ana, $anaFirst, $q['ben1'], 'infiltraton'); // a typo: the usual reason to override a mark
$answer($ana, $anaFirst, $q['ben2'], '3');
$answer($ana, $anaFirst, $q['cai1'], ['0', '2']);
$page = $ana->get('/quiz/attempt.php?id=' . $anaFirst);
$check('answers survive a refresh', str_contains($page, 'infiltraton'));
$check('the attempt page does not leak the answer key', !str_contains($page, 'percolation') && !str_contains($page, 'ANA-EXPLANATION'));
$ana->post('/quiz/submit.php', ['attempt_id' => $anaFirst]);
$page = $ana->get('/quiz/attempt.php?id=' . $anaFirst);
$check('immediate feedback shows the score and what was wrong', str_contains($page, '67%') && str_contains($page, 'Incorrect'));
$wanted('correct answers stay hidden while a retry is left', !str_contains($page, 'percolation') && !str_contains($page, 'ANA-EXPLANATION'));
$benFirst = $start($ben);
$answer($ben, $benFirst, $q['teacher'], '0');
$answer($ben, $benFirst, $q['ben1'], 'Infiltration');

$page = $teacher->get($room);
$check('teacher sees live counts', preg_match('#<strong>1</strong><span>In progress#', $page) === 1);
$results = '/results.php?room=' . $slug;
$page = $teacher->get($results);
$wanted('teacher sees who is working and how far they are', str_contains($page, 'Test Student 2') && str_contains($page, '2 of 6'));
$wanted('teacher sees who has not started', str_contains($page, 'Test Student 3'));
$wanted('teacher progress updates without a reload', str_contains($page, 'data-live-results'));
if ($stop === 'live') {
    $finish($slug);
}
$ben->post('/quiz/submit.php', ['attempt_id' => $benFirst]);
$anaSecond = $start($ana);
$check('a student can retry', $anaSecond > 0 && $anaSecond !== $anaFirst);
$ana->post('/quiz/submit.php', ['attempt_id' => $anaSecond]);
$check('retries stop at the limit', $start($ana) === 0);
$page = $ana->get('/quiz/attempt.php?id=' . $anaFirst);
$check('correct answers and explanations show after the last attempt', str_contains($page, 'percolation') && str_contains($page, 'ANA-EXPLANATION'));
$wanted('feedback after the quiz credits who wrote each question', str_contains($page, 'Written by Test Student 2'));

// ---- 5. Results ----
echo "\n5. Teacher marks and follows up\n";
$teacher->post('/rooms/lifecycle.php', ['room_slug' => $slug, 'action' => 'close']);
$check('students cannot start after closing', $start($cai) === 0);
$page = $teacher->get($results);
$check('best score is kept, not the latest', preg_match('#Test Student 1.*?4 / 6#s', $page) === 1);
$check('item analysis is shown', str_contains($page, '% correct'));
$wanted('teacher sees what each student contributed', preg_match('/\d+ written, \d+ approved, 1 rewritten/', $page) === 1);
$check('print button works under the site\'s security policy', !str_contains($page, 'onclick='));
$wanted('teacher can sort the results', str_contains($page, 'sort='));
$wanted('teacher sees what students typed for each short answer', str_contains($page, 'infiltraton'));
preg_match('/student=(\d+)"[^>]*>Test Student 1/', $page, $m);
$anaId = (int) ($m[1] ?? 0);
$teacher->post('/results/override.php', ['room_slug' => $slug, 'attempt_id' => $anaFirst, 'question_id' => $q['ben1'], 'points' => '1', 'note' => 'Spelling only']);
$wanted('teacher can override a mark', preg_match('#Test Student 1.*?5 / 6#s', $teacher->get($results)) === 1);
$wanted('the student sees the changed mark', str_contains($ana->get('/quiz/attempt.php?id=' . $anaFirst), '83%'));
preg_match('/name="revision_id" value="(\d+)"/', $page, $m);
$revision = (int) ($m[1] ?? 0);
$teacher->post('/results/reset.php', ['room_slug' => $slug, 'revision_id' => $revision, 'user_id' => $anaId]);
$check('teacher can reset one student', !str_contains(explode('Item analysis', $teacher->get($results))[0], 'Test Student 1</a>'));
$teacher->post('/rooms/lifecycle.php', ['room_slug' => $slug, 'action' => 'open']);
$wanted('a closed quiz can go live again without a new version', $start($ana) > 0);
$teacher->post('/rooms/lifecycle.php', ['room_slug' => $slug, 'action' => 'reopen']);
$check('teacher can return to editing', str_contains($teacher->get($room), 'Activate quiz'));
$wanted('students can still reach past attempts while the next version is edited', str_contains($ben->get($room), '/quiz/attempt.php?id=' . $benFirst));

// ---- 6. Timer ----
if (isset($options['slow'])) {
    echo "\n6. Time runs out (waiting about 75 seconds)\n";
    $main = $slug;
    $slug .= '-timed';
    $room = '/q/' . $slug;
    $newQuiz('Timed quiz', $slug);
    $id = $write($ana, ['room_slug' => $slug, 'type' => 'short_text', 'prompt_html' => '<p>Name a gas.</p>', 'accepted_answers' => 'steam']);
    $teacher->post('/questions/moderate.php', ['room_slug' => $slug, 'question_id' => $id, 'status' => 'approved']);
    $teacher->post('/rooms/settings.php', ['room_slug' => $slug, 'name' => 'Timed quiz', 'slug' => $slug, 'duration_minutes' => 1, 'min_approved' => 1] + $settings);
    $teacher->post('/rooms/lifecycle.php', ['room_slug' => $slug, 'action' => 'activate']);
    $typed = $start($ana);
    $check('timed quiz starts', $id > 0 && $typed > 0);
    $gone = $start($ben);
    sleep(62);
    // The page submits by itself at 0:00, carrying whatever is still in a text box.
    $ana->post('/quiz/submit.php', ['attempt_id' => $typed, 'answer' => [$id => 'steam']]);
    $check('text typed as time runs out is still marked', str_contains($ana->get('/quiz/attempt.php?id=' . $typed), '100%'));
    sleep(10); // past the grace period for late saves
    $check('a student who walked away is not "in progress" forever', $gone > 0 && preg_match('#<strong>0</strong><span>In progress#', $teacher->get($room)) === 1);
    $slug = $main;
}

$finish($slug);
