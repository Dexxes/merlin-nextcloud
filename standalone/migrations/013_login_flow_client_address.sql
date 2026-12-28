-- Nur Standalone.
-- Login Flow v2: IP, von der der Flow gestartet wurde, damit die Anmeldeseite
-- sie zeigt. Die Zeile lebt höchstens so lange wie der Flow (10 Minuten,
-- aufgeräumt beim nächsten Start oder im täglichen Lauf).
ALTER TABLE login_flow_tokens ADD COLUMN client_address TEXT;
