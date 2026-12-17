<?php

// Evita que avisos PHP o salidas de archivos incluidos contaminen el JSON.
ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderCaldera($status, $message, $data = null, $codigo = 200)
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

function campoCaldera($fuente, $nombre)
{
    return isset($fuente[$nombre]) && is_string($fuente[$nombre]) ? trim($fuente[$nombre]) : '';
}

function fechaCaldera($valor)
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
function fechaHoraCaldera($valor)
{
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $valor, new DateTimeZone('America/Bogota'));
    if (!$fecha || $fecha->format('Y-m-d H:i') !== $valor) {
        throw new InvalidArgumentException('Digite una fecha y hora válida (AAAA-MM-DD HH:mm).');
    }
    return $fecha->format('Y-m-d H:i:s');
}

function lecturaCaldera($valor)
{
    if (!preg_match('/^\d{1,12}(?:[.,]\d)?$/D', $valor)) {
        throw new InvalidArgumentException('El horómetro admite hasta 12 enteros y un decimal, sin separadores de miles.');
    }
    $partes = explode('.', str_replace(',', '.', $valor));
    $entero = ltrim($partes[0], '0');
    return ($entero === '' ? '0' : $entero) . '.' . ($partes[1] ?? '0');
}

try {
    require_once __DIR__ . '/../config/conexion.php';
    require_once __DIR__ . '/../models/Rol.php';
    require_once __DIR__ . '/../models/ReporteCaldera.php';
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        responderCaldera('error', 'La sesión ha expirado.', null, 401);
    }
    $rol = new Rol();
    $acceso = $rol->validacion_acceso($_SESSION['user_id'], 'reporteCaldera');
    if (!is_array($acceso) || count($acceso) === 0) {
        responderCaldera('error', 'No tiene permiso para utilizar el módulo.', null, 403);
    }
    $modelo = new ReporteCaldera();
    $op = campoCaldera($_GET, 'op');
    switch ($op) {
        case 'contexto':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                responderCaldera('error', 'Método no permitido.', null, 405);
            }
            responderCaldera('success', 'Operaciones consultadas.', $modelo->obtenerContexto($_SESSION['user_id']));
            break;

        case 'registrarInicio':
        case 'registrarFin':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responderCaldera('error', 'Método no permitido.', null, 405);
            }
            $datos = array(
                'observaciones' => campoCaldera($_POST, 'observaciones'),
                'usuario_id' => $_SESSION['user_id']
            );
            if (mb_strlen($datos['observaciones'], 'UTF-8') > 250) {
                throw new InvalidArgumentException('La observación no debe superar los 250 caracteres.');
            }
            if ($op === 'registrarInicio') {
                $datos['inicio'] = fechaHoraCaldera(campoCaldera($_POST, 'inicio'));
                $datos['horometro_inicio'] = lecturaCaldera(campoCaldera($_POST, 'horometro_inicio'));
                responderCaldera('success', 'Operación iniciada correctamente.', $modelo->registrarInicio($datos), 201);
            } else {
                $datos['id'] = campoCaldera($_POST, 'cal_id');
                if (!preg_match('/^[1-9][0-9]{0,18}$/D', $datos['id'])) {
                    throw new InvalidArgumentException('Identificador de operación no válido.');
                }
                $datos['fin'] = fechaHoraCaldera(campoCaldera($_POST, 'fin'));
                $datos['horometro_fin'] = lecturaCaldera(campoCaldera($_POST, 'horometro_fin'));
                responderCaldera('success', 'Operación finalizada correctamente.', $modelo->registrarFin($datos));
            }
            break;

        case 'listar':
            if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                responderCaldera('error', 'Método no permitido.', null, 405);
            }
            $desde = campoCaldera($_GET, 'desde');
            $hasta = campoCaldera($_GET, 'hasta');
            if ($desde !== '' || $hasta !== '') {
                $desde = fechaCaldera($desde);
                $hasta = fechaCaldera($hasta);
                if ($desde > $hasta) {
                    throw new InvalidArgumentException('Fecha inicial superior a la final.');
                }
            }
            responderCaldera('success', 'Historial consultado.', $modelo->listar($desde, $hasta));
            break;

        default:
            responderCaldera('error', 'Operación no válida.', null, 404);
    }
} catch (DomainException $e) {
    responderCaldera('error', $e->getMessage(), null, 409);
} catch (InvalidArgumentException $e) {
    responderCaldera('error', $e->getMessage(), null, 422);
} catch (PDOException $e) {
    if ((string) $e->getCode() === '23505') {
        responderCaldera('error', 'Ya existe una operación abierta. Recargue el formulario.', null, 409);
    }
    error_log('ReporteCaldera: ' . $e->getMessage());
    responderCaldera('error', 'No fue posible realizar la operación.', null, 500);
} catch (Throwable $e) {
    error_log('ReporteCaldera: ' . $e->getMessage());
    responderCaldera('error', 'No fue posible realizar la operación.', null, 500);
}
