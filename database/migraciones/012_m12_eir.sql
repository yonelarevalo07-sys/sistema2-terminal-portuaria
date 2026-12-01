CREATE TABLE IF NOT EXISTS tbl_2_m12_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m12_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m12_entidad (
 id INTEGER PRIMARY KEY,m12_id INTEGER NOT NULL REFERENCES tbl_2_m12_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m12_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m12_contenedor ON tbl_2_m12_base(contenedor_id);
CREATE INDEX IF NOT EXISTS idx_m12_usuario ON rel_2_m12_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m12','Abierto',1),('m12','Cerrado',2);
INSERT OR IGNORE INTO tbl_2_m12_config(parametro,valor) VALUES ('tipos_dano','["abolladura","rotura","corrosion","puerta","estructura"]');
