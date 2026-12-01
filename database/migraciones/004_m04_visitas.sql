-- Esquema de visitas para integrar PBIP. Las pantallas operativas de m04 siguen pendientes.
CREATE TABLE IF NOT EXISTS tbl_2_m4_base (
    id INTEGER PRIMARY KEY,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    buque_id INTEGER NOT NULL REFERENCES tbl_2_buques(id),
    datos_json TEXT NOT NULL CHECK (json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m4_config (
    id INTEGER PRIMARY KEY,
    parametro TEXT NOT NULL UNIQUE,
    valor TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version >= 1)
);
CREATE TABLE IF NOT EXISTS rel_2_m4_entidad (
    id INTEGER PRIMARY KEY,
    m4_id INTEGER NOT NULL REFERENCES tbl_2_m4_base(id),
    usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
    fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),
    estado TEXT NOT NULL DEFAULT 'Activo'
);
CREATE INDEX IF NOT EXISTS idx_m4_buque ON tbl_2_m4_base(buque_id);
INSERT OR IGNORE INTO tbl_2_estatus (modulo,nombre,orden) VALUES
    ('m04','Programada',1),('m04','Atracada',2),('m04','Operando',3),('m04','Zarpó',4),('m04','Cancelada',5);
INSERT OR IGNORE INTO tbl_2_m4_config (parametro,valor,version) VALUES ('movimientos_por_hora_esperados','25',1);
