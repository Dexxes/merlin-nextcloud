-- Nutzer-IDs nie wieder vergeben: users.id ist INTEGER PRIMARY KEY ohne
-- AUTOINCREMENT, SQLite gäbe die ID eines gelöschten Kontos mit der höchsten
-- ID sonst erneut aus (samt dessen Browser-Sitzungen und Resten im
-- Datenverzeichnis). Die Zähltabelle vergibt die IDs (Db\UserRepository);
-- ein Umbau von users würde die Fremdschlüssel der Konto-Tabellen auslösen.
CREATE TABLE user_ids (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL);
-- Startwert: höchste bisher sichtbare ID, auch aus Resten gelöschter Konten.
INSERT INTO user_ids (id)
SELECT MAX(x) FROM (
    SELECT id AS x FROM users
    UNION ALL SELECT CAST(user_id AS INTEGER) FROM stored_files
    UNION ALL SELECT CAST(user_id AS INTEGER) FROM merlin_articles
) HAVING MAX(x) > 0;
