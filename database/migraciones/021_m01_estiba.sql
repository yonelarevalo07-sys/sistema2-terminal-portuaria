-- M01 Estiba y estabilidad. Un registro es un plan de estiba de una visita M04.
-- Celdas, revisión, aprobación y cierre viven en datos_json; no se agregan tablas.
CREATE TABLE IF NOT EXISTS tbl_2_m1_base (
    id INTEGER PRIMARY KEY,
    codigo TEXT NOT NULL UNIQUE,
    descripcion TEXT NOT NULL,
    estatus_id INTEGER NOT NULL REFERENCES tbl_2_estatus(id),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    buque_id INTEGER NOT NULL REFERENCES tbl_2_buques(id),
    datos_json TEXT NOT NULL CHECK (json_valid(datos_json))
);
CREATE TABLE IF NOT EXISTS tbl_2_m1_config (
    id INTEGER PRIMARY KEY,
    parametro TEXT NOT NULL UNIQUE,
    valor TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1 CHECK (version >= 1)
);
CREATE TABLE IF NOT EXISTS rel_2_m1_entidad (
    id INTEGER PRIMARY KEY,
    m1_id INTEGER NOT NULL REFERENCES tbl_2_m1_base(id),
    usuario_id INTEGER NOT NULL REFERENCES tbl_2_usuarios(id),
    fecha_asignacion TEXT NOT NULL DEFAULT (datetime('now')),
    estado TEXT NOT NULL DEFAULT 'Activo',
    UNIQUE (m1_id, usuario_id)
);
CREATE INDEX IF NOT EXISTS idx_m1_buque ON tbl_2_m1_base(buque_id);
CREATE INDEX IF NOT EXISTS idx_m1_visita ON tbl_2_m1_base(CAST(json_extract(datos_json,'$.visita_id') AS INTEGER));
CREATE INDEX IF NOT EXISTS idx_m1_usuario ON rel_2_m1_entidad(usuario_id);
INSERT OR IGNORE INTO tbl_2_estatus (modulo,nombre,orden) VALUES ('m01','Borrador',1),('m01','Aprobado',2),('m01','Cerrado',3);
INSERT OR IGNORE INTO tbl_2_m1_config (parametro,valor,version) VALUES
    ('peso_max_bahia_t','400',1),
    ('desvio_max_centro_m','1.25',1),
    ('filas_por_bahia','10',1),
    ('niveles_max','8',1),
    ('ancho_fila_m','2.5',1),
    ('eslora_por_bahia_m','13',1),
    ('peso_max_contenedor_t','32.5',1),
    ('exigir_plan_para_operar','1',1);
