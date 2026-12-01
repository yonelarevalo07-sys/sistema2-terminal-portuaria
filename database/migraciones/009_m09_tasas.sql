CREATE TABLE IF NOT EXISTS tbl_2_m9_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 naviera_id INTEGER NOT NULL REFERENCES tbl_2_navieras(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m9_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m9_entidad (
 id INTEGER PRIMARY KEY,m9_id INTEGER NOT NULL REFERENCES tbl_2_m9_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m9_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m9_naviera ON tbl_2_m9_base(naviera_id);
CREATE INDEX IF NOT EXISTS idx_m9_visita ON tbl_2_m9_base(CAST(json_extract(datos_json,'$.visita_id') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m9_usuario ON rel_2_m9_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m09','Borrador',1),('m09','Emitida',2),('m09','Anulada',3);
INSERT OR IGNORE INTO tbl_2_m9_config(parametro,valor) VALUES ('tarifa_muellaje_centavos_metro_hora','120'),('tarifa_movimiento_contenedor_centavos','8500');
INSERT OR IGNORE INTO tbl_2_m9_config(parametro,valor) VALUES ('tarifa_practicaje_servicio_centavos','45000'),('tarifa_remolcador_hora_centavos','60000');
