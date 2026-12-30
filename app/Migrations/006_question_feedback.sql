-- One current teacher note per question. A draft that still has a note is a rewrite awaiting review.
ALTER TABLE questions ADD COLUMN feedback_text TEXT NOT NULL DEFAULT '';
ALTER TABLE questions ADD COLUMN feedback_at TEXT;
