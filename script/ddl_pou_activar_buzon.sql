-- Prepara el interruptor de Datos generales. Conserva el valor si la columna ya existía.
ALTER TABLE pou.municipios
    ADD COLUMN IF NOT EXISTS buzon_participacion_activo BOOLEAN NOT NULL DEFAULT FALSE;

-- Recupera el color editable del buzón. Conserva el guardado anteriormente.
ALTER TABLE pou.configuracion_visual
    ADD COLUMN IF NOT EXISTS color_buzon VARCHAR(20) NOT NULL DEFAULT '#540000';
