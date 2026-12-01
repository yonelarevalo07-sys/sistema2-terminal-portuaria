CREATE TABLE IF NOT EXISTS tbl_2_m17_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m17_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m17_entidad (
 id INTEGER PRIMARY KEY,m17_id INTEGER NOT NULL REFERENCES tbl_2_m17_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m17_id,usuario_id)
);
CREATE TABLE IF NOT EXISTS tbl_2_m17_pdf_log (
 id INTEGER PRIMARY KEY,reporte_id INTEGER NOT NULL UNIQUE REFERENCES tbl_2_m17_base(id),nombre_archivo TEXT NOT NULL UNIQUE,
 hash_sha256 TEXT NOT NULL CHECK(length(hash_sha256)=64),firma_hmac TEXT NOT NULL CHECK(length(firma_hmac)=64),
 usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_m17_usuario ON rel_2_m17_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m17','Generado',1);
INSERT OR IGNORE INTO tbl_2_m17_config(parametro,valor) VALUES ('max_filas','200');
