-- A teacher's mark sits beside the automatic one so it can always be undone.
ALTER TABLE quiz_answers ADD COLUMN override_points REAL;
ALTER TABLE quiz_answers ADD COLUMN override_note TEXT NOT NULL DEFAULT '';
ALTER TABLE quiz_answers ADD COLUMN overridden_at TEXT;

-- Attempts granted to one student on top of the quiz's limit.
CREATE TABLE quiz_extra_attempts
(
    revision_id INTEGER NOT NULL REFERENCES quiz_revisions(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    extra INTEGER NOT NULL CHECK (extra > 0),
    PRIMARY KEY (revision_id, user_id)
);
