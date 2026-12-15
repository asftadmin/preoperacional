<?php

class ConsumoGasNatural extends Conectar
{
    private function conexionGas()
    {
        $conexion = parent::Conexion();
        $conexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conexion;
    }

    private function columnas()
    {
        return "gas_id, gas_fecha, gas_inicio, gas_fin,
                gas_electrico_inicio, gas_electrico_fin,
                gas_electrico_fin - gas_electrico_inicio AS gas_electrico_total,
                gas_mecanico_inicio, gas_mecanico_fin,
                gas_mecanico_fin - gas_mecanico_inicio AS gas_mecanico_total,
                gas_observaciones,
                CASE WHEN gas_electrico_fin IS NULL THEN 'ABIERTO' ELSE 'CERRADO' END AS gas_estado";
    }

    private function operacionAbierta($conexion)
    {
        $sql = "SELECT " . $this->columnas() . " FROM public.consumo_gas_natural
                WHERE gas_electrico_fin IS NULL ORDER BY gas_id DESC LIMIT 1";
        $fila = $conexion->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    private function ultimaOperacionCerrada($conexion)
    {
        $sql = "SELECT " . $this->columnas() . " FROM public.consumo_gas_natural
                WHERE gas_electrico_fin IS NOT NULL
                ORDER BY gas_fecha DESC, gas_inicio DESC NULLS LAST, gas_id DESC LIMIT 1";
        $fila = $conexion->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    public function obtenerContexto()
    {
        $conexion = $this->conexionGas();
        return array(
            'actual' => $this->operacionAbierta($conexion),
            'anterior' => $this->ultimaOperacionCerrada($conexion)
        );
    }

    private function consultarOperacion($conexion, $id)
    {
        $stmt = $conexion->prepare("SELECT " . $this->columnas() .
            " FROM public.consumo_gas_natural WHERE gas_id = :id");
        $stmt->execute(array(':id' => $id));
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    private function comparar($a, $b)
    {
        $a = ltrim(str_replace('.', '', (string) $a), '0');
        $b = ltrim(str_replace('.', '', (string) $b), '0');
        return strlen($a) !== strlen($b)
            ? (strlen($a) < strlen($b) ? -1 : 1) : strcmp($a, $b);
    }

    private function diferente($a, $b)
    {
        return $a !== null && $b !== null && $this->comparar($a, $b) !== 0;
    }

    private function guardarOperacion($datos, $cierre)
    {
        $conexion = $this->conexionGas();
        $conexion->beginTransaction();
        try {
            // El índice parcial y el bloqueo garantizan solo una operación abierta.
            $conexion->exec('LOCK TABLE public.consumo_gas_natural IN SHARE ROW EXCLUSIVE MODE');
            $actual = $this->operacionAbierta($conexion);
            $anterior = $this->ultimaOperacionCerrada($conexion);

            if (!$cierre) {
                if ($actual !== null) {
                    throw new DomainException('Ya existe una operación abierta. Finalícela antes de iniciar otra.');
                }
                $inicio = $datos['inicio'];
                if ($anterior !== null && (
                    ($anterior['gas_fin'] !== null && $inicio < $anterior['gas_fin']) ||
                    substr($inicio, 0, 10) < $anterior['gas_fecha']
                )) {
                    throw new DomainException('El inicio no puede ser anterior a la última operación registrada.');
                }
                if ($anterior !== null && (
                    $this->diferente($anterior['gas_electrico_fin'], $datos['electrico_inicio']) ||
                    $this->diferente($anterior['gas_mecanico_fin'], $datos['mecanico_inicio'])
                ) && $datos['observaciones'] === '') {
                    throw new DomainException('La lectura inicial no coincide con el último cierre. Agregue una observación.');
                }
                $stmt = $conexion->prepare("INSERT INTO public.consumo_gas_natural
                    (gas_fecha, gas_inicio, gas_electrico_inicio, gas_mecanico_inicio, gas_observaciones, gas_usuario_id)
                    VALUES (:fecha, :inicio, :ei, :mi, :obs, :usuario) RETURNING gas_id");
                $stmt->execute(array(
                    ':fecha' => substr($inicio, 0, 10), ':inicio' => $inicio,
                    ':ei' => $datos['electrico_inicio'], ':mi' => $datos['mecanico_inicio'],
                    ':obs' => $datos['observaciones'] === '' ? null : $datos['observaciones'],
                    ':usuario' => $datos['usuario_id']
                ));
            } else {
                if ($actual === null || (string) $actual['gas_id'] !== $datos['id']) {
                    throw new DomainException('La operación indicada ya fue cerrada o no está abierta. Recargue el formulario.');
                }
                // Registro antiguo sin hora: solicitarla expresamente, no suponer medianoche.
                $inicio = $actual['gas_inicio'] ?? $datos['inicio'];
                if ($inicio === null || substr($inicio, 0, 10) !== $actual['gas_fecha']) {
                    throw new InvalidArgumentException('Indique la fecha y hora inicial real de la operación pendiente.');
                }
                if ($datos['fin'] < $inicio || ($anterior !== null && $anterior['gas_fin'] !== null && $inicio < $anterior['gas_fin'])) {
                    throw new InvalidArgumentException('El periodo no puede finalizar antes del inicio ni solaparse con la última operación.');
                }
                $mi = $actual['gas_mecanico_inicio'] ?? $datos['mecanico_inicio'];
                if ($this->comparar($datos['electrico_fin'], $actual['gas_electrico_inicio']) < 0 ||
                    ($mi !== null && $datos['mecanico_fin'] !== null && $this->comparar($datos['mecanico_fin'], $mi) < 0)) {
                    throw new InvalidArgumentException('La lectura final no puede ser inferior a la inicial.');
                }
                $observacion = $datos['observaciones'] !== '' ? $datos['observaciones'] : (string) $actual['gas_observaciones'];
                if ($anterior !== null && (
                    $this->diferente($anterior['gas_electrico_fin'], $actual['gas_electrico_inicio']) ||
                    $this->diferente($anterior['gas_mecanico_fin'], $mi)
                ) && $observacion === '') {
                    throw new DomainException('Las lecturas no coinciden con el último cierre. Agregue una observación.');
                }
                $stmt = $conexion->prepare("UPDATE public.consumo_gas_natural SET
                    gas_inicio = :inicio, gas_fin = :fin,
                    gas_electrico_fin = :ef, gas_mecanico_inicio = :mi,
                    gas_mecanico_fin = :mf, gas_observaciones = :obs
                    WHERE gas_id = :id AND gas_electrico_fin IS NULL RETURNING gas_id");
                $stmt->execute(array(
                    ':inicio' => $inicio, ':fin' => $datos['fin'],
                    ':ef' => $datos['electrico_fin'], ':mi' => $mi, ':mf' => $datos['mecanico_fin'],
                    ':obs' => $observacion === '' ? null : $observacion, ':id' => $datos['id']
                ));
            }
            $id = $stmt->fetchColumn();
            if ($id === false) {
                throw new RuntimeException('No se obtuvo la operación actualizada.');
            }
            $registro = $this->consultarOperacion($conexion, $id);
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
        $conexion = $this->conexionGas();
        $sql = "SELECT " . $this->columnas() . " FROM public.consumo_gas_natural";
        $parametros = array();
        if ($desde !== '' && $hasta !== '') {
            $sql .= ' WHERE gas_fecha BETWEEN :desde AND :hasta';
            $parametros = array(':desde' => $desde, ':hasta' => $hasta);
        }
        $sql .= ' ORDER BY gas_fecha DESC, gas_inicio DESC NULLS LAST, gas_id DESC';
        $stmt = $conexion->prepare($sql);
        $stmt->execute($parametros);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
