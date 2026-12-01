CREATE TABLE IF NOT EXISTS tbl_2_m10_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),
 naviera_id INTEGER NOT NULL REFERENCES tbl_2_navieras(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m10_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m10_entidad (
 id INTEGER PRIMARY KEY,m10_id INTEGER NOT NULL REFERENCES tbl_2_m10_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m10_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m10_contenedor ON tbl_2_m10_base(contenedor_id);
CREATE INDEX IF NOT EXISTS idx_m10_naviera ON tbl_2_m10_base(naviera_id);
CREATE INDEX IF NOT EXISTS idx_m10_gate ON tbl_2_m10_base(CAST(json_extract(datos_json,'$.gate_entrada_id') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m10_usuario ON rel_2_m10_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m10','Calculado',1),('m10','Facturado',2),('m10','Anulado',3);
INSERT OR IGNORE INTO tbl_2_m10_config(parametro,valor) VALUES ('dias_libres','5'),('tramos','[{"desde":6,"hasta":10,"tarifa_centavos":2500},{"desde":11,"hasta":null,"tarifa_centavos":4000}]');
