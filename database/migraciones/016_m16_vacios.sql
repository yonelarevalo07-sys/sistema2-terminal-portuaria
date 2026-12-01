CREATE TABLE IF NOT EXISTS tbl_2_m16_base (
 id INTEGER PRIMARY KEY, codigo TEXT NOT NULL UNIQUE, descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id), created_at TEXT NOT NULL DEFAULT (datetime('now')),
 contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id), datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m16_config (
 id INTEGER PRIMARY KEY, parametro TEXT NOT NULL UNIQUE, valor TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m16_entidad (
 id INTEGER PRIMARY KEY, m16_id INTEGER NOT NULL REFERENCES tbl_2_m16_base(id),
 usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id), fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),
 estado TEXT NOT NULL DEFAULT 'Activo', UNIQUE(m16_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m16_contenedor ON tbl_2_m16_base(contenedor_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m16','En stock',1),('m16','Entregado',2);
INSERT OR IGNORE INTO tbl_2_m16_config(parametro,valor) VALUES ('stock_minimo_por_naviera','10');
