CREATE TABLE IF NOT EXISTS tbl_2_m20_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m20_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m20_entidad (
 id INTEGER PRIMARY KEY,m20_id INTEGER NOT NULL REFERENCES tbl_2_m20_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m20_id,usuario_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_m20_referencia ON tbl_2_m20_base(json_extract(datos_json,'$.tipo'),CAST(json_extract(datos_json,'$.referencia_id') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m20_usuario ON rel_2_m20_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m20','Calculada',1),('m20','Recalculada',2);
INSERT OR IGNORE INTO tbl_2_m20_config(parametro,valor) VALUES ('meta_minutos_camion','45'),('meta_horas_buque','24');
