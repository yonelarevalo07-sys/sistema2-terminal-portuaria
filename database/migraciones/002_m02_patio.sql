CREATE TABLE IF NOT EXISTS tbl_2_m2_base (
    id INTEGER PRIMARY KEY,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    contenedor_id INTEGER REFERENCES tbl_2_contenedores(id),
    datos_json TEXT NOT NULL CHECK (json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m2_config (
    id INTEGER PRIMARY KEY,parametro TEXT NOT NULL UNIQUE,valor TEXT NOT NULL,version INTEGER NOT NULL DEFAULT 1 CHECK(version>=1)
);
CREATE TABLE IF NOT EXISTS rel_2_m2_entidad (
    id INTEGER PRIMARY KEY,m2_id INTEGER NOT NULL REFERENCES tbl_2_m2_base(id),usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
    fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),estado TEXT NOT NULL DEFAULT 'Activo',UNIQUE(m2_id,usuario_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_m2_contenedor_unico ON tbl_2_m2_base(contenedor_id) WHERE contenedor_id IS NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_m2_coordenadas ON tbl_2_m2_base(json_extract(datos_json,'$.bloque'),json_extract(datos_json,'$.fila'),json_extract(datos_json,'$.columna'),json_extract(datos_json,'$.altura'));
INSERT OR IGNORE INTO tbl_2_estatus(modulo,nombre,orden) VALUES ('m02','Libre',1),('m02','Ocupada',2),('m02','Bloqueada',3);
INSERT OR IGNORE INTO tbl_2_m2_config(parametro,valor,version) VALUES ('altura_maxima','5',1);
