CREATE TABLE IF NOT EXISTS tbl_2_m19_base (
 id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
 estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
 contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m19_config (
 id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS rel_2_m19_entidad (
 id INTEGER PRIMARY KEY,m19_id INTEGER NOT NULL REFERENCES tbl_2_m19_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
 fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m19_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m19_contenedor ON tbl_2_m19_base(contenedor_id);
CREATE INDEX IF NOT EXISTS idx_m19_usuario ON rel_2_m19_entidad(usuario_id);
CREATE UNIQUE INDEX IF NOT EXISTS idx_m19_numero_unico ON tbl_2_m19_base(json_extract(datos_json,'$.numero_precinto'));
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m19','Activo',1),('m19','Retirado',2),('m19','Rechazado',3);
INSERT OR IGNORE INTO tbl_2_m19_config(parametro,valor) VALUES ('clave_hmac_version','1');
