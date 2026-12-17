<?php

class ReporteCaldera extends Conectar
{
    private function conexionCaldera()
    {
        $conexion = parent::Conexion();
        $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conexion;
    }

    private function columnas()
    {
        return "c.cal_id, c.cal_fecha, c.cal_inicio, c.cal_fin,
                c.cal_horometro_inicio, c.cal_horometro_fin,
                c.cal_horometro_fin - c.cal_horometro_inicio AS cal_horas_total,
                c.cal_observaciones, c.cal_usuario_id, c.cal_fecha_registro,
                COALESCE(NULLIF(BTRIM(CONCAT_WS(' ', u.user_nombre, u.user_apellidos)), ''), 'Usuario no disponible') AS cal_elaborado,
                CASE WHEN c.cal_horometro_fin IS NULL THEN 'ABIERTO' ELSE 'CERRADO' END AS cal_estado";
    }

    private function origen()
    {
        return " FROM public.reporte_caldera c
                 LEFT JOIN public.usuarios u ON u.user_id = c.cal_usuario_id";
    }

    private function nombreUsuario($conexion, $usuario_id)
    {
        $stmt = $conexion->prepare("SELECT NULLIF(BTRIM(CONCAT_WS(' ', user_nombre, user_apellidos)), '')
            FROM public.usuarios WHERE user_id = :usuario");
        $stmt->execute(array(':usuario' => $usuario_id));
        $nombre = $stmt->fetchColumn();
        return $nombre === false || $nombre === null ? 'Usuario no disponible' : $nombre;
    }

    private function operacionAbierta($conexion)
    {
        $sql = "SELECT " . $this->columnas() . $this->origen() . " WHERE c.cal_horometro_fin IS NULL LIMIT 1";
        $fila = $conexion->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    private function ultimaOperacionCerrada($conexion)
    {
        $sql = "SELECT " . $this->columnas() . $this->origen() . " WHERE c.cal_horometro_fin IS NOT NULL
                ORDER BY c.cal_inicio DESC, c.cal_id DESC LIMIT 1";
        $fila = $conexion->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    public function obtenerContexto($usuario_id)
    {
        $conexion = $this->conexionCaldera();
        // Una lectura consistente de ambas consultas incluso si otro usuario guarda.
        $conexion->beginTransaction();
        try {
            $conexion->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $datos = array('actual' => $this->operacionAbierta($conexion),
                'anterior' => $this->ultimaOperacionCerrada($conexion),
                'usuario' => $this->nombreUsuario($conexion, $usuario_id));
            $conexion->commit();
            return $datos;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            throw $e;
        }
    }

    private function consultarOperacion($conexion, $id)
    {
        $stmt = $conexion->prepare("SELECT " . $this->columnas() .
            $this->origen() . " WHERE c.cal_id = :id");
        $stmt->execute(array(':id' => $id));
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function guardarOperacion($datos, $cierre)
    {
        $conexion = $this->conexionCaldera();
        $conexion->beginTransaction();
        try {
            // Serializa las aperturas/cierres; el índice parcial refuerza la regla.
            $conexion->exec('LOCK TABLE public.reporte_caldera IN SHARE ROW EXCLUSIVE MODE');
            $actual = $this->operacionAbierta($conexion);
            $anterior = $this->ultimaOperacionCerrada($conexion);

            if (!$cierre) {
                if ($actual !== null) {
                    throw new DomainException('Ya existe una operación abierta. Finalícela antes de iniciar otra.');
                }
                if ($anterior !== null) {
                    if ($datos['inicio'] < $anterior['cal_fin']) {
                        throw new InvalidArgumentException('El inicio no puede ser anterior al último cierre.');
                    }
                    if ($datos['horometro_inicio'] < $anterior['cal_horometro_fin']) {
                        throw new InvalidArgumentException('El horómetro inicial no puede ser inferior al último horómetro final.');
                    }
                    if ($datos['horometro_inicio'] > $anterior['cal_horometro_fin'] && $datos['observaciones'] === '') {
                        throw new InvalidArgumentException('Agregue una observación que explique la diferencia con el último horómetro.');
                    }
                }
                $stmt = $conexion->prepare("INSERT INTO public.reporte_caldera
                    (cal_fecha, cal_inicio, cal_horometro_inicio, cal_observaciones, cal_usuario_id)
                    VALUES (:fecha, :inicio, :horometro, :obs, :usuario) RETURNING cal_id");
                $stmt->execute(array(
                    ':fecha' => substr($datos['inicio'], 0, 10),
                    ':inicio' => $datos['inicio'],
                    ':horometro' => $datos['horometro_inicio'],
                    ':obs' => $datos['observaciones'] === '' ? null : $datos['observaciones'],
                    ':usuario' => $datos['usuario_id']
                ));
            } else {
                if ($actual === null || (string) $actual['cal_id'] !== $datos['id']) {
                    throw new DomainException('La operación indicada ya fue cerrada o no está abierta. Recargue el formulario.');
                }
                if ($datos['fin'] < $actual['cal_inicio']) {
                    throw new InvalidArgumentException('La fecha y hora final no puede ser anterior al inicio.');
                }
                if ($datos['horometro_fin'] < $actual['cal_horometro_inicio']) {
                    throw new InvalidArgumentException('El horómetro final no puede ser inferior al inicial.');
                }
                $obs = $datos['observaciones'] !== '' ? $datos['observaciones'] : $actual['cal_observaciones'];
                $stmt = $conexion->prepare("UPDATE public.reporte_caldera SET
                    cal_fin = :fin, cal_horometro_fin = :horometro, cal_observaciones = :obs
                    WHERE cal_id = :id AND cal_horometro_fin IS NULL RETURNING cal_id");
                $stmt->execute(array(':fin' => $datos['fin'], ':horometro' => $datos['horometro_fin'],
                    ':obs' => $obs, ':id' => $datos['id']));
            }
            $id = $stmt->fetchColumn();
            if ($id === false) {
                throw new RuntimeException('No se obtuvo la operación actualizada.');
            }
            $registro = $this->consultarOperacion($conexion, $id);
            if ($registro === false) throw new RuntimeException('No se encontró la operación guardada.');
            $conexion->commit();
            return $registro;
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            throw $e;
        }
    }

    public function registrarInicio($datos)
    {
        return $this->guardarOperacion($datos, false);
    }

    public function registrarFin($datos)
    {
        return $this->guardarOperacion($datos, true);
    }

    public function listar($desde, $hasta)
    {
        $conexion = $this->conexionCaldera();
        $sql = "SELECT " . $this->columnas() . $this->origen();
        $parametros = array();
        if ($desde !== '' && $hasta !== '') {
            $sql .= ' WHERE c.cal_fecha BETWEEN :desde AND :hasta';
            $parametros = array(':desde' => $desde, ':hasta' => $hasta);
        }
        $sql .= ' ORDER BY c.cal_inicio DESC, c.cal_id DESC';
        $stmt = $conexion->prepare($sql);
        $stmt->execute($parametros);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
