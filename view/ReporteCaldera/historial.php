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
$datos = $rol->validacion_acceso($_SESSION["user_id"], "reporteCaldera");

if (!is_array($datos) || count($datos) === 0) {
    header("Location: " . Conectar::ruta() . "index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<?php require_once '../MainHead/head.php'; ?>
<title>Historial de trabajo de caldera</title>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">
    <?php require_once '../MainNav/nav.php'; ?>
    <?php require_once '../MainMenu/menu.php'; ?>
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2 align-items-center">
                    <div class="col-sm-8"><h1 class="m-0">Historial de trabajo de caldera</h1></div>
                    <div class="col-sm-4 text-sm-right mt-2 mt-sm-0"><a class="btn btn-primary" href="index.php"><i class="fas fa-plus mr-1"></i>Nuevo registro</a></div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
                <div class="card card-primary card-outline">
                    <div class="card-header"><h3 class="card-title">Historial de operaciones</h3></div>
                    <div class="card-body">
                        <div class="row align-items-end mb-3">
                            <div class="col-md-5 form-group mb-md-0"><label for="rangoCaldera">Rango de fechas</label><div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="far fa-calendar-alt"></i></span></div><input class="form-control" id="rangoCaldera" readonly></div></div>
                            <div class="col-md-7"><button id="btnConsultarCaldera" class="btn btn-primary" type="button"><i class="fas fa-search mr-1"></i>Consultar</button> <button id="btnTodosCaldera" class="btn btn-default" type="button">Ver todos</button></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-4"><div class="small-box bg-info"><div class="inner"><h3 id="kpiOperaciones">0</h3><p>Operaciones</p></div></div></div>
                            <div class="col-md-4"><div class="small-box bg-success"><div class="inner"><h3 id="kpiHoras">0,0</h3><p>Horas trabajadas</p></div></div></div>
                            <div class="col-md-4"><div class="small-box bg-warning"><div class="inner"><h3 id="kpiAbiertas">0</h3><p>Operaciones abiertas</p></div></div></div>
                        </div>
                        <div class="table-responsive">
                            <table id="tablaReporteCaldera" class="table table-bordered table-striped table-hover w-100">
                                <thead class="text-center">
                                    <tr><th>N.º</th><th>Fecha de inicio</th><th>Inicio (fecha/hora)</th><th>Fin (fecha/hora)</th><th>Horómetro inicial (h)</th><th>Horómetro final (h)</th><th>Total horas</th><th>Elaborado por</th><th>Observaciones</th><th>Estado</th></tr>
                                </thead>
                                <tbody></tbody>
                                <tfoot><tr><th colspan="4">Total consultado</th><th></th><th></th><th id="totalHorasCaldera" class="text-success text-right">0,0</th><th></th><th></th><th></th></tr></tfoot>
                            </table>
                        </div>
                        <small class="text-muted">Las horas se asignan a la fecha de inicio de cada operación. El guion indica una lectura pendiente. Los totales incluyen todas las páginas filtradas.</small>
                    </div>
                </div>
            </div>
        </section>
    </div>
    <?php require_once '../MainFooter/footer.php'; ?>
</div>
<?php require_once '../MainJS/JS.php'; ?>
<script src="../../public/plugins/sweetalert2/sweetalert2.all.min.js"></script>
<script src="reporte_caldera.js"></script>
</body>
</html>
