-- Wiedergabestand je Player mitten im Artikeltext (JSON), wie
-- Version1000Date20240101000037 der Nextcloud-App.
ALTER TABLE merlin_articles ADD COLUMN inline_media_positions TEXT;
