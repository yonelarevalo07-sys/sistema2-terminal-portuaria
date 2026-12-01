CREATE TABLE IF NOT EXISTS tbl_2_m13_base (
    id INTEGER PRIMARY KEY,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    datos_json TEXT NOT NULL CHECK (json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m13_config (
    id INTEGER PRIMARY KEY,
    parametro TEXT NOT NULL UNIQUE,
    valor TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version >= 1)
);
CREATE TABLE IF NOT EXISTS rel_2_m13_entidad (
    id INTEGER PRIMARY KEY,
    m13_id INTEGER NOT NULL REFERENCES tbl_2_m13_base(id),
    usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
    fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),
    estado TEXT NOT NULL DEFAULT 'Activo',
    UNIQUE (m13_id,usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m13_created ON tbl_2_m13_base(created_at);
CREATE INDEX IF NOT EXISTS idx_m13_estatus ON tbl_2_m13_base(estatus_id);
CREATE INDEX IF NOT EXISTS idx_m13_visita ON tbl_2_m13_base(json_extract(datos_json,'$.visita_id'));
INSERT OR IGNORE INTO tbl_2_estatus (modulo,nombre,orden) VALUES ('m13','Abierto',1),('m13','Cerrado',2);
INSERT OR IGNORE INTO tbl_2_m13_config (parametro,valor,version) VALUES ('nivel_proteccion_vigente','1',1);
