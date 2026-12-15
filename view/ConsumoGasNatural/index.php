<?php
require_once("../../config/conexion.php");
require_once("../../models/Rol.php");

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION["user_id"])) {
    header("Location: " . Conectar::ruta() . "index.php");
    exit;
}

$rol = new Rol();
$datos = $rol->validacion_acceso($_SESSION["user_id"], "gasNatural");

if (!is_array($datos) || count($datos) === 0) {
    header("Location: " . Conectar::ruta() . "index.php");
    exit;
}

?>
<!DOCTYPE html>
<html lang="es">
<?php require_once '../MainHead/head.php'; ?>
<title>Control de consumo de gas natural</title>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">
    <?php require_once '../MainNav/nav.php'; ?>
    <?php require_once '../MainMenu/menu.php'; ?>
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2 align-items-center">
                    <div class="col-sm-8"><h1 class="m-0">Control de consumo de gas natural</h1></div>
                    <div class="col-sm-4 text-sm-right mt-2 mt-sm-0"><a class="btn btn-outline-primary" href="historial.php"><i class="fas fa-history mr-1"></i>Ver historial</a></div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
                <div class="card card-primary card-outline">
                    <div class="card-header"><h3 class="card-title">Registrar periodo de operación</h3><div class="card-tools text-muted small">* Campos obligatorios</div></div>
                    <form id="formConsumoGas" autocomplete="off">
                        <input type="hidden" name="gas_id" id="gas_id">
                        <div class="card-body">
                            <div id="infoLectura" class="alert alert-info py-2" role="status">Consultando operación...</div>
                            <div class="row align-items-end">
                                <div class="form-group col-md-6">
                                    <label for="inicio">Fecha y hora de inicio <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend"><span class="input-group-text"><i class="far fa-calendar-alt"></i></span></div>
                                        <input id="inicio" name="inicio" class="form-control" type="text" readonly disabled>
                                    </div>
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="fin">Fecha y hora final <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend"><span class="input-group-text"><i class="far fa-calendar-alt"></i></span></div>
                                        <input id="fin" name="fin" class="form-control" type="text" readonly disabled>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-lg-6">
                                    <div class="card card-outline card-primary">
                                        <div class="card-header"><h3 class="card-title"><i class="fas fa-bolt mr-2"></i>Contador eléctrico</h3></div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="form-group col-sm-6"><label for="electrico_inicio">Lectura inicial *</label><input class="form-control" id="electrico_inicio" name="electrico_inicio" inputmode="numeric" maxlength="12" disabled></div>
                                                <div class="form-group col-sm-6"><label for="electrico_fin">Lectura final *</label><input class="form-control" id="electrico_fin" name="electrico_fin" inputmode="numeric" maxlength="12" disabled></div>
                                            </div>
                                            <div class="callout callout-info mb-0 d-flex justify-content-between align-items-center"><div><strong>Consumo eléctrico</strong><div class="small text-muted">Lectura final − inicial</div></div><output class="h3 text-primary mb-0" id="electrico_total">—</output></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card card-outline card-success">
                                        <div class="card-header"><h3 class="card-title"><i class="fas fa-tachometer-alt mr-2"></i>Contador mecánico <small class="text-muted">(opcional)</small></h3></div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="form-group col-sm-6"><label for="mecanico_inicio">Lectura inicial</label><input class="form-control" id="mecanico_inicio" name="mecanico_inicio" inputmode="decimal" maxlength="14" placeholder="Ej. 2617612,2" disabled></div>
                                                <div class="form-group col-sm-6"><label for="mecanico_fin">Lectura final</label><input class="form-control" id="mecanico_fin" name="mecanico_fin" inputmode="decimal" maxlength="14" placeholder="Ej. 2619917,6" disabled></div>
                                            </div>
                                            <div class="callout callout-success mb-0 d-flex justify-content-between align-items-center"><div><strong>Consumo mecánico</strong><div class="small text-muted">Lectura final − inicial</div></div><output class="h3 text-success mb-0" id="mecanico_total">—</output></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group mb-0"><label for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones" class="form-control" maxlength="250" rows="3" placeholder="Novedades de operación, paradas o aclaraciones de la lectura"></textarea><small class="form-text text-muted">Obligatoria si las lecturas no coinciden con un registro contiguo.</small></div>
                        </div>
                        <div class="card-footer text-right">
                            <button id="btnLimpiarGas" class="btn btn-default" type="button">Limpiar</button>
                            <button id="btnGuardarGas" type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-1"></i><span id="textoGuardarGas">Iniciar operación</span></button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
    <?php require_once '../MainFooter/footer.php'; ?>
</div>
<?php require_once '../MainJS/JS.php'; ?>
<script src="../../public/plugins/sweetalert2/sweetalert2.all.min.js"></script>
<script src="consumo_gas_natural.js"></script>
</body>
</html>
