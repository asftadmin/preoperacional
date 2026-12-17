let tabla;
let contextoCaldera = null;
let etapaCaldera = null;
let guardandoCaldera = false;
let solicitudCaldera = null;
let filtrosCaldera = {desde: '', hasta: ''};

const apiCaldera = '../../controller/ReporteCaldera.php';
const formatoFechaHoraCaldera = 'YYYY-MM-DD HH:mm';
const idiomaCaldera = {
    format: 'YYYY-MM-DD',
    separator: ' - ',
    applyLabel: 'Aplicar',
    cancelLabel: 'Cancelar',
    daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
    monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
    firstDay: 1
};

function init() {
    $('#formReporteCaldera').on('submit', function (e) {
        guardaryeditar(e);
    });
    $('#horometro_inicio, #horometro_fin').on('input', calcularReporteCaldera);
}

function errorCaldera(xhr) {
    return xhr.responseJSON && xhr.responseJSON.message
        ? xhr.responseJSON.message : 'No fue posible realizar la operación.';
}

// Horómetros en décimas enteras para evitar errores de redondeo.
function unidadesCaldera(valor) {
    valor = String(valor == null ? '' : valor).trim();
    if (!/^\d{1,12}(?:[.,]\d)?$/.test(valor)) return null;
    const partes = valor.replace(',', '.').split('.');
    return BigInt(partes[0]) * 10n + BigInt(partes[1] || '0');
}

function formatoCaldera(valor) {
    if (valor === null) return '—';
    return new Intl.NumberFormat('es-CO').format(valor / 10n) + ',' + String(valor % 10n);
}

function informarCaldera(texto, clase) {
    $('#infoLectura').removeClass('alert-info alert-warning alert-danger alert-success')
        .addClass('alert-' + clase).text(texto);
}

function ponerLecturaCaldera(id, valor) {
    $(id).val(valor == null ? '' : String(valor).replace('.', ','));
}

function configurarFechaHoraCaldera(id) {
    $(id).daterangepicker({
        singleDatePicker: true,
        timePicker: true,
        timePicker24Hour: true,
        timePickerIncrement: 1,
        autoUpdateInput: false,
        startDate: moment(),
        locale: $.extend({}, idiomaCaldera, {format: formatoFechaHoraCaldera})
    }).on('apply.daterangepicker', function (e, picker) {
        $(this).val(picker.startDate.format(formatoFechaHoraCaldera));
        calcularReporteCaldera();
    });
}

function ponerFechaHoraCaldera(id, valor) {
    const $campo = $(id);
    $campo.val(valor ? String(valor).slice(0, 16) : '');
    if (valor) {
        const fecha = moment(String(valor).slice(0, 16), formatoFechaHoraCaldera, true);
        if (fecha.isValid()) {
            $campo.data('daterangepicker').setStartDate(fecha);
            $campo.data('daterangepicker').setEndDate(fecha);
        }
    }
}

function calcularReporteCaldera() {
    const hi = unidadesCaldera($('#horometro_inicio').val());
    const hf = unidadesCaldera($('#horometro_fin').val());
    const total = hi !== null && hf !== null && hf >= hi ? hf - hi : null;
    $('#horas_total').text(total === null ? '—' : formatoCaldera(total) + ' h');
    const inicio = $('#inicio').val();
    const fin = $('#fin').val();
    const inicioValido = moment(inicio, formatoFechaHoraCaldera, true).isValid();
    const finValido = moment(fin, formatoFechaHoraCaldera, true).isValid() && fin >= inicio;
    const valido = !!contextoCaldera && !guardandoCaldera && inicioValido &&
        (etapaCaldera === 'inicio' ? hi !== null : etapaCaldera === 'fin' && finValido && total !== null);
    $('#btnGuardarCaldera').prop('disabled', !valido);
    return {hi, hf, total, valido};
}

function mostrarContextoCaldera() {
    const actual = contextoCaldera.actual;
    const anterior = contextoCaldera.anterior;
    const ahora = moment().format(formatoFechaHoraCaldera);
    $('#elaborado').val((actual ? actual.cal_elaborado : contextoCaldera.usuario) || 'Usuario no disponible');
    if (actual) {
        etapaCaldera = 'fin';
        $('#cal_id').val(actual.cal_id);
        ponerFechaHoraCaldera('#inicio', actual.cal_inicio);
        ponerFechaHoraCaldera('#fin', ahora);
        ponerLecturaCaldera('#horometro_inicio', actual.cal_horometro_inicio);
        $('#observaciones').val(actual.cal_observaciones || '').prop('disabled', false);
        $('#fin, #horometro_fin').prop('disabled', false);
        $('#inicio, #horometro_inicio').prop('disabled', true);
        $('#textoGuardarCaldera').text('Finalizar operación');
        informarCaldera('Operación abierta desde ' + String(actual.cal_inicio).slice(0, 16) + '. Registre el cierre.', 'warning');
    } else {
        etapaCaldera = 'inicio';
        ponerFechaHoraCaldera('#inicio', ahora);
        $('#inicio, #horometro_inicio, #observaciones').prop('disabled', false);
        if (anterior) ponerLecturaCaldera('#horometro_inicio', anterior.cal_horometro_fin);
        $('#textoGuardarCaldera').text('Iniciar operación');
        informarCaldera(anterior
            ? 'Sin operación abierta. Horómetro inicial sugerido del último cierre.'
            : 'Sin operación abierta. Registre el horómetro inicial.', 'info');
    }
    calcularReporteCaldera();
}

function cargarContextoCaldera() {
    if (guardandoCaldera) return;
    contextoCaldera = null;
    etapaCaldera = null;
    if (solicitudCaldera) solicitudCaldera.abort();
    $('#cal_id').val('');
    $('#elaborado').val('Consultando usuario...');
    $('#inicio, #fin, #horometro_inicio, #horometro_fin, #observaciones')
        .val('').prop('disabled', true);
    $('#textoGuardarCaldera').text('Iniciar operación');
    informarCaldera('Consultando operación...', 'info');
    $('#btnGuardarCaldera').prop('disabled', true);

    solicitudCaldera = $.ajax({
        url: apiCaldera + '?op=contexto',
        type: 'GET',
        dataType: 'json',
        cache: false,
        success: function (datos) {
            if (datos.status !== 'success' || !datos.data) {
                informarCaldera(datos.message || 'No fue posible consultar la operación.', 'danger');
                return;
            }
            contextoCaldera = datos.data;
            mostrarContextoCaldera();
        },
        error: function (xhr, estado) {
            if (estado !== 'abort') informarCaldera(errorCaldera(xhr), 'danger');
        }
    });
}

function desbloquearCaldera() {
    guardandoCaldera = false;
    $('#btnLimpiarCaldera').prop('disabled', false);
    calcularReporteCaldera();
}

function guardaryeditar(e) {
    e.preventDefault();
    const c = calcularReporteCaldera();
    if (!c.valido) {
        Swal.fire('Revise los datos', 'Verifique las fechas, horas y lecturas. El cierre no puede ser menor al inicio.', 'warning');
        return;
    }

    const iniciar = etapaCaldera === 'inicio';
    const anterior = contextoCaldera.anterior;
    if (iniciar && anterior) {
        const ultimo = unidadesCaldera(anterior.cal_horometro_fin);
        if ($('#inicio').val() < String(anterior.cal_fin).slice(0, 16)) {
            Swal.fire('Revise el inicio', 'No puede ser anterior al último cierre.', 'warning');
            return;
        }
        if (ultimo !== null && c.hi < ultimo) {
            Swal.fire('Horómetro inicial inválido', 'No puede ser inferior al último horómetro final.', 'warning');
            return;
        }
        if (ultimo !== null && c.hi > ultimo && !$('#observaciones').val().trim()) {
            Swal.fire('Lectura discontinua', 'Agregue una observación que explique la diferencia.', 'warning');
            return;
        }
    }

    // FormData recoge solamente los campos habilitados.
    let formData = new FormData($('#formReporteCaldera')[0]);
    guardandoCaldera = true;
    $('#btnGuardarCaldera, #btnLimpiarCaldera').prop('disabled', true);

    Swal.fire({
        title: iniciar ? '¿Iniciar operación?' : '¿Finalizar operación?',
        text: iniciar ? 'Se guardará el horómetro inicial.' :
            'Horas trabajadas: ' + formatoCaldera(c.total) + ' h',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: iniciar ? 'Iniciar' : 'Finalizar',
        cancelButtonText: 'Cancelar',
        allowOutsideClick: false
    }).then(function (resultado) {
        if (!(resultado.isConfirmed || resultado.value === true)) {
            desbloquearCaldera();
            return;
        }

        $.ajax({
            url: apiCaldera + '?op=' + (iniciar ? 'registrarInicio' : 'registrarFin'),
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            dataType: 'json',
            success: function (datos) {
                if (datos.status !== 'success') {
                    Swal.fire('Error', datos.message || 'No fue posible guardar.', 'error').then(desbloquearCaldera);
                    return;
                }
                Swal.fire('Correcto', datos.message, 'success').then(function () {
                    desbloquearCaldera();
                    cargarContextoCaldera();
                });
            },
            error: function (xhr) {
                Swal.fire('Error', errorCaldera(xhr), 'error').then(function () {
                    desbloquearCaldera();
                    if (xhr.status === 409) cargarContextoCaldera();
                });
            }
        });
    });
}

$(document).on('click', '#btnLimpiarCaldera', function () {
    cargarContextoCaldera();
});

function fechaVisibleCaldera(valor) {
    return valor ? String(valor).split('-').reverse().join('/') : '—';
}

function fechaHoraVisibleCaldera(valor) {
    if (!valor) return '—';
    return fechaVisibleCaldera(String(valor).slice(0, 10)) + ' ' + String(valor).slice(11, 16);
}

function columnaLecturaCaldera(campo, clase) {
    return {
        data: campo,
        className: 'text-right ' + (clase || ''),
        render: function (valor, tipo) {
            const n = unidadesCaldera(valor);
            if (tipo === 'display') return formatoCaldera(n);
            if (tipo === 'sort' || tipo === 'type') return n === null ? -1 : Number(n);
            return valor === null ? '' : valor;
        }
    };
}

function listarCaldera() {
    const texto = $.fn.dataTable.render.text();
    tabla = $('#tablaReporteCaldera').DataTable({
        dom: $.fn.dataTable.Buttons ? 'Bfrtip' : 'frtip',
        buttons: $.fn.dataTable.Buttons ? [
            'copyHtml5', 'excelHtml5', 'csvHtml5', 'pdfHtml5'
        ] : [],
        processing: true,
        serverSide: false,
        searching: true,
        lengthChange: false,
        pageLength: 10,
        autoWidth: false,
        order: [[1, 'desc'], [2, 'desc'], [0, 'desc']],
        ajax: {
            url: apiCaldera + '?op=listar',
            type: 'GET',
            dataType: 'json',
            data: function (d) {
                d.desde = filtrosCaldera.desde;
                d.hasta = filtrosCaldera.hasta;
            },
            dataSrc: function (datos) {
                if (datos.status !== 'success') {
                    Swal.fire('Error', datos.message || 'No fue posible consultar.', 'error');
                    return [];
                }
                return Array.isArray(datos.data) ? datos.data : [];
            },
            error: function (xhr) {
                Swal.fire('Error', errorCaldera(xhr), 'error');
            }
        },
        columns: [
            {data: 'cal_id', render: texto},
            {data: 'cal_fecha', render: function (v, t) { return t === 'display' ? fechaVisibleCaldera(v) : v; }},
            {data: 'cal_inicio', defaultContent: '', render: function (v, t) { return t === 'display' ? fechaHoraVisibleCaldera(v) : (v || ''); }},
            {data: 'cal_fin', defaultContent: '', render: function (v, t) { return t === 'display' ? fechaHoraVisibleCaldera(v) : (v || ''); }},
            columnaLecturaCaldera('cal_horometro_inicio'),
            columnaLecturaCaldera('cal_horometro_fin'),
            columnaLecturaCaldera('cal_horas_total', 'text-success font-weight-bold'),
            {data: 'cal_elaborado', defaultContent: 'Usuario no disponible', render: texto},
            {data: 'cal_observaciones', defaultContent: '', render: texto},
            {data: 'cal_estado', render: function (estado, tipo) {
                if (tipo !== 'display') return estado;
                return estado === 'ABIERTO'
                    ? '<a class="btn btn-warning btn-sm" href="index.php">Abierto · Finalizar</a>'
                    : '<span class="badge badge-success">Cerrado</span>';
            }}
        ],
        footerCallback: function () {
            const filas = this.api().rows({search: 'applied'}).data();
            let total = 0n, abiertas = 0;
            filas.each(function (fila) {
                const n = unidadesCaldera(fila.cal_horas_total);
                if (n !== null) total += n;
                if (fila.cal_estado === 'ABIERTO') abiertas++;
            });
            $('#totalHorasCaldera, #kpiHoras').text(formatoCaldera(total));
            $('#kpiOperaciones').text(filas.length);
            $('#kpiAbiertas').text(abiertas);
        },
        language: {
            processing: 'Procesando...', zeroRecords: 'No se encontraron resultados',
            emptyTable: 'Ningún dato disponible en esta tabla',
            info: 'Mostrando _START_ a _END_ de _TOTAL_ registros', infoEmpty: 'Sin registros',
            infoFiltered: '(filtrado de _MAX_ registros)', search: 'Buscar:',
            paginate: {first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior'}
        }
    });
}

$(document).on('click', '#btnConsultarCaldera', function () {
    const rango = $('#rangoCaldera').data('daterangepicker');
    filtrosCaldera = {desde: rango.startDate.format('YYYY-MM-DD'), hasta: rango.endDate.format('YYYY-MM-DD')};
    $('#rangoCaldera').val(filtrosCaldera.desde + ' - ' + filtrosCaldera.hasta);
    tabla.ajax.reload();
});

$(document).on('click', '#btnTodosCaldera', function () {
    filtrosCaldera = {desde: '', hasta: ''};
    $('#rangoCaldera').val('');
    tabla.ajax.reload();
});

$(document).ready(function () {
    if (typeof moment === 'undefined' || !$.fn.daterangepicker || typeof Swal === 'undefined' ||
        ($('#tablaReporteCaldera').length && !$.fn.DataTable)) {
        const mensaje = 'Verifique la carga de Moment.js, DateRangePicker, DataTables y SweetAlert2.';
        if (typeof Swal !== 'undefined') Swal.fire('Dependencias incompletas', mensaje, 'error');
        else $('.content .container-fluid').first().prepend($('<div>', {class: 'alert alert-danger', text: mensaje}));
        return;
    }

    if ($('#formReporteCaldera').length) {
        configurarFechaHoraCaldera('#inicio');
        configurarFechaHoraCaldera('#fin');
        cargarContextoCaldera();
    }

    if ($('#tablaReporteCaldera').length) {
        filtrosCaldera = {desde: moment().startOf('month').format('YYYY-MM-DD'), hasta: moment().endOf('month').format('YYYY-MM-DD')};
        $('#rangoCaldera').daterangepicker({startDate: filtrosCaldera.desde, endDate: filtrosCaldera.hasta, locale: idiomaCaldera});
        listarCaldera();
    }
});

init();
