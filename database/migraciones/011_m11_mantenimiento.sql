CREATE TABLE IF NOT EXISTS tbl_2_m11_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m11_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m11_entidad (
 id INTEGER PRIMARY KEY,m11_id INTEGER NOT NULL REFERENCES tbl_2_m11_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m11_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m11_maquina ON tbl_2_m11_base(CAST(json_extract(datos_json,'$.maquina_id') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m11_usuario ON rel_2_m11_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m11','Abierta',1),('m11','En curso',2),('m11','Cerrada',3);
INSERT OR IGNORE INTO tbl_2_m11_config(parametro,valor) VALUES ('horas_entre_mantenimientos','250');
