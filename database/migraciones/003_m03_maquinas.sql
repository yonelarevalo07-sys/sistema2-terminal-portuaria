CREATE TABLE IF NOT EXISTS tbl_2_m3_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m3_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m3_entidad (
 id INTEGER PRIMARY KEY,m3_id INTEGER NOT NULL REFERENCES tbl_2_m3_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m3_id,usuario_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_m3_tipo_numero ON tbl_2_m3_base(json_extract(datos_json,'$.tipo'),CAST(json_extract(datos_json,'$.numero') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m3_usuario ON rel_2_m3_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m03','Operativa',1),('m03','En mantenimiento',2),('m03','Fuera de servicio',3);
INSERT OR IGNORE INTO tbl_2_m3_config(parametro,valor) VALUES ('velocidad_max_agv_kmh','20');
