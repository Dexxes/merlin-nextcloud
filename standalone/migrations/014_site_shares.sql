-- Freigaben von Paywall-Logins an andere Konten (Nextcloud: Migration 000042).
CREATE TABLE merlin_site_shares (
    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
    owner_user_id VARCHAR(64) NOT NULL,
    domain VARCHAR(255) NOT NULL,
    recipient_user_id VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL
);
CREATE UNIQUE INDEX merlin_site_shr_uidx ON merlin_site_shares (owner_user_id, domain, recipient_user_id);
CREATE INDEX merlin_site_shr_rcpt ON merlin_site_shares (recipient_user_id);
