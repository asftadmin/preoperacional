let tabla;
let contextoGas = null;
let etapaGas = null;
let guardandoGas = false;
let solicitudGas = null;
let filtrosGas = {desde: '', hasta: ''};

const apiGas = '../../controller/ConsumoGasNatural.php';
const formatoFechaHoraGas = 'YYYY-MM-DD HH:mm';
const idiomaGas = {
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
    $('#formConsumoGas').on('submit', function (e) {
        guardaryeditar(e);
    });
    $('#electrico_inicio, #electrico_fin, #mecanico_inicio, #mecanico_fin').on('input', calcularConsumoGas);
}

function errorGas(xhr) {
    return xhr.responseJSON && xhr.responseJSON.message
        ? xhr.responseJSON.message : 'No fue posible realizar la operación.';
}

// Las lecturas mecánicas se calculan en décimas enteras.
function unidadesGas(valor, decimal) {
    valor = String(valor == null ? '' : valor).trim();
    const patron = decimal ? /^\d{1,12}(?:[.,-]\d)?$/ : /^\d{1,12}$/;
    if (!patron.test(valor)) return null;
    const partes = valor.replace(/[,\-]/, '.').split('.');
    return decimal
        ? BigInt(partes[0]) * 10n + BigInt(partes[1] || '0')
        : BigInt(partes[0]);
}

function formatoGas(valor, decimal) {
    if (valor === null) return '—';
    const fmt = new Intl.NumberFormat('es-CO');
    return decimal ? fmt.format(valor / 10n) + ',' + String(valor % 10n) : fmt.format(valor);
}

function informarGas(texto, clase) {
    $('#infoLectura').removeClass('alert-info alert-warning alert-danger alert-success')
        .addClass('alert-' + clase).text(texto);
}

function ponerLecturaGas(id, valor, decimal) {
    $(id).val(valor == null ? '' : (decimal ? String(valor).replace('.', ',') : String(valor)));
}

function configurarFechaHoraGas(id) {
    $(id).daterangepicker({
        singleDatePicker: true,
        timePicker: true,
        timePicker24Hour: true,
        timePickerIncrement: 1,
        autoUpdateInput: false,
        startDate: moment(),
        locale: $.extend({}, idiomaGas, {format: formatoFechaHoraGas})
    }).on('apply.daterangepicker', function (e, picker) {
        $(this).val(picker.startDate.format(formatoFechaHoraGas));
        calcularConsumoGas();
    });
}

function ponerFechaHoraGas(id, valor) {
    const $campo = $(id);
    $campo.val(valor ? String(valor).slice(0, 16) : '');
    if (valor) {
        const fecha = moment(String(valor).slice(0, 16), formatoFechaHoraGas, true);
        if (fecha.isValid()) {
            $campo.data('daterangepicker').setStartDate(fecha);
            $campo.data('daterangepicker').setEndDate(fecha);
        }
    }
}

function calcularConsumoGas() {
    const ei = unidadesGas($('#electrico_inicio').val(), false);
    const ef = unidadesGas($('#electrico_fin').val(), false);
    const mi = unidadesGas($('#mecanico_inicio').val(), true);
    const mf = unidadesGas($('#mecanico_fin').val(), true);
    const e = ei !== null && ef !== null && ef >= ei ? ef - ei : null;
    const m = mi !== null && mf !== null && mf >= mi ? mf - mi : null;
    $('#electrico_total').text(formatoGas(e, false));
    $('#mecanico_total').text(formatoGas(m, true));

    const miValido = !String($('#mecanico_inicio').val() || '').trim() || mi !== null;
    const mfValido = !String($('#mecanico_fin').val() || '').trim() || mf !== null;
    const mecanicoValido = miValido && mfValido && (mi === null || mf === null || mf >= mi);
    const inicio = $('#inicio').val();
    const fin = $('#fin').val();
    const inicioValido = moment(inicio, formatoFechaHoraGas, true).isValid();
    const finValido = moment(fin, formatoFechaHoraGas, true).isValid() && fin >= inicio;

    const valido = !!contextoGas && !guardandoGas && mecanicoValido && inicioValido &&
        (etapaGas === 'inicio' ? ei !== null : etapaGas === 'fin' && finValido && e !== null);
    $('#btnGuardarGas').prop('disabled', !valido);
    return {ei, ef, mi, mf, e, m, valido};
}

function mostrarContextoGas() {
    const actual = contextoGas.actual;
    const anterior = contextoGas.anterior;
    const ahora = moment().format(formatoFechaHoraGas);

    if (actual) {
        etapaGas = 'fin';
        $('#gas_id').val(actual.gas_id);
        ponerFechaHoraGas('#inicio', actual.gas_inicio);
        ponerFechaHoraGas('#fin', ahora);
        ponerLecturaGas('#electrico_inicio', actual.gas_electrico_inicio, false);
        ponerLecturaGas('#mecanico_inicio', actual.gas_mecanico_inicio, true);
        $('#observaciones').val(actual.gas_observaciones || '').prop('disabled', false);
        $('#fin, #electrico_fin, #mecanico_fin').prop('disabled', false);
        $('#inicio').prop('disabled', actual.gas_inicio !== null);
        $('#mecanico_inicio').prop('disabled', actual.gas_mecanico_inicio !== null);
        $('#textoGuardarGas').text('Finalizar operación');
        informarGas(actual.gas_inicio
            ? 'Operación abierta desde ' + String(actual.gas_inicio).slice(0, 16) + '. Registre el cierre.'
            : 'Operación antigua sin hora inicial. Indique la hora real del ' + actual.gas_fecha + ' y registre el cierre.', 'warning');
    } else {
        etapaGas = 'inicio';
        ponerFechaHoraGas('#inicio', ahora);
        $('#inicio, #electrico_inicio, #mecanico_inicio, #observaciones').prop('disabled', false);
        if (anterior) {
            ponerLecturaGas('#electrico_inicio', anterior.gas_electrico_fin, false);
            ponerLecturaGas('#mecanico_inicio', anterior.gas_mecanico_fin, true);
        }
        $('#textoGuardarGas').text('Iniciar operación');
        informarGas(anterior
            ? 'Sin operación abierta. Lecturas iniciales sugeridas del último cierre. Puede corregirlas.'
            : 'Sin operación abierta. Registre la lectura eléctrica inicial.', 'info');
    }
    calcularConsumoGas();
}

function cargarContextoGas() {
    if (guardandoGas) return;
    contextoGas = null;
    etapaGas = null;
    if (solicitudGas) solicitudGas.abort();
    $('#gas_id').val('');
    $('#inicio, #fin, #electrico_inicio, #electrico_fin, #mecanico_inicio, #mecanico_fin, #observaciones')
        .val('').prop('disabled', true);
    $('#textoGuardarGas').text('Iniciar operación');
    informarGas('Consultando operación...', 'info');
    $('#btnGuardarGas').prop('disabled', true);

    solicitudGas = $.ajax({
        url: apiGas + '?op=contexto',
        type: 'GET',
        dataType: 'json',
        cache: false,
        success: function (datos) {
            if (datos.status !== 'success' || !datos.data) {
                informarGas(datos.message || 'No fue posible consultar la operación.', 'danger');
                return;
            }
            contextoGas = datos.data;
            mostrarContextoGas();
        },
        error: function (xhr, estado) {
            if (estado !== 'abort') informarGas(errorGas(xhr), 'danger');
        }
    });
}

function distintoGas(valor, actual, decimal) {
    const anterior = unidadesGas(valor, decimal);
    return anterior !== null && actual !== null && anterior !== actual;
}

function desbloquearGas() {
    guardandoGas = false;
    $('#btnLimpiarGas').prop('disabled', false);
    calcularConsumoGas();
}

function guardaryeditar(e) {
    e.preventDefault();
    const c = calcularConsumoGas();
    if (!c.valido) {
        Swal.fire('Revise los datos', 'Verifique las fechas, horas y lecturas. El cierre no puede ser menor al inicio.', 'warning');
        return;
    }

    const iniciar = etapaGas === 'inicio';
    const anterior = contextoGas.anterior;
    if (anterior && (
        distintoGas(anterior.gas_electrico_fin, c.ei, false) ||
        distintoGas(anterior.gas_mecanico_fin, c.mi, true)
    ) && !$('#observaciones').val().trim()) {
        Swal.fire('Lectura discontinua', 'Agregue una observación que explique la diferencia.', 'warning');
        return;
    }

    // FormData recoge solamente los campos habilitados.
    let formData = new FormData($('#formConsumoGas')[0]);
    guardandoGas = true;
    $('#btnGuardarGas, #btnLimpiarGas').prop('disabled', true);

    Swal.fire({
        title: iniciar ? '¿Iniciar operación?' : '¿Finalizar operación?',
        text: iniciar ? 'Se guardará la lectura inicial.' :
            'Consumo eléctrico: ' + formatoGas(c.e, false) + ' | Consumo mecánico: ' + formatoGas(c.m, true),
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: iniciar ? 'Iniciar' : 'Finalizar',
        cancelButtonText: 'Cancelar',
        allowOutsideClick: false
    }).then(function (resultado) {
        if (!resultado.isConfirmed) {
            desbloquearGas();
            return;
        }

        $.ajax({
            url: apiGas + '?op=' + (iniciar ? 'registrarInicio' : 'registrarFin'),
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            dataType: 'json',
            success: function (datos) {
                if (datos.status !== 'success') {
                    Swal.fire('Error', datos.message || 'No fue posible guardar.', 'error').then(desbloquearGas);
                    return;
                }
                Swal.fire('Correcto', datos.message, 'success').then(function () {
                    desbloquearGas();
                    cargarContextoGas();
                });
            },
            error: function (xhr) {
                Swal.fire('Error', errorGas(xhr), 'error').then(function () {
                    desbloquearGas();
                    if (xhr.status === 409) cargarContextoGas();
                });
            }
        });
    });
}

$(document).on('click', '#btnLimpiarGas', function () {
    cargarContextoGas();
});

function fechaVisibleGas(valor) {
    return valor ? String(valor).split('-').reverse().join('/') : '—';
}

function fechaHoraVisibleGas(valor) {
    if (!valor) return '—';
    return fechaVisibleGas(String(valor).slice(0, 10)) + ' ' + String(valor).slice(11, 16);
}

function columnaLecturaGas(campo, decimal, clase) {
    return {
        data: campo,
        className: 'text-right ' + (clase || ''),
        render: function (valor, tipo) {
            const n = unidadesGas(valor, decimal);
            if (tipo === 'display') return formatoGas(n, decimal);
            if (tipo === 'sort' || tipo === 'type') return n === null ? -1 : Number(n);
            return valor === null ? '' : valor;
        }
    };
}

function listarGas() {
    const texto = $.fn.dataTable.render.text();
    tabla = $('#tablaConsumoGas').DataTable({
        processing: true,
        serverSide: false,
        searching: true,
        lengthChange: false,
        pageLength: 10,
        autoWidth: false,
        order: [[1, 'desc'], [2, 'desc'], [0, 'desc']],
        ajax: {
            url: apiGas + '?op=listar',
            type: 'GET',
            dataType: 'json',
            data: function (d) {
                d.desde = filtrosGas.desde;
                d.hasta = filtrosGas.hasta;
            },
            dataSrc: function (datos) {
                if (datos.status !== 'success') {
                    Swal.fire('Error', datos.message || 'No fue posible consultar.', 'error');
                    return [];
                }
                return Array.isArray(datos.data) ? datos.data : [];
            },
            error: function (xhr) {
                Swal.fire('Error', errorGas(xhr), 'error');
            }
        },
        columns: [
            {data: 'gas_id', render: texto},
            {data: 'gas_fecha', render: function (v, t) { return t === 'display' ? fechaVisibleGas(v) : v; }},
            {data: 'gas_inicio', defaultContent: '', render: function (v, t) { return t === 'display' ? fechaHoraVisibleGas(v) : (v || ''); }},
            {data: 'gas_fin', defaultContent: '', render: function (v, t) { return t === 'display' ? fechaHoraVisibleGas(v) : (v || ''); }},
            columnaLecturaGas('gas_electrico_inicio', false),
            columnaLecturaGas('gas_electrico_fin', false),
            columnaLecturaGas('gas_electrico_total', false, 'text-primary font-weight-bold'),
            columnaLecturaGas('gas_mecanico_inicio', true),
            columnaLecturaGas('gas_mecanico_fin', true),
            columnaLecturaGas('gas_mecanico_total', true, 'text-success font-weight-bold'),
            {data: 'gas_observaciones', defaultContent: '', render: texto},
            {data: 'gas_estado', render: function (estado, tipo) {
                if (tipo !== 'display') return estado;
                return estado === 'ABIERTO'
                    ? '<a class="btn btn-warning btn-sm" href="index.php">Abierto · Finalizar</a>'
                    : '<span class="badge badge-success">Cerrado</span>';
            }}
        ],
        footerCallback: function () {
            const filas = this.api().rows({search: 'applied'}).data();
            let totalE = 0n, totalM = 0n, hayE = false, hayM = false;
            filas.each(function (fila) {
                const e = unidadesGas(fila.gas_electrico_total, false);
                const m = unidadesGas(fila.gas_mecanico_total, true);
                if (e !== null) { totalE += e; hayE = true; }
                if (m !== null) { totalM += m; hayM = true; }
            });
            $('#totalElectricoGas').text(formatoGas(hayE ? totalE : null, false));
            $('#totalMecanicoGas').text(formatoGas(hayM ? totalM : null, true));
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

$(document).on('click', '#btnConsultarGas', function () {
    const rango = $('#rangoGas').data('daterangepicker');
    filtrosGas = {desde: rango.startDate.format('YYYY-MM-DD'), hasta: rango.endDate.format('YYYY-MM-DD')};
    $('#rangoGas').val(filtrosGas.desde + ' - ' + filtrosGas.hasta);
    tabla.ajax.reload();
});

$(document).on('click', '#btnTodosGas', function () {
    filtrosGas = {desde: '', hasta: ''};
    $('#rangoGas').val('');
    tabla.ajax.reload();
});

$(document).ready(function () {
    if (typeof moment === 'undefined' || !$.fn.daterangepicker || typeof Swal === 'undefined' ||
        ($('#tablaConsumoGas').length && !$.fn.DataTable)) {
        const mensaje = 'Verifique la carga de Moment.js, DateRangePicker, DataTables y SweetAlert2.';
        if (typeof Swal !== 'undefined') Swal.fire('Dependencias incompletas', mensaje, 'error');
        else $('.content .container-fluid').first().prepend($('<div>', {class: 'alert alert-danger', text: mensaje}));
        return;
    }

    if ($('#formConsumoGas').length) {
        configurarFechaHoraGas('#inicio');
        configurarFechaHoraGas('#fin');
        cargarContextoGas();
    }

    if ($('#tablaConsumoGas').length) {
        filtrosGas = {desde: moment().startOf('month').format('YYYY-MM-DD'), hasta: moment().endOf('month').format('YYYY-MM-DD')};
        $('#rangoGas').daterangepicker({startDate: filtrosGas.desde, endDate: filtrosGas.hasta, locale: idiomaGas});
        listarGas();
    }
});

init();
