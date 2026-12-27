-- Kennung der sendenden Instanz an einer angenommenen Meldung, wie
-- Version1000Date20240101000041 der Nextcloud-App.
ALTER TABLE merlin_reports ADD COLUMN instance VARCHAR(36);
