-- Jenis dokumen menjadi data (tabel document_types), bukan constraint CHECK, dan
-- kolom `code_6digit` (sebenarnya 6 karakter hex) diganti nama menjadi
-- `verification_code`. Kontrak API v1 tetap mengirim `code_6digit` sebagai alias.

CREATE TABLE IF NOT EXISTS document_types (
    code VARCHAR(20) PRIMARY KEY CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    label VARCHAR(100) NOT NULL,
    uses_sequence SMALLINT NOT NULL DEFAULT 0 CHECK (uses_sequence IN (0, 1)),
    is_active SMALLINT NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

INSERT INTO document_types (code, label, uses_sequence, sort_order) VALUES
    ('dokumen', 'Surat / Sertifikat', 1, 10),
    ('invoice', 'Invoice / Struk', 0, 20)
ON CONFLICT (code) DO NOTHING;

ALTER TABLE dokumen DROP CONSTRAINT IF EXISTS dokumen_jenis_check;
ALTER TABLE dokumen ADD CONSTRAINT dokumen_jenis_fkey FOREIGN KEY (jenis) REFERENCES document_types (code);

ALTER TABLE dokumen RENAME COLUMN code_6digit TO verification_code;
ALTER TABLE dokumen RENAME CONSTRAINT dokumen_code_6digit_key TO dokumen_verification_code_key;
