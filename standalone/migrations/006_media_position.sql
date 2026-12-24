-- Wiedergabeposition von Audio und Video (Sekunden) und Zeitstempel für
-- Last-Write-Wins, wie Version1000Date20240101000036 der Nextcloud-App.
ALTER TABLE merlin_articles ADD COLUMN media_position DOUBLE PRECISION DEFAULT 0;
ALTER TABLE merlin_articles ADD COLUMN media_updated_at BIGINT DEFAULT 0;
