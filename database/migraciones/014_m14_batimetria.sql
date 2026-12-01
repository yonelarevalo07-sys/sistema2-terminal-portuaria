CREATE TABLE IF NOT EXISTS tbl_2_m14_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m14_config (id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS rel_2_m14_entidad (
 id INTEGER PRIMARY KEY,m14_id INTEGER NOT NULL REFERENCES tbl_2_m14_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m14_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m14_usuario ON rel_2_m14_entidad(usuario_id);
CREATE INDEX IF NOT EXISTS idx_m14_punto ON tbl_2_m14_base(json_extract(datos_json,'$.muelle'),json_extract(datos_json,'$.punto'));
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m14','Vigente',1),('m14','Reemplazada',2);
INSERT OR IGNORE INTO tbl_2_m14_config(parametro,valor) VALUES ('margen_seguridad_m','0.5');
