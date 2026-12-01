CREATE TABLE IF NOT EXISTS tbl_2_m15_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 buque_id INTEGER NOT NULL REFERENCES tbl_2_buques(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m15_config (id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS rel_2_m15_entidad (
 id INTEGER PRIMARY KEY,m15_id INTEGER NOT NULL REFERENCES tbl_2_m15_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m15_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m15_buque ON tbl_2_m15_base(buque_id);
CREATE INDEX IF NOT EXISTS idx_m15_usuario ON rel_2_m15_entidad(usuario_id);
CREATE INDEX IF NOT EXISTS idx_m15_visita ON tbl_2_m15_base(json_extract(datos_json,'$.visita_id'));
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m15','Programado',1),('m15','Realizado',2),('m15','Cancelado',3);
INSERT OR IGNORE INTO tbl_2_m15_config(parametro,valor) VALUES ('remolcadores_por_eslora','[{"hasta":150,"n":1},{"hasta":250,"n":2},{"hasta":9999,"n":3}]');
