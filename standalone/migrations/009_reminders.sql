-- Artikel-Erinnerungen, wie Version1000Date20240101000039 der Nextcloud-App.
-- Zeitpunkte als Unix-Sekunden.
CREATE TABLE merlin_reminders (
    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    article_id INTEGER NOT NULL,
    remind_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL
);
CREATE UNIQUE INDEX merlin_reminder_art_uq ON merlin_reminders (user_id, article_id);
