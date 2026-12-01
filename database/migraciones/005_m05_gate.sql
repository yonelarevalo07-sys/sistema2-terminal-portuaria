CREATE TABLE IF NOT EXISTS tbl_2_m5_base (
    id INTEGER PRIMARY KEY,codigo TEXT NOT NULL UNIQUE,descripcion TEXT NOT NULL,
    estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),created_at TEXT NOT NULL DEFAULT (datetime('now')),
    contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),datos_json TEXT NOT NULL CHECK(json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m5_config (
    id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1 CHECK(version>=1)
);
CREATE TABLE IF NOT EXISTS rel_2_m5_entidad (
    id INTEGER PRIMARY KEY,m5_id INTEGER NOT NULL REFERENCES tbl_2_m5_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
    fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m5_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m5_contenedor ON tbl_2_m5_base(contenedor_id,id);
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m05','Registrado',1),('m05','Anulado',2);
INSERT OR IGNORE INTO tbl_2_m5_config(parametro,valor,version) VALUES ('hora_apertura','06:00',1),('hora_cierre','22:00',1);
