-- Extensión repetible: solo lectura de patio para Jefe de operaciones.
INSERT OR IGNORE INTO tbl_2_permisos (rol_id,modulo,puede_ver,puede_crear,puede_editar,puede_borrar)
SELECT id,'m02',1,0,0,0 FROM tbl_2_roles WHERE id=4 AND nombre='Jefe de operaciones';
-- Configuración de energía. La referencia de mercado se documenta en DECISIONES.md.
INSERT OR IGNORE INTO tbl_2_m9_config(parametro,valor) VALUES
('tarifa_reefer_centavos_kwh','12'),
('tarifa_reefer_fuente','https://hz-containers.com/es/noticia/cuanto-cuesta-un-contenedor-refrigerado/'),
('tarifa_reefer_referencia','Tarifa oficial del terminal ficticio Bahía Serena. Referencia comercial EE. UU., consultada el 2026-11-11; no tarifa gubernamental peruana');
