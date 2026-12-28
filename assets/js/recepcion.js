/* =====================================================================
   CESFAM Chépica · Módulo de Recepción (Llamados Correlativos)
   ===================================================================== */
(function () {
    'use strict';

    var POLL_MS = 2500;
    var currentRow = null;
    var els = {};

    function byId(id) {
        return document.getElementById(id);
    }

    function escapeHtml(text) {
        return String(text === null || typeof text === 'undefined' ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatHora(mysqlDateTime) {
        if (!mysqlDateTime) { return '--:--'; }
        var m = String(mysqlDateTime).match(/(\d{2}:\d{2}(?::\d{2})?)/);
        return m ? m[1] : String(mysqlDateTime);
    }

    function showToast(msg, kind) {
        if (!els.toasts) { return; }
        var div = document.createElement('div');
        div.className = 'toast' + (kind ? ' is-' + kind : '');
        div.textContent = msg;
        els.toasts.appendChild(div);
        setTimeout(function () {
            if (div.parentNode) {
                div.parentNode.removeChild(div);
            }
        }, 3500);
    }

    function setButtonsDisabled(disabled) {
        if (els.btnSiguiente) { els.btnSiguiente.disabled = disabled; }
        if (els.btnRellamar) { els.btnRellamar.disabled = disabled || !currentRow; }
        if (els.btnAtendido) { els.btnAtendido.disabled = disabled || !currentRow; }
    }

    function render(corr) {
        currentRow = (corr && corr.actual) ? corr.actual : null;
        var ultimos = (corr && corr.ultimos) ? corr.ultimos : [];
        var enEspera = (corr && typeof corr.en_espera !== 'undefined') ? corr.en_espera : 0;

        if (els.esperaVal) {
            els.esperaVal.textContent = String(enEspera);
        }

        if (currentRow) {
            var ver = parseInt(currentRow.version_llamado, 10) || 1;
            if (els.numActual) { els.numActual.textContent = currentRow.numero; }
            if (els.metaActual) {
                els.metaActual.textContent = 'Llamado #' + ver + ' · Hora: ' + formatHora(currentRow.actualizado_en);
            }
            if (els.llamadosVal) { els.llamadosVal.textContent = String(ver); }
            if (els.btnRellamar) { els.btnRellamar.disabled = false; }
            if (els.btnAtendido) { els.btnAtendido.disabled = false; }
        } else {
            if (els.numActual) { els.numActual.textContent = '--'; }
            if (els.metaActual) { els.metaActual.textContent = 'No hay ningún número en llamado activo'; }
            if (els.llamadosVal) { els.llamadosVal.textContent = '0'; }
            if (els.btnRellamar) { els.btnRellamar.disabled = true; }
            if (els.btnAtendido) { els.btnAtendido.disabled = true; }
        }

        if (els.tbody) {
            var html = '';
            if (ultimos.length === 0) {
                html = '<tr><td colspan="4" class="muted">Sin llamados anteriores registrados.</td></tr>';
            } else {
                for (var i = 0; i < ultimos.length; i++) {
                    var r = ultimos[i];
                    var badgeClass = r.estado === 'llamado' ? 'badge-llamado' : (r.estado === 'espera' ? 'badge-espera' : 'badge-atendido');
                    html += '<tr>';
                    html += '<td><strong>N° ' + escapeHtml(r.numero) + '</strong></td>';
                    html += '<td><span class="badge ' + badgeClass + '">' + escapeHtml(r.estado) + '</span></td>';
                    html += '<td>' + escapeHtml(formatHora(r.actualizado_en)) + ' (×' + escapeHtml(r.version_llamado) + ')</td>';
                    html += '<td><button type="button" class="btn btn-secondary btn-sm" data-rellamar-id="' + escapeHtml(r.id) + '">Re-llamar</button></td>';
                    html += '</tr>';
                }
            }
            els.tbody.innerHTML = html;
        }
    }

    function refreshEstado() {
        window.fetch('api/estado.php?_t=' + (new Date().getTime()), { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    render(data.correlativo);
                }
            })
            .catch(function () {});
    }

    function postAction(payload, okMessage) {
        setButtonsDisabled(true);
        window.fetch('api/llamar_correlativo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    showToast((data && data.error) ? data.error : 'No se pudo completar la acción.', 'error');
                } else {
                    var msg = okMessage;
                    if (data.llamado && data.llamado.numero) {
                        msg = okMessage.replace('{num}', String(data.llamado.numero));
                    }
                    showToast(msg, 'success');
                    refreshEstado();
                }
            })
            .catch(function () {
                showToast('Error de conexión con el servidor.', 'error');
            })
            .then(function () {
                setButtonsDisabled(false);
            });
    }

    function init() {
        els.numActual = byId('recNumeroActual');
        els.metaActual = byId('recMetaActual');
        els.esperaVal = byId('recEnEspera');
        els.llamadosVal = byId('recVecesLlamado');
        els.btnSiguiente = byId('btnSiguiente');
        els.btnRellamar = byId('btnRellamar');
        els.btnAtendido = byId('btnAtendido');
        els.tbody = byId('recHistorialBody');
        els.formManual = byId('formManualNumero');
        els.inputManual = byId('inputManualNumero');
        els.toasts = byId('toastContainer');

        if (els.btnSiguiente) {
            els.btnSiguiente.addEventListener('click', function () {
                postAction({ accion: 'siguiente' }, 'Llamando número {num} en pantalla.');
            });
        }
        if (els.btnRellamar) {
            els.btnRellamar.addEventListener('click', function () {
                var payload = { accion: 'rellamar' };
                if (currentRow && currentRow.id) {
                    payload.id = currentRow.id;
                }
                postAction(payload, 'Re-llamando número {num} en pantalla.');
            });
        }
        if (els.btnAtendido) {
            els.btnAtendido.addEventListener('click', function () {
                var payload = { accion: 'atendido' };
                if (currentRow && currentRow.id) {
                    payload.id = currentRow.id;
                }
                postAction(payload, 'Número {num} marcado como atendido.');
            });
        }
        if (els.formManual) {
            els.formManual.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var val = els.inputManual ? els.inputManual.value.trim() : '';
                if (!val) {
                    showToast('Ingrese un número para llamar.', 'error');
                    return;
                }
                postAction({ accion: 'llamar_numero', numero: val }, 'Llamando manualmente número {num}.');
                if (els.inputManual) { els.inputManual.value = ''; }
            });
        }
        if (els.tbody) {
            els.tbody.addEventListener('click', function (ev) {
                var target = ev.target;
                if (target && target.getAttribute && target.getAttribute('data-rellamar-id')) {
                    var id = parseInt(target.getAttribute('data-rellamar-id'), 10);
                    if (id > 0) {
                        postAction({ accion: 'rellamar', id: id }, 'Re-llamando número {num} en pantalla.');
                    }
                }
            });
        }

        refreshEstado();
        setInterval(refreshEstado, POLL_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
