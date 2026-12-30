-- What a teacher has released to students after closing, on top of the version's own feedback settings.
-- The version's settings stay as they were activated.
CREATE TABLE quiz_feedback_releases
(
    revision_id INTEGER PRIMARY KEY REFERENCES quiz_revisions(id) ON DELETE CASCADE,
    score INTEGER NOT NULL DEFAULT 0 CHECK (score IN (0, 1)),
    correctness INTEGER NOT NULL DEFAULT 0 CHECK (correctness IN (0, 1)),
    correct_answers INTEGER NOT NULL DEFAULT 0 CHECK (correct_answers IN (0, 1)),
    explanations INTEGER NOT NULL DEFAULT 0 CHECK (explanations IN (0, 1)),
    released_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
