-- Meldungen fehlerhaft dargestellter Artikel, wie Version1000Date20240101000040
-- der Nextcloud-App. Ohne Melder: Meldungen sind anonym. Zeitpunkte als
-- Unix-Sekunden, unsent = 1: ging nicht als GitHub-Issue raus.
CREATE TABLE merlin_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
    url VARCHAR(2048) NOT NULL,
    note TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    done SMALLINT NOT NULL DEFAULT 0,
    unsent SMALLINT NOT NULL DEFAULT 0
);
