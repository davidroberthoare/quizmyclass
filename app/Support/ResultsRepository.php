<?php

declare(strict_types=1);

namespace QuizMyClass\Support;

use PDO;
use RuntimeException;

/** Teacher-facing reads over submitted attempts. The quiz owner's own attempts are excluded from statistics. */
final class ResultsRepository
{
    public const FEEDBACK_ITEMS = ['score', 'correctness', 'correct_answers', 'explanations'];

    public function __construct(private readonly PDO $database)
    {
    }

    /** @return list<array<string, mixed>> */
    public function revisions(int $roomId): array
    {
        $statement = $this->database->prepare(
            'SELECT r.id, r.revision_number, r.created_at, ' .
            "(SELECT COUNT(*) FROM quiz_attempts a WHERE a.revision_id = r.id AND a.status != 'in_progress') AS attempts " .
            'FROM quiz_revisions r WHERE r.room_id = :id ORDER BY r.revision_number DESC'
        );
        $statement->execute(['id' => $roomId]);
        return $statement->fetchAll();
    }

    /**
     * One row per student: attempt count, best attempt, latest activity.
     *
     * @return list<array<string, mixed>>
     */
    public function students(int $revisionId, int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT u.id AS user_id, u.display_name, u.email, ' .
            'COUNT(a.id) AS attempts, MAX(a.score) AS best_score, MAX(a.max_score) AS max_score, ' .
            'MAX(a.submitted_at) AS last_at ' .
            'FROM quiz_attempts a JOIN users u ON u.id = a.user_id ' .
            "WHERE a.revision_id = :rev AND a.status != 'in_progress' AND a.user_id != :owner " .
            'GROUP BY u.id ORDER BY u.display_name COLLATE NOCASE'
        );
        $statement->execute(['rev' => $revisionId, 'owner' => $ownerId]);
        return $statement->fetchAll();
    }

    /**
     * Everyone the teacher should see for a version: submitted, still working and, for the latest
     * version ($wholeClass), students who have not started.
     *
     * @return list<array<string, mixed>>
     */
    public function classList(int $roomId, int $revisionId, int $ownerId, bool $wholeClass): array
    {
        $roster = $wholeClass
            ? "u.id IN (SELECT user_id FROM room_memberships WHERE room_id = :room AND role = 'student') OR "
            : '';
        $statement = $this->database->prepare(
            'SELECT u.id AS user_id, u.display_name, u.email FROM users u WHERE u.id != :owner AND (' . $roster .
            'u.id IN (SELECT user_id FROM quiz_attempts WHERE revision_id = :rev)) ' .
            'ORDER BY u.display_name COLLATE NOCASE, u.id'
        );
        $statement->execute(['owner' => $ownerId, 'rev' => $revisionId] + ($wholeClass ? ['room' => $roomId] : []));
        $finished = array_column($this->students($revisionId, $ownerId), null, 'user_id');
        $open = $this->database->prepare(
            'SELECT a.user_id, a.deadline_at, ' .
            '(SELECT COUNT(*) FROM quiz_answers x WHERE x.attempt_id = a.id) AS answered ' .
            "FROM quiz_attempts a WHERE a.revision_id = :rev AND a.status = 'in_progress'"
        );
        $open->execute(['rev' => $revisionId]);
        $working = array_column($open->fetchAll(), null, 'user_id');

        $written = $this->contributions($roomId);
        $list = [];
        foreach ($statement->fetchAll() as $person) {
            $id = (int) $person['user_id'];
            $done = $finished[$id] ?? null;
            $list[] = $person + [
                'attempts' => (int) ($done['attempts'] ?? 0),
                'best_score' => $done['best_score'] ?? null,
                'max_score' => $done['max_score'] ?? null,
                'last_at' => $done['last_at'] ?? null,
                'state' => isset($working[$id]) ? 'working' : ($done === null ? 'not_started' : 'finished'),
                'answered' => isset($working[$id]) ? (int) $working[$id]['answered'] : null,
                'deadline_at' => $working[$id]['deadline_at'] ?? null,
            ] + ($written[$id] ?? ['written' => 0, 'approved' => 0, 'rewritten' => 0]);
        }
        return $list;
    }

    /**
     * What each person added to the quiz. "Rewritten" means they changed a question after being asked to.
     *
     * @return array<int, array{written: int, approved: int, rewritten: int}>
     */
    private function contributions(int $roomId): array
    {
        $statement = $this->database->prepare(
            'SELECT q.author_id, COUNT(*) AS written, ' .
            "SUM(q.status = 'approved') AS approved, " .
            'SUM(EXISTS (SELECT 1 FROM audit_events r JOIN audit_events u ON u.room_id = r.room_id AND u.id > r.id ' .
            "WHERE r.room_id = q.room_id AND r.action = 'question.rejected' AND u.action = 'question.updated' " .
            "AND u.actor_user_id = q.author_id AND json_extract(r.details_json, '$.question_id') = q.id " .
            "AND json_extract(u.details_json, '$.question_id') = q.id)) AS rewritten " .
            'FROM questions q WHERE q.room_id = :room GROUP BY q.author_id'
        );
        $statement->execute(['room' => $roomId]);
        $result = [];
        foreach ($statement->fetchAll() as $row) {
            $result[(int) $row['author_id']] = [
                'written' => (int) $row['written'],
                'approved' => (int) $row['approved'],
                'rewritten' => (int) $row['rewritten'],
            ];
        }
        return $result;
    }

    /**
     * @return array{students: int, attempts: int, in_progress: int, average_best: float|null, highest: float|null, lowest: float|null}
     */
    public function summary(int $revisionId, int $ownerId): array
    {
        $students = $this->students($revisionId, $ownerId);
        $percentages = [];
        $attempts = 0;
        foreach ($students as $student) {
            $attempts += (int) $student['attempts'];
            if ((float) $student['max_score'] > 0) {
                $percentages[] = 100 * (float) $student['best_score'] / (float) $student['max_score'];
            }
        }
        $progress = $this->database->prepare(
            "SELECT COUNT(*) FROM quiz_attempts WHERE revision_id = :rev AND status = 'in_progress' AND user_id != :owner"
        );
        $progress->execute(['rev' => $revisionId, 'owner' => $ownerId]);
        return [
            'students' => count($students),
            'attempts' => $attempts,
            'in_progress' => (int) $progress->fetchColumn(),
            'average_best' => $percentages === [] ? null : array_sum($percentages) / count($percentages),
            'highest' => $percentages === [] ? null : max($percentages),
            'lowest' => $percentages === [] ? null : min($percentages),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function attemptsForStudent(int $revisionId, int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT * FROM quiz_attempts WHERE revision_id = :rev AND user_id = :user ORDER BY attempt_number'
        );
        $statement->execute(['rev' => $revisionId, 'user' => $userId]);
        return $statement->fetchAll();
    }

    /**
     * Per-question statistics over all submitted attempts, plus how often each choice was picked.
     *
     * @param list<array<string, mixed>> $questions snapshot questions
     * @return list<array<string, mixed>>
     */
    public function itemAnalysis(int $revisionId, int $ownerId, array $questions): array
    {
        $statement = $this->database->prepare(
            'SELECT x.question_id, x.answer_json, x.is_correct, x.override_points FROM quiz_answers x ' .
            'JOIN quiz_attempts a ON a.id = x.attempt_id ' .
            "WHERE a.revision_id = :rev AND a.status != 'in_progress' AND a.user_id != :owner"
        );
        $statement->execute(['rev' => $revisionId, 'owner' => $ownerId]);
        $byQuestion = [];
        foreach ($statement->fetchAll() as $row) {
            $byQuestion[(int) $row['question_id']][] = $row;
        }
        $total = $this->database->prepare(
            "SELECT COUNT(*) FROM quiz_attempts WHERE revision_id = :rev AND status != 'in_progress' AND user_id != :owner"
        );
        $total->execute(['rev' => $revisionId, 'owner' => $ownerId]);
        $attemptCount = (int) $total->fetchColumn();

        $analysis = [];
        foreach ($questions as $position => $question) {
            $rows = $byQuestion[(int) $question['id']] ?? [];
            $isCorrect = static fn (array $r): bool => self::counts($r, $question);
            $correct = count(array_filter($rows, $isCorrect));
            $typed = in_array($question['type'], ['short_text', 'numeric'], true) ? self::typed($rows, $question) : [];
            $picks = array_fill(0, count($question['choices'] ?? []), 0);
            foreach ($rows as $row) {
                $value = json_decode((string) $row['answer_json'], true);
                foreach (is_array($value) ? $value : [$value] as $pick) {
                    if (is_int($pick) && isset($picks[$pick])) {
                        $picks[$pick]++;
                    }
                }
            }
            $analysis[] = [
                'number' => $position + 1,
                'question' => $question,
                'attempts' => $attemptCount,
                'answered' => count(array_filter($rows, static fn (array $r): bool => $r['answer_json'] !== 'null')),
                'typed' => $typed,
                'correct' => $correct,
                'percent_correct' => $attemptCount > 0 ? 100 * $correct / $attemptCount : null,
                'picks' => $picks,
            ];
        }
        return $analysis;
    }

    /** Did this answer earn full marks, after any teacher override? */
    private static function counts(array $row, array $question): bool
    {
        return $row['override_points'] !== null
            ? (float) $row['override_points'] >= (float) $question['points'] - 1e-9
            : (int) $row['is_correct'] === 1;
    }

    /**
     * What students typed, grouped ignoring case and spacing, most common first.
     *
     * @return list<array{answer: string, count: int, correct: int}>
     */
    private static function typed(array $rows, array $question): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $value = json_decode((string) $row['answer_json'], true);
            if ($value === null) {
                continue;
            }
            $text = Grader::describeResponse($question, $value);
            $key = Grader::fold($text);
            $groups[$key] ??= ['answer' => $text, 'count' => 0, 'correct' => 0];
            $groups[$key]['count']++;
            $groups[$key]['correct'] += self::counts($row, $question) ? 1 : 0;
        }
        usort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        return $groups;
    }

    /**
     * Set (or with null points, undo) the teacher's mark for one answer of a submitted attempt.
     *
     * @return array<string, mixed> the attempt
     */
    public function override(int $roomId, int $actorId, int $attemptId, int $questionId, ?float $points, string $note): array
    {
        $this->assertOwner($roomId, $actorId);
        $statement = $this->database->prepare('SELECT * FROM quiz_attempts WHERE id = :id AND room_id = :room');
        $statement->execute(['id' => $attemptId, 'room' => $roomId]);
        $attempt = $statement->fetch();
        if (!is_array($attempt) || $attempt['status'] === 'in_progress') {
            throw new RuntimeException('Only a submitted attempt can be marked.');
        }
        $question = $this->revisionQuestion((int) $attempt['revision_id'], $roomId, $questionId);
        if ($points !== null && ($points < 0 || $points > (float) $question['points'])) {
            throw new RuntimeException('Points must be between 0 and ' . (float) $question['points'] . '.');
        }
        $note = trim($note);
        if (mb_strlen($note) > 500) {
            throw new RuntimeException('Keep the note under 500 characters.');
        }
        Database::transactional($this->database, function () use ($attemptId, $questionId, $points, $note, $actorId, $roomId): void {
            $this->writeOverride($attemptId, $questionId, $points, $note);
            $this->rescore($attemptId);
            $this->audit($actorId, $roomId, 'results.override', [
                'attempt_id' => $attemptId, 'question_id' => $questionId, 'points' => $points,
            ]);
        });
        return $attempt;
    }

    /** Give full marks to every submitted answer in a version that matches what one student typed. */
    public function acceptAnswer(int $roomId, int $actorId, int $revisionId, int $questionId, string $answer): int
    {
        $this->assertOwner($roomId, $actorId);
        $question = $this->revisionQuestion($revisionId, $roomId, $questionId);
        if (!in_array($question['type'], ['short_text', 'numeric'], true)) {
            throw new RuntimeException('Only typed answers can be accepted this way.');
        }
        $statement = $this->database->prepare(
            'SELECT x.attempt_id, x.answer_json, x.is_correct, x.override_points FROM quiz_answers x ' .
            'JOIN quiz_attempts a ON a.id = x.attempt_id ' .
            "WHERE a.revision_id = :rev AND x.question_id = :q AND a.status != 'in_progress'"
        );
        $statement->execute(['rev' => $revisionId, 'q' => $questionId]);
        $wanted = Grader::fold($answer);
        $matches = array_filter($statement->fetchAll(), static function (array $row) use ($question, $wanted): bool {
            $value = json_decode((string) $row['answer_json'], true);
            return $value !== null && Grader::fold(Grader::describeResponse($question, $value)) === $wanted
                && !self::counts($row, $question);
        });
        Database::transactional($this->database, function () use ($matches, $question, $questionId, $actorId, $roomId, $revisionId): void {
            foreach ($matches as $row) {
                $this->writeOverride((int) $row['attempt_id'], $questionId, (float) $question['points'], 'Answer accepted by your teacher.');
                $this->rescore((int) $row['attempt_id']);
            }
            $this->audit($actorId, $roomId, 'results.accept_answer', [
                'revision_id' => $revisionId, 'question_id' => $questionId, 'answers' => count($matches),
            ]);
        });
        return count($matches);
    }

    /** Let one student take the quiz once more, keeping their history. */
    public function allowAttempt(int $roomId, int $actorId, int $revisionId, int $userId): void
    {
        $this->assertOwner($roomId, $actorId);
        $check = $this->database->prepare(
            'SELECT COUNT(*) FROM quiz_attempts WHERE revision_id = :rev AND room_id = :room AND user_id = :user'
        );
        $check->execute(['rev' => $revisionId, 'room' => $roomId, 'user' => $userId]);
        if ((int) $check->fetchColumn() === 0) {
            throw new RuntimeException('That student has not attempted this version.');
        }
        Database::transactional($this->database, function () use ($roomId, $actorId, $revisionId, $userId): void {
            $this->database->prepare(
                'INSERT INTO quiz_extra_attempts (revision_id, user_id, extra) VALUES (:rev, :user, 1) ' .
                'ON CONFLICT(revision_id, user_id) DO UPDATE SET extra = extra + 1'
            )->execute(['rev' => $revisionId, 'user' => $userId]);
            $this->audit($actorId, $roomId, 'results.extra_attempt', ['revision_id' => $revisionId, 'user_id' => $userId]);
        });
    }

    /**
     * Can nobody take the quiz any more? Judged by the version students get now: older versions can
     * share questions with it, so their own timing says nothing.
     */
    public function quizIsOver(int $roomId): bool
    {
        $statement = $this->database->prepare(
            'SELECT q.state, r.settings_json FROM rooms q JOIN quiz_revisions r ON r.room_id = q.id ' .
            'WHERE q.id = :room ORDER BY r.revision_number DESC LIMIT 1'
        );
        $statement->execute(['room' => $roomId]);
        $live = $statement->fetch();
        return is_array($live) && QuizSettings::isOver(
            QuizRepository::revisionSettings($live),
            (string) $live['state'],
            QuizRepository::now(),
        );
    }

    /**
     * What has been released on top of this version's settings. Releases are paused while the quiz can
     * be taken again, so they never help a retry.
     *
     * @return array<string, bool>
     */
    public function releasedFeedback(int $revisionId): array
    {
        $statement = $this->database->prepare('SELECT * FROM quiz_feedback_releases WHERE revision_id = :rev');
        $statement->execute(['rev' => $revisionId]);
        $row = $statement->fetch();
        if (is_array($row)) {
            $room = $this->database->prepare('SELECT room_id FROM quiz_revisions WHERE id = :rev');
            $room->execute(['rev' => $revisionId]);
            $row = $this->quizIsOver((int) $room->fetchColumn()) ? $row : false;
        }
        $released = [];
        foreach (self::FEEDBACK_ITEMS as $item) {
            $released[$item] = is_array($row) && !empty($row[$item]);
        }
        return $released;
    }

    /**
     * Set what students may see for a finished quiz, beyond what its settings already show.
     * Items left out are hidden again.
     *
     * @param list<string> $items
     */
    public function releaseFeedback(int $roomId, int $actorId, int $revisionId, array $items): void
    {
        $this->assertOwner($roomId, $actorId);
        $statement = $this->database->prepare('SELECT 1 FROM quiz_revisions WHERE id = :rev AND room_id = :room');
        $statement->execute(['rev' => $revisionId, 'room' => $roomId]);
        if ($statement->fetchColumn() === false) {
            throw new RuntimeException('Quiz version not found.');
        }
        if (!$this->quizIsOver($roomId)) {
            throw new RuntimeException('Close the quiz before releasing more feedback.');
        }
        $values = [];
        foreach (self::FEEDBACK_ITEMS as $item) {
            $values[$item] = in_array($item, $items, true) ? 1 : 0;
        }
        Database::transactional($this->database, function () use ($roomId, $actorId, $revisionId, $values): void {
            $this->database->prepare(
                'INSERT INTO quiz_feedback_releases (revision_id, score, correctness, correct_answers, explanations) ' .
                'VALUES (:rev, :score, :correctness, :correct_answers, :explanations) ' .
                'ON CONFLICT(revision_id) DO UPDATE SET score = excluded.score, correctness = excluded.correctness, ' .
                'correct_answers = excluded.correct_answers, explanations = excluded.explanations, ' .
                'released_at = CURRENT_TIMESTAMP'
            )->execute(['rev' => $revisionId] + $values);
            $this->audit($actorId, $roomId, 'results.feedback_released', ['revision_id' => $revisionId] + $values);
        });
    }

    private function writeOverride(int $attemptId, int $questionId, ?float $points, string $note): void
    {
        if ($points === null) {
            $this->database->prepare(
                "UPDATE quiz_answers SET override_points = NULL, override_note = '', overridden_at = NULL " .
                'WHERE attempt_id = :a AND question_id = :q'
            )->execute(['a' => $attemptId, 'q' => $questionId]);
            // A row that only existed to hold the mark for a blank answer goes away again.
            $this->database->prepare(
                "DELETE FROM quiz_answers WHERE attempt_id = :a AND question_id = :q AND answer_json = 'null'"
            )->execute(['a' => $attemptId, 'q' => $questionId]);
            return;
        }
        $this->database->prepare(
            'INSERT INTO quiz_answers (attempt_id, question_id, answer_json, is_correct, points_awarded, updated_at, ' .
            "override_points, override_note, overridden_at) VALUES (:a, :q, 'null', 0, 0, :now, :points, :note, :now) " .
            'ON CONFLICT(attempt_id, question_id) DO UPDATE SET override_points = :points, override_note = :note, overridden_at = :now'
        )->execute(['a' => $attemptId, 'q' => $questionId, 'points' => $points, 'note' => $note, 'now' => QuizRepository::now()]);
    }

    private function rescore(int $attemptId): void
    {
        $this->database->prepare(
            'UPDATE quiz_attempts SET score = (SELECT COALESCE(SUM(COALESCE(override_points, points_awarded, 0)), 0) ' .
            'FROM quiz_answers WHERE attempt_id = :id) WHERE id = :id'
        )->execute(['id' => $attemptId]);
    }

    /** @return array<string, mixed> a question from a version of this quiz */
    private function revisionQuestion(int $revisionId, int $roomId, int $questionId): array
    {
        $statement = $this->database->prepare('SELECT * FROM quiz_revisions WHERE id = :id AND room_id = :room');
        $statement->execute(['id' => $revisionId, 'room' => $roomId]);
        $revision = $statement->fetch();
        foreach (is_array($revision) ? QuizRepository::revisionQuestions($revision) : [] as $question) {
            if ((int) $question['id'] === $questionId) {
                return $question;
            }
        }
        throw new RuntimeException('That question is not part of this quiz.');
    }

    private function assertOwner(int $roomId, int $actorId): void
    {
        $statement = $this->database->prepare('SELECT owner_id FROM rooms WHERE id = :id');
        $statement->execute(['id' => $roomId]);
        if ((int) $statement->fetchColumn() !== $actorId) {
            throw new RuntimeException('Only the quiz owner may change results.');
        }
    }

    /** @param array<string, mixed> $details */
    private function audit(int $actorId, int $roomId, string $action, array $details): void
    {
        $this->database->prepare(
            'INSERT INTO audit_events (actor_user_id, room_id, action, created_at, details_json) ' .
            'VALUES (:actor, :room, :action, :now, :details)'
        )->execute([
            'actor' => $actorId,
            'room' => $roomId,
            'action' => $action,
            'now' => QuizRepository::now(),
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }

    /** Remove a student's attempts for a revision (null user = everyone). Audited. */
    public function reset(int $roomId, int $revisionId, int $actorId, ?int $userId): int
    {
        $room = $this->database->prepare('SELECT owner_id FROM rooms WHERE id = :id');
        $room->execute(['id' => $roomId]);
        if ((int) $room->fetchColumn() !== $actorId) {
            throw new RuntimeException('Only the quiz owner may reset results.');
        }
        $deleted = 0;
        Database::transactional($this->database, function () use ($roomId, $revisionId, $actorId, $userId, &$deleted): void {
            $sql = 'DELETE FROM quiz_attempts WHERE revision_id = :rev AND room_id = :room'
                . ($userId === null ? '' : ' AND user_id = :user');
            $params = ['rev' => $revisionId, 'room' => $roomId] + ($userId === null ? [] : ['user' => $userId]);
            $statement = $this->database->prepare($sql);
            $statement->execute($params);
            $deleted = $statement->rowCount();
            $this->database->prepare(
                'DELETE FROM quiz_extra_attempts WHERE revision_id = :rev' . ($userId === null ? '' : ' AND user_id = :user')
                . ' AND revision_id IN (SELECT id FROM quiz_revisions WHERE room_id = :room)'
            )->execute($params);
            $this->database->prepare(
                'INSERT INTO audit_events (actor_user_id, room_id, action, created_at, details_json) ' .
                'VALUES (:actor, :room, :action, :now, :details)'
            )->execute([
                'actor' => $actorId,
                'room' => $roomId,
                'action' => $userId === null ? 'results.reset_all' : 'results.reset_student',
                'now' => QuizRepository::now(),
                'details' => json_encode(['revision_id' => $revisionId, 'attempts_deleted' => $deleted], JSON_THROW_ON_ERROR),
            ]);
        });
        return $deleted;
    }
}
