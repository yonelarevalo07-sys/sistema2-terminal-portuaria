CREATE TABLE IF NOT EXISTS tbl_2_m7_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m7_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m7_entidad (
 id INTEGER PRIMARY KEY,m7_id INTEGER NOT NULL REFERENCES tbl_2_m7_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m7_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m7_contenedor ON tbl_2_m7_base(contenedor_id);
CREATE INDEX IF NOT EXISTS idx_m7_usuario ON rel_2_m7_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m07','Declarado',1),('m07','Ubicado',2),('m07','Retirado',3);
INSERT OR IGNORE INTO tbl_2_m7_config(parametro,valor) VALUES ('clases_incompatibles','[[1,3],[1,5],[3,5],[4,5]]');
