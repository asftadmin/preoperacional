-- Corrección excepcional del ingreso omitido del 31/10/2026: 1.346 galones.
-- NO agrega los 1.350 galones del 26/10: son anteriores al corte inicial del 29/10.
-- Primero verificar si ese ingreso ya estaba incluido en el saldo inicial.
-- Ejecutar TODO el archivo en una misma conexión. Por defecto SOLO SIMULA.
-- Revisar la tabla final. Para aplicar: v_guardar = TRUE y COMMIT al final.
-- Al aplicar, conserva una auditoría con los cierres completos antes y después.
-- Bloquea la tabla y desactiva SOLO el trigger de inmutabilidad durante el UPDATE;
-- lo reactiva antes de finalizar. Un error revierte también los cambios de DDL.
-- No modifica despachos, documentos SIESA, responsables originales ni el corte.

BEGIN;
SET LOCAL lock_timeout = '5s';

CREATE TEMP TABLE acpm_preview_ingreso_20261031 (
    fecha DATE,
    apertura_anterior NUMERIC,
    entradas_anteriores NUMERIC,
    despachado NUMERIC,
    saldo_anterior NUMERIC,
    apertura_corregida NUMERIC,
    entradas_corregidas NUMERIC,
    saldo_corregido NUMERIC
) ON COMMIT DROP;

DO $corregir_ingreso$
DECLARE
    v_guardar BOOLEAN := FALSE;
    v_fecha DATE := DATE '2026-10-31';
    v_galones NUMERIC := 1346;
    v_usuario INTEGER := 1; -- Cristian Arciniegas, responsable de la corrección
    v_id TEXT := 'ingreso_omitido_20261031_1346';
    v_corte RECORD;
    v_ultimo RECORD;
    v_anterior NUMERIC;
    v_trigger "char";
    v_antes JSONB;
    v_despues JSONB;
BEGIN
    SELECT * INTO v_corte FROM control_acpm_corte WHERE corte_id = 1 FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'No existe el corte inicial.';
    END IF;
    IF v_fecha < (v_corte.fecha_corte AT TIME ZONE 'America/Bogota')::date THEN
        RAISE EXCEPTION 'El ingreso es anterior al corte inicial. No debe agregarse sin conciliar ese corte.';
    END IF;

    LOCK TABLE control_acpm_cierres IN ACCESS EXCLUSIVE MODE;
    SELECT * INTO v_ultimo FROM control_acpm_cierres ORDER BY fecha DESC LIMIT 1;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'No existen cierres para corregir.';
    END IF;
    IF v_ultimo.fecha <> DATE '2026-11-03' OR v_ultimo.saldo_final <> 333.38 THEN
        RAISE EXCEPTION 'Los cierres cambiaron: último cierre %, saldo %. Revisar nuevamente antes de corregir.',
            v_ultimo.fecha, v_ultimo.saldo_final;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE user_id = v_usuario) THEN
        RAISE EXCEPTION 'No existe el usuario responsable %.', v_usuario;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM control_acpm_cierres WHERE fecha = v_fecha AND entradas = 0) THEN
        RAISE EXCEPTION 'El cierre del 31/10 no existe o ya tiene entradas. Revisar para evitar duplicarlas.';
    END IF;
    IF (SELECT COUNT(*) FROM control_acpm_cierres WHERE fecha >= v_fecha) <> 4 THEN
        RAISE EXCEPTION 'Deben existir los cuatro cierres consecutivos del 31/10 al 03/11.';
    END IF;

    SELECT COALESCE((SELECT saldo_final FROM control_acpm_cierres
        WHERE fecha < v_fecha ORDER BY fecha DESC LIMIT 1), v_corte.saldo_apertura)
    INTO v_anterior;
    IF EXISTS (
        SELECT 1 FROM (
            SELECT apertura, entradas, ajustes, despachado, saldo_final,
                LAG(saldo_final, 1, v_anterior) OVER (ORDER BY fecha) AS cierre_anterior
            FROM control_acpm_cierres WHERE fecha >= v_fecha
        ) c
        WHERE apertura <> cierre_anterior
            OR saldo_final <> apertura + entradas + ajustes - despachado
    ) THEN
        RAISE EXCEPTION 'Los cierres no tienen saldos consecutivos consistentes. Revisar antes de corregir.';
    END IF;

    INSERT INTO acpm_preview_ingreso_20261031
    SELECT fecha, apertura, entradas, despachado, saldo_final,
        apertura + CASE WHEN fecha > v_fecha THEN v_galones ELSE 0 END,
        entradas + CASE WHEN fecha = v_fecha THEN v_galones ELSE 0 END,
        saldo_final + v_galones
    FROM control_acpm_cierres WHERE fecha >= v_fecha;

    IF v_guardar THEN
        SELECT tgenabled INTO v_trigger FROM pg_trigger
        WHERE tgrelid = 'control_acpm_cierres'::regclass
            AND tgname = 'control_acpm_conservar_cierre' AND NOT tgisinternal;
        IF v_trigger IS DISTINCT FROM 'O'::"char" THEN
            RAISE EXCEPTION 'La protección de cierres no tiene el estado esperado. No se aplicó la corrección.';
        END IF;

        CREATE TABLE IF NOT EXISTS control_acpm_correcciones_cierre (
            correccion_id TEXT PRIMARY KEY,
            fecha_ingreso DATE NOT NULL,
            galones NUMERIC NOT NULL CHECK (galones > 0),
            usuario_id INTEGER NOT NULL REFERENCES usuarios(user_id),
            motivo TEXT NOT NULL,
            cierres_antes JSONB NOT NULL,
            cierres_despues JSONB NOT NULL,
            creado_en TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp()
        );
        IF EXISTS (SELECT 1 FROM control_acpm_correcciones_cierre WHERE correccion_id = v_id) THEN
            RAISE EXCEPTION 'Este ingreso ya fue aplicado por esta corrección.';
        END IF;

        SELECT jsonb_agg(to_jsonb(c) ORDER BY c.fecha) INTO v_antes
        FROM control_acpm_cierres c WHERE fecha >= v_fecha;

        ALTER TABLE control_acpm_cierres DISABLE TRIGGER control_acpm_conservar_cierre;
        UPDATE control_acpm_cierres SET
            entradas = entradas + CASE WHEN fecha = v_fecha THEN v_galones ELSE 0 END,
            apertura = apertura + CASE WHEN fecha > v_fecha THEN v_galones ELSE 0 END,
            saldo_final = saldo_final + v_galones
        WHERE fecha >= v_fecha;
        ALTER TABLE control_acpm_cierres ENABLE TRIGGER control_acpm_conservar_cierre;

        SELECT jsonb_agg(to_jsonb(c) ORDER BY c.fecha) INTO v_despues
        FROM control_acpm_cierres c WHERE fecha >= v_fecha;
        INSERT INTO control_acpm_correcciones_cierre
            (correccion_id, fecha_ingreso, galones, usuario_id, motivo, cierres_antes, cierres_despues)
        VALUES (v_id, v_fecha, v_galones, v_usuario,
            'Ingreso de 1346 galones del 31/10/2026 omitido en el cierre; se corrigen los saldos posteriores.',
            v_antes, v_despues);
    END IF;
    RAISE NOTICE 'Corrección del ingreso de % galones del %. Guardado en transacción: %.',
        v_galones, v_fecha, v_guardar;
END;
$corregir_ingreso$;

SELECT * FROM acpm_preview_ingreso_20261031 ORDER BY fecha;

ROLLBACK;A
