-- PostgreSQL: cierre manual con entradas de combustible indicadas por el responsable.
-- Completar v_fecha, v_usuario y v_entradas. Ejecutar TODO el bloque en la misma conexión.
-- v_entradas es el total de galones recibidos en esa fecha, NO el saldo de SIESA.
-- No consulta automáticamente los ingresos de SIESA ni registra sus documentos.
-- Por defecto es una simulación: v_guardar = FALSE y ROLLBACK no guardan el cierre.
-- Para guardar, establecer v_guardar = TRUE y cambiar el ROLLBACK final por COMMIT.
-- v_saldo_esperado es obligatorio al guardar: copiar el saldo_final revisado
-- en la simulación. Si cambió, el cierre se rechaza y debe revisarse de nuevo.

BEGIN;

DO $cierre_manual$
DECLARE
    v_fecha DATE := DATE '2026-11-03'; -- Debe ser el siguiente día pendiente
    v_usuario INTEGER := 1;           -- Cristian Arciniegas; verificar en la base destino
    v_entradas NUMERIC := NULL;       -- Galones recibidos ese día; indicar 0 si no hubo ingresos
    v_saldo_esperado NUMERIC := NULL;  -- Saldo revisado en la simulación
    v_guardar BOOLEAN := FALSE;       -- TRUE al guardar, junto con COMMIT
    v_corte RECORD;
    v_siguiente DATE;
    v_apertura NUMERIC;
    v_despachado NUMERIC;
    v_pendientes INTEGER;
    v_saldo_final NUMERIC;
BEGIN
    IF v_fecha IS NULL OR v_usuario IS NULL THEN
        RAISE EXCEPTION 'Complete v_fecha y v_usuario antes de ejecutar.';
    END IF;
    IF v_entradas IS NULL OR v_entradas < 0 OR v_entradas::text IN ('NaN', 'Infinity', '-Infinity') THEN
        RAISE EXCEPTION 'Indique en v_entradas los galones recibidos ese día (0 si no hubo ingresos).';
    END IF;

    -- Mismo bloqueo que el frontend y el trigger de protección de despachos.
    SELECT * INTO v_corte
    FROM control_acpm_corte WHERE corte_id = 1 FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'No existe el corte inicial de ACPM.';
    END IF;

    SELECT COALESCE(MAX(fecha) + 1,
        (v_corte.fecha_corte AT TIME ZONE 'America/Bogota')::date)
    INTO v_siguiente FROM control_acpm_cierres;

    IF v_fecha <> v_siguiente THEN
        RAISE EXCEPTION 'Debe cerrar el siguiente día pendiente: %. Fecha solicitada: %.',
            v_siguiente, v_fecha;
    END IF;
    IF v_fecha > (CURRENT_TIMESTAMP AT TIME ZONE 'America/Bogota')::date THEN
        RAISE EXCEPTION 'No se permite cerrar una fecha futura.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE user_id = v_usuario) THEN
        RAISE EXCEPTION 'No existe el usuario responsable %.', v_usuario;
    END IF;

    -- Al cerrar consecutivamente, la apertura es el último cierre o el corte inicial.
    SELECT COALESCE((
        SELECT saldo_final FROM control_acpm_cierres
        WHERE fecha < v_fecha ORDER BY fecha DESC LIMIT 1
    ), v_corte.saldo_apertura) INTO v_apertura;

    SELECT
        COALESCE(SUM(d.desp_galones::numeric) FILTER (WHERE d.desp_fech = v_fecha), 0),
        COUNT(*) FILTER (WHERE COALESCE(TRIM(d.desp_documento_siesa), '') = '')
    INTO v_despachado, v_pendientes
    FROM despachos_acpm d
    WHERE d.desp_fech <= v_fecha AND d.desp_galones > 0 AND d.desp_estado = 0
        AND NOT EXISTS (
            SELECT 1 FROM control_acpm_historicos h WHERE h.desp_id = d.desp_id
        );

    -- El ingreso se suma una vez al cierre y pasa a la apertura del día siguiente.
    v_saldo_final := v_apertura + v_entradas - v_despachado;
    IF v_guardar AND (v_saldo_esperado IS NULL OR v_saldo_final <> v_saldo_esperado) THEN
        RAISE EXCEPTION 'Revise el saldo: calculado %, esperado %.',
            v_saldo_final, v_saldo_esperado;
    END IF;

    -- Solo la modalidad de guardado inserta. La simulación es de solo lectura.
    IF v_guardar THEN
        INSERT INTO control_acpm_cierres
            (fecha, apertura, entradas, ajustes, despachado, saldo_final,
             pendientes_documento, usuario_id)
        VALUES (v_fecha, v_apertura, v_entradas, 0, v_despachado, v_saldo_final,
            v_pendientes, v_usuario);
    END IF;

    RAISE NOTICE 'Fecha: %, apertura: %, entradas: %, despachado: %, saldo_final: %, pendientes: %, responsable: %, guardado en transacción: %',
        v_fecha, v_apertura, v_entradas, v_despachado, v_saldo_final, v_pendientes, v_usuario, v_guardar;
END;
$cierre_manual$;

ROLLBACK;
