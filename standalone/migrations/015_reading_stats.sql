-- Lesestatistik, wie Nextcloud-Migration Version1000Date20240101000043.

CREATE TABLE merlin_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    article_id BIGINT NOT NULL,
    type VARCHAR(16) NOT NULL,
    occurred_at DATETIME NOT NULL,
    tz_offset INTEGER,
    client VARCHAR(16),
    client_key VARCHAR(64),
    domain VARCHAR(255),
    media_type VARCHAR(16),
    words_min INTEGER,
    paywalled SMALLINT NOT NULL DEFAULT 0,
    duration_s INTEGER,
    progress DOUBLE PRECISION,
    lat DOUBLE PRECISION,
    lon DOUBLE PRECISION,
    accuracy INTEGER
);
CREATE UNIQUE INDEX merlin_ev_key_uq ON merlin_events (user_id, client_key);
CREATE INDEX merlin_ev_user_art_idx ON merlin_events (user_id, article_id);
CREATE INDEX merlin_ev_user_time_idx ON merlin_events (user_id, occurred_at);

CREATE TABLE merlin_places (
    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    name VARCHAR(64) NOT NULL,
    lat DOUBLE PRECISION NOT NULL,
    lon DOUBLE PRECISION NOT NULL,
    radius_m INTEGER NOT NULL DEFAULT 150
);
CREATE INDEX merlin_places_user_idx ON merlin_places (user_id);

