-- POU: ejecutar en PostgreSQL antes de desplegar esta versión.
BEGIN;

-- Las preguntas existentes mantienen su distribución en dos columnas.
ALTER TABLE pou.formulario_preguntas
    ADD COLUMN IF NOT EXISTS disposicion_opciones varchar(8) NOT NULL DEFAULT 'columnas'
    CHECK (disposicion_opciones IN ('columnas', 'fila', 'linea'));

-- La versión anterior utilizaba activo tanto para publicar como para archivar.
-- Los formularios inactivos con respuestas se conservan como archivados.
-- Los demás se podrán vincular a un botón sin ningún paso de publicación.
ALTER TABLE pou.formularios
    ADD COLUMN IF NOT EXISTS archivado boolean;

UPDATE pou.formularios AS f
SET archivado = (
    f.activo IS FALSE AND EXISTS (
        SELECT 1
        FROM pou.formulario_respuestas AS r
        WHERE r.formulario_id = f.id
    )
)
WHERE f.archivado IS NULL;

ALTER TABLE pou.formularios
    ALTER COLUMN archivado SET DEFAULT FALSE,
    ALTER COLUMN archivado SET NOT NULL,
    ALTER COLUMN activo SET DEFAULT TRUE;

COMMIT;
