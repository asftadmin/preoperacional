<?php

// Evita que avisos PHP o salidas de archivos incluidos contaminen el JSON.
ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderConsumoGas($status, $message, $data = null, $codigo = 200)
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8', true);
    $json = json_encode(array('status' => $status, 'message' => $message, 'data' => $data), JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        http_response_code(500);
        $json = '{"status":"error","message":"Error al generar la respuesta.","data":null}';
    }
    echo $json;
    exit;
}

function campoGas($fuente, $nombre)
{
    return isset($fuente[$nombre]) && is_string($fuente[$nombre]) ? trim($fuente[$nombre]) : '';
}

function fechaGas($valor)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) {
        throw new InvalidArgumentException('Digite una fecha válida.');
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        throw new InvalidArgumentException('Digite una fecha válida.');
    }
    return $valor;
}

// Horarios operativos locales de Colombia. Formato canónico con segundos.
function fechaHoraGas($valor)
{
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $valor, new DateTimeZone('America/Bogota'));
    if (!$fecha || $fecha->format('Y-m-d H:i') !== $valor) {
        throw new InvalidArgumentException('Digite una fecha y hora válida (AAAA-MM-DD HH:mm).');
    }
    return $fecha->format('Y-m-d H:i:s');
}

function lecturaGas($valor, $decimal)
{
    $patron = $decimal ? '/^\d{1,12}(?:[.,-]\d)?$/D' : '/^\d{1,12}$/D';
    if (!preg_match($patron, $valor)) {
        throw new InvalidArgumentException($decimal
            ? 'Las lecturas mecánicas admiten hasta 12 enteros y un decimal.'
            : 'Las lecturas eléctricas deben contener hasta 12 dígitos enteros.');
    }
    $partes = explode('.', str_replace(array(',', '-'), '.', $valor));
    $entero = ltrim($partes[0], '0');
    if ($entero === '') {
        $entero = '0';
    }
    return $decimal ? $entero . '.' . (isset($partes[1]) ? $partes[1] : '0') : $entero;
}

function lecturaOpcionalGas($fuente, $nombre)
{
    if (isset($fuente[$nombre]) && !is_string($fuente[$nombre])) {
        throw new InvalidArgumentException('Lectura mecánica no válida.');
    }
    $valor = campoGas($fuente, $nombre);
    return $valor === '' ? null : lecturaGas($valor, true);
}

try {
    require_once __DIR__ . '/../config/conexion.php';
    require_once __DIR__ . '/../models/Rol.php';
    require_once __DIR__ . '/../models/ConsumoGasNatural.php';
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        responderConsumoGas('error', 'La sesión ha expirado.', null, 401);
    }
    $rol = new Rol();
    $acceso = $rol->validacion_acceso($_SESSION['user_id'], 'gasNatural');
    if (!is_array($acceso) || count($acceso) === 0) {
        responderConsumoGas('error', 'No tiene permiso para utilizar el módulo.', null, 403);
    }
    $modelo = new ConsumoGasNatural();
    $op = campoGas($_GET, 'op');
    switch ($op) {
        case 'contexto':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                responderConsumoGas('error', 'Método no permitido.', null, 405);
            }
            responderConsumoGas('success', 'Lecturas consultadas.', $modelo->obtenerContexto());
            break;

        case 'registrarInicio':
        case 'registrarFin':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responderConsumoGas('error', 'Método no permitido.', null, 405);
            }
            $datos = array(
                'mecanico_inicio' => lecturaOpcionalGas($_POST, 'mecanico_inicio'),
                'observaciones' => campoGas($_POST, 'observaciones'),
                'usuario_id' => $_SESSION['user_id']
            );
            if (mb_strlen($datos['observaciones'], 'UTF-8') > 250) {
                throw new InvalidArgumentException('La observación no debe superar los 250 caracteres.');
            }
            if ($op === 'registrarInicio') {
                $datos['inicio'] = fechaHoraGas(campoGas($_POST, 'inicio'));
                $datos['electrico_inicio'] = lecturaGas(campoGas($_POST, 'electrico_inicio'), false);
                responderConsumoGas('success', 'Operación iniciada correctamente.', $modelo->registrarInicio($datos), 201);
            } else {
                $datos['id'] = campoGas($_POST, 'gas_id');
                if (!preg_match('/^[1-9][0-9]{0,18}$/D', $datos['id'])) {
                    throw new InvalidArgumentException('Identificador de operación no válido.');
                }
                $inicio = campoGas($_POST, 'inicio');
                $datos['inicio'] = $inicio === '' ? null : fechaHoraGas($inicio);
                $datos['fin'] = fechaHoraGas(campoGas($_POST, 'fin'));
                $datos['electrico_fin'] = lecturaGas(campoGas($_POST, 'electrico_fin'), false);
                $datos['mecanico_fin'] = lecturaOpcionalGas($_POST, 'mecanico_fin');
                responderConsumoGas('success', 'Operación finalizada correctamente.', $modelo->registrarFin($datos));
            }
            break;

        case 'listar':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                responderConsumoGas('error', 'Método no permitido.', null, 405);
            }
            $desde = campoGas($_GET, 'desde');
            $hasta = campoGas($_GET, 'hasta');
            if ($desde !== '' || $hasta !== '') {
                $desde = fechaGas($desde);
                $hasta = fechaGas($hasta);
                if ($desde > $hasta) {
                    throw new InvalidArgumentException('Fecha inicial superior a la final.');
                }
            }
            responderConsumoGas('success', 'Historial consultado.', $modelo->listar($desde, $hasta));
            break;

        default:
            responderConsumoGas('error', 'Operación no válida.', null, 404);
    }
} catch (DomainException $e) {
    responderConsumoGas('error', $e->getMessage(), null, 409);
} catch (InvalidArgumentException $e) {
    responderConsumoGas('error', $e->getMessage(), null, 422);
} catch (PDOException $e) {
    if ((string) $e->getCode() === '23505') {
        responderConsumoGas('error', 'Ya existe una operación abierta. Recargue el formulario.', null, 409);
    }
    error_log('ConsumoGasNatural: ' . $e->getMessage());
    responderConsumoGas('error', 'No fue posible realizar la operación.', null, 500);
} catch (Throwable $e) {
    error_log('ConsumoGasNatural: ' . $e->getMessage());
    responderConsumoGas('error', 'No fue posible realizar la operación.', null, 500);
}
