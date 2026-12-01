-- 001: las 9 tablas del núcleo. Repetible: solo IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS tbl_2_roles (
    id          INTEGER PRIMARY KEY,
    nombre      TEXT NOT NULL UNIQUE,
    descripcion TEXT
);

CREATE TABLE IF NOT EXISTS tbl_2_usuarios (
    id                INTEGER PRIMARY KEY,
    nombre            TEXT NOT NULL,
    email             TEXT NOT NULL UNIQUE,
    password_hash     TEXT NOT NULL,
    rol_id            INTEGER NOT NULL REFERENCES tbl_2_roles(id),
    activo            INTEGER NOT NULL DEFAULT 1 CHECK (activo IN (0, 1)),
    intentos_fallidos INTEGER NOT NULL DEFAULT 0,
    bloqueado_hasta   TEXT,
    created_at        TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS tbl_2_permisos (
    id           INTEGER PRIMARY KEY,
    rol_id       INTEGER NOT NULL REFERENCES tbl_2_roles(id),
    modulo       TEXT NOT NULL,
    puede_ver    INTEGER NOT NULL DEFAULT 0 CHECK (puede_ver IN (0, 1)),
    puede_crear  INTEGER NOT NULL DEFAULT 0 CHECK (puede_crear IN (0, 1)),
    puede_editar INTEGER NOT NULL DEFAULT 0 CHECK (puede_editar IN (0, 1)),
    puede_borrar INTEGER NOT NULL DEFAULT 0 CHECK (puede_borrar IN (0, 1)),
    UNIQUE (rol_id, modulo)
);

CREATE TABLE IF NOT EXISTS tbl_2_estatus (
    id     INTEGER PRIMARY KEY,
    modulo TEXT NOT NULL,
    nombre TEXT NOT NULL,
    orden  INTEGER NOT NULL DEFAULT 0,
    UNIQUE (modulo, nombre)
);

CREATE TABLE IF NOT EXISTS tbl_2_navieras (
    id       INTEGER PRIMARY KEY,
    codigo   TEXT NOT NULL UNIQUE,
    nombre   TEXT NOT NULL,
    ruc      TEXT,
    contacto TEXT
);

CREATE TABLE IF NOT EXISTS tbl_2_buques (
    id         INTEGER PRIMARY KEY,
    imo        TEXT NOT NULL UNIQUE,
    nombre     TEXT NOT NULL,
    naviera_id INTEGER NOT NULL REFERENCES tbl_2_navieras(id),
    eslora     REAL,
    calado     REAL
);

CREATE TABLE IF NOT EXISTS tbl_2_contenedores (
    id         INTEGER PRIMARY KEY,
    numero     TEXT NOT NULL UNIQUE
               CHECK (numero GLOB '[A-Z][A-Z][A-Z][UJZ][0-9][0-9][0-9][0-9][0-9][0-9][0-9]'),
    tipo       TEXT,
    tamano     INTEGER NOT NULL CHECK (tamano IN (20, 40)),
    naviera_id INTEGER REFERENCES tbl_2_navieras(id),
    es_reefer  INTEGER NOT NULL DEFAULT 0 CHECK (es_reefer IN (0, 1)),
    es_hazmat  INTEGER NOT NULL DEFAULT 0 CHECK (es_hazmat IN (0, 1)),
    vacio      INTEGER NOT NULL DEFAULT 0 CHECK (vacio IN (0, 1))
);

CREATE TABLE IF NOT EXISTS tbl_2_movimientos (
    id            INTEGER PRIMARY KEY,
    contenedor_id INTEGER NOT NULL REFERENCES tbl_2_contenedores(id),
    modulo        TEXT NOT NULL,
    tipo_evento   TEXT NOT NULL,
    detalle_json  TEXT CHECK (detalle_json IS NULL OR json_valid(detalle_json)),
    usuario_id    INTEGER REFERENCES tbl_2_usuarios(id),
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS tbl_2_auditoria (
    id          INTEGER PRIMARY KEY,
    usuario_id  INTEGER REFERENCES tbl_2_usuarios(id), -- NULL = acción del sistema
    accion      TEXT NOT NULL,
    tabla       TEXT NOT NULL,
    registro_id INTEGER,
    antes_json  TEXT CHECK (antes_json IS NULL OR json_valid(antes_json)),
    despues_json TEXT CHECK (despues_json IS NULL OR json_valid(despues_json)),
    ip          TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_movimientos_contenedor ON tbl_2_movimientos(contenedor_id);
CREATE INDEX IF NOT EXISTS idx_movimientos_created_at ON tbl_2_movimientos(created_at);
CREATE INDEX IF NOT EXISTS idx_movimientos_modulo ON tbl_2_movimientos(modulo);
CREATE INDEX IF NOT EXISTS idx_auditoria_created_at ON tbl_2_auditoria(created_at);
CREATE INDEX IF NOT EXISTS idx_auditoria_tabla_registro ON tbl_2_auditoria(tabla, registro_id);
CREATE INDEX IF NOT EXISTS idx_usuarios_rol_id ON tbl_2_usuarios(rol_id);
CREATE INDEX IF NOT EXISTS idx_buques_naviera_id ON tbl_2_buques(naviera_id);
CREATE INDEX IF NOT EXISTS idx_contenedores_naviera_id ON tbl_2_contenedores(naviera_id);
CREATE INDEX IF NOT EXISTS idx_movimientos_usuario_id ON tbl_2_movimientos(usuario_id);
CREATE INDEX IF NOT EXISTS idx_auditoria_usuario_id ON tbl_2_auditoria(usuario_id);
