/* =====================================================================
   CESFAM Chépica · Módulo Box / Enfermería
   Carga de planillas Excel/CSV RAYEN + Agenda de citaciones + Llamados
   ===================================================================== */
(function () {
    'use strict';

    var POLL_MS = 2500;
    var STORAGE_PROF_KEY = 'cesfam_turnos_prof_id';
    var STORAGE_FILTER_KEY = 'cesfam_turnos_filtro_prof_id';

    var state = {
        profesionales: [],
        citas: [],
        lastProfData: null,
        currentBoxCall: null
    };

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
        var m = String(mysqlDateTime).match(/(\d{2}:\d{2})(?::\d{2})?/);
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
        }, 4200);
    }

    function getSelectedFilterProfId() {
        return els.filtroProf ? (parseInt(els.filtroProf.value, 10) || 0) : 0;
    }

    function getSelectedManualProfId() {
        return els.selectProf ? (parseInt(els.selectProf.value, 10) || 0) : 0;
    }

    function findProfById(pid) {
        for (var i = 0; i < state.profesionales.length; i++) {
            if (parseInt(state.profesionales[i].id, 10) === pid) {
                return state.profesionales[i];
            }
        }
        return null;
    }

    /* ---------------- Actualización de selects de profesionales ---------------- */
    function rebuildProfesionalSelects(profesionales) {
        state.profesionales = profesionales || [];
        var prevFilter = getSelectedFilterProfId();
        var prevManual = getSelectedManualProfId();

        if (!prevFilter) {
            try { prevFilter = parseInt(window.localStorage.getItem(STORAGE_FILTER_KEY), 10) || 0; } catch (e) {}
        }
        if (!prevManual) {
            try { prevManual = parseInt(window.localStorage.getItem(STORAGE_PROF_KEY), 10) || 0; } catch (e) {}
        }

        if (els.filtroProf) {
            var htmlF = '<option value="0">— Todos los profesionales / agendas —</option>';
            for (var i = 0; i < state.profesionales.length; i++) {
                var p = state.profesionales[i];
                var count = (typeof p.total_citas !== 'undefined' && parseInt(p.total_citas, 10) > 0)
                    ? ' (' + parseInt(p.total_citas, 10) + ')'
                    : '';
                var sel = (parseInt(p.id, 10) === prevFilter) ? ' selected' : '';
                htmlF += '<option value="' + escapeHtml(p.id) + '"' + sel + '>' +
                         escapeHtml(p.nombre + ' — ' + p.especialidad_o_box + count) +
                         '</option>';
            }
            els.filtroProf.innerHTML = htmlF;
        }

        if (els.selectProf) {
            var htmlM = '<option value="">— Seleccione profesional o box —</option>';
            for (var j = 0; j < state.profesionales.length; j++) {
                var pm = state.profesionales[j];
                var selM = (parseInt(pm.id, 10) === prevManual) ? ' selected' : '';
                htmlM += '<option value="' + escapeHtml(pm.id) + '"' + selM + '>' +
                         escapeHtml(pm.nombre + ' — ' + pm.especialidad_o_box) +
                         '</option>';
            }
            els.selectProf.innerHTML = htmlM;
        }
    }

    /* ---------------- Renderizado de agenda de citaciones ---------------- */
    function renderAgenda() {
        if (!els.agendaBody) {
            return;
        }
        var total = state.citas.length;
        if (els.agendaBadge) {
            els.agendaBadge.textContent = total === 1 ? '1 cita' : total + ' citas';
        }

        if (total === 0) {
            els.agendaBody.innerHTML =
                '<tr><td colspan="5" class="muted">No hay citas cargadas para este filtro. Suba una planilla Excel (.xlsx) o CSV de RAYEN arriba.</td></tr>';
            return;
        }

        var html = '';
        for (var i = 0; i < total; i++) {
            var c = state.citas[i];
            var st = c.estado_llamado || 'pendiente';
            var ver = parseInt(c.version_llamado, 10) || 0;
            var rowClass = '';
            var badgeClass = 'badge-pendiente';
            var badgeText = 'Pendiente';

            if (st === 'llamado') {
                rowClass = ' class="agenda-row-llamado"';
                badgeClass = 'badge-llamado';
                badgeText = ver > 1 ? 'Llamando ×' + ver : 'Llamando';
            } else if (st === 'atendido') {
                rowClass = ' class="agenda-row-atendido"';
                badgeClass = 'badge-atendido';
                badgeText = 'Atendido';
            }

            var subInfo = [];
            if (c.rut) { subInfo.push('RUT ' + c.rut); }
            if (c.tipo_atencion) { subInfo.push(c.tipo_atencion); }
            if (c.fecha_cita) { subInfo.push(c.fecha_cita); }

            html += '<tr' + rowClass + '>';
            html += '<td><span class="agenda-hora">' + escapeHtml(c.hora_cita) + '</span></td>';
            html += '<td><strong>' + escapeHtml(c.paciente) + '</strong>' +
                    (subInfo.length > 0 ? '<br><span class="muted" style="font-size:12px;">' + escapeHtml(subInfo.join(' · ')) + '</span>' : '') +
                    '</td>';
            html += '<td>' + escapeHtml(c.especialidad_o_box) +
                    '<br><span class="muted" style="font-size:12px;">' + escapeHtml(c.profesional_nombre) + '</span></td>';
            html += '<td><span class="badge ' + badgeClass + '">' + escapeHtml(badgeText) + '</span></td>';
            html += '<td><div class="agenda-actions">';

            if (st === 'pendiente') {
                html += '<button type="button" class="btn btn-primary btn-sm" data-llamar-cita="' + escapeHtml(c.id) + '">Llamar</button>';
            } else if (st === 'llamado') {
                html += '<button type="button" class="btn btn-warning btn-sm" data-rellamar-cita="' + escapeHtml(c.id) + '">Re-llamar</button>';
                html += '<button type="button" class="btn btn-success btn-sm" data-atender-cita="' + escapeHtml(c.id) + '">Atendido</button>';
            } else {
                html += '<button type="button" class="btn btn-secondary btn-sm" data-rellamar-cita="' + escapeHtml(c.id) + '">Re-llamar</button>';
            }

            html += '</div></td>';
            html += '</tr>';
        }
        els.agendaBody.innerHTML = html;
    }

    function loadCitas() {
        var pid = getSelectedFilterProfId();
        var q = els.buscarCita ? els.buscarCita.value.trim() : '';
        var url = 'api/citas.php?profesional_id=' + encodeURIComponent(String(pid)) +
                  '&q=' + encodeURIComponent(q) +
                  '&_t=' + (new Date().getTime());

        window.fetch(url, { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    state.citas = data.citas || [];
                    if (data.profesionales) {
                        rebuildProfesionalSelects(data.profesionales);
                    }
                    renderAgenda();
                }
            })
            .catch(function () {});
    }

    /* ---------------- Renderizado de llamado actual e historial ---------------- */
    function findActiveCall(profData) {
        if (!profData) {
            return null;
        }
        var filterPid = getSelectedFilterProfId();
        var activos = profData.activos_box || [];
        if (filterPid > 0) {
            for (var i = activos.length - 1; i >= 0; i--) {
                if (parseInt(activos[i].profesional_id, 10) === filterPid) {
                    return activos[i];
                }
            }
            return null;
        }
        return profData.actual || null;
    }

    function renderEstado(profData) {
        state.lastProfData = profData;
        var active = findActiveCall(profData);
        state.currentBoxCall = active;

        if (active) {
            var ver = parseInt(active.version_llamado, 10) || 1;
            var displayRef = active.hora_cita ? active.hora_cita : (active.numero ? 'N° ' + active.numero : '--');
            if (els.curHora) { els.curHora.textContent = displayRef; }
            if (els.curPaciente) { els.curPaciente.textContent = active.paciente; }
            if (els.curMeta) {
                els.curMeta.textContent = active.especialidad_o_box + ' · ' + active.profesional_nombre +
                    ' · Llamado #' + ver + ' (' + formatHora(active.llamado_en) + ')';
            }
            if (els.btnRellamar) { els.btnRellamar.disabled = false; }
            if (els.btnAtendido) { els.btnAtendido.disabled = false; }
        } else {
            if (els.curHora) { els.curHora.textContent = '--:--'; }
            if (els.curPaciente) { els.curPaciente.textContent = 'Sin paciente en llamado'; }
            if (els.curMeta) {
                els.curMeta.textContent = 'Haga clic en "Llamar" en una cita o use el formulario manual.';
            }
            if (els.btnRellamar) { els.btnRellamar.disabled = true; }
            if (els.btnAtendido) { els.btnAtendido.disabled = true; }
        }

        var rows = [];
        if (profData && profData.actual) {
            rows.push(profData.actual);
        }
        if (profData && profData.ultimos) {
            for (var i = 0; i < profData.ultimos.length; i++) {
                rows.push(profData.ultimos[i]);
            }
        }

        if (els.tbody) {
            var html = '';
            if (rows.length === 0) {
                html = '<tr><td colspan="5" class="muted">Aún no hay llamados de pacientes registrados.</td></tr>';
            } else {
                var limit = Math.min(rows.length, 6);
                for (var j = 0; j < limit; j++) {
                    var r = rows[j];
                    var badgeClass = r.estado === 'llamado' ? 'badge-llamado' : 'badge-atendido';
                    var ref = r.hora_cita ? r.hora_cita : (r.numero || '--');
                    html += '<tr>';
                    html += '<td><strong>' + escapeHtml(ref) + '</strong></td>';
                    html += '<td>' + escapeHtml(r.paciente) + '</td>';
                    html += '<td>' + escapeHtml(r.especialidad_o_box) + '<br><span class="muted" style="font-size:12px;">' + escapeHtml(r.profesional_nombre) + '</span></td>';
                    html += '<td><span class="badge ' + badgeClass + '">' + escapeHtml(r.estado) + '</span> · ×' + escapeHtml(r.version_llamado) + '</td>';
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
                    renderEstado(data.profesionales);
                }
            })
            .catch(function () {});
    }

    function postCallAction(payload, onSuccess) {
        window.fetch('api/llamar_paciente.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    showToast((data && data.error) ? data.error : 'No se pudo completar la acción.', 'error');
                } else {
                    if (onSuccess) { onSuccess(data.llamado); }
                    refreshEstado();
                    loadCitas();
                }
            })
            .catch(function () {
                showToast('Error de conexión con el servidor.', 'error');
            });
    }

    /* ---------------- Importación de planillas Excel / CSV ---------------- */
    function handleUploadCitas(ev) {
        ev.preventDefault();
        if (!els.inputFiles || !els.inputFiles.files || els.inputFiles.files.length === 0) {
            showToast('Seleccione al menos un archivo .xlsx, .xls o .csv.', 'error');
            return;
        }

        var fd = new FormData();
        for (var i = 0; i < els.inputFiles.files.length; i++) {
            fd.append('archivos[]', els.inputFiles.files[i]);
        }
        if (els.chkReemplazar && els.chkReemplazar.checked) {
            fd.append('reemplazar', '1');
        }

        if (els.btnSubir) {
            els.btnSubir.disabled = true;
            els.btnSubir.textContent = 'Cargando...';
        }

        window.fetch('api/importar_citas.php', {
            method: 'POST',
            body: fd
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    showToast((data && data.error) ? data.error : 'Error al importar planillas.', 'error');
                } else {
                    var msg = 'Planilla(s) cargadas: ' + data.citas_cargadas + ' nueva(s)';
                    if (data.citas_actualizadas > 0) {
                        msg += ', ' + data.citas_actualizadas + ' actualizada(s)';
                    }
                    if (data.profesionales_nuevos > 0) {
                        msg += ' · ' + data.profesionales_nuevos + ' profesional(es) nuevo(s)';
                    }
                    showToast(msg, 'success');
                    els.inputFiles.value = '';
                    if (els.chkReemplazar) { els.chkReemplazar.checked = false; }
                    if (data.profesionales) {
                        rebuildProfesionalSelects(data.profesionales);
                    }
                    loadCitas();
                }
            })
            .catch(function () {
                showToast('Error de red al subir la planilla.', 'error');
            })
            .then(function () {
                if (els.btnSubir) {
                    els.btnSubir.disabled = false;
                    els.btnSubir.textContent = 'Cargar planilla(s)';
                }
            });
    }

    function init() {
        els.formUpload = byId('formUploadCitas');
        els.inputFiles = byId('inputExcelCitas');
        els.chkReemplazar = byId('chkReemplazarAgenda');
        els.btnSubir = byId('btnSubirCitas');
        els.btnLimpiar = byId('btnLimpiarAgenda');

        els.filtroProf = byId('filtroProfesionalAgenda');
        els.buscarCita = byId('inputBuscarCita');
        els.agendaBadge = byId('agendaCountBadge');
        els.agendaBody = byId('agendaCitasBody');

        els.btnAbrirEditorBox = byId('btnAbrirEditorBox');
        els.formEditarBox = byId('formEditarBox');
        els.editorBoxLabel = byId('editorBoxLabel');
        els.inputNombreBox = byId('inputNombreBox');
        els.btnCancelarEditorBox = byId('btnCancelarEditorBox');

        els.formManual = byId('formLlamarPaciente');
        els.selectProf = byId('selectProfesional');
        els.inputHora = byId('inputHoraCita');
        els.inputNumero = byId('inputNumeroTurno');
        els.inputPaciente = byId('inputNombrePaciente');
        els.btnLlamar = byId('btnLlamarPaciente');
        els.btnRellamar = byId('btnRellamarPaciente');
        els.btnAtendido = byId('btnAtendidoPaciente');

        els.curHora = byId('boxCurHora');
        els.curPaciente = byId('boxCurPaciente');
        els.curMeta = byId('boxCurMeta');
        els.tbody = byId('boxHistorialBody');
        els.toasts = byId('toastContainer');

        // Restaurar filtro y profesional manual desde localStorage
        try {
            var savedFilter = window.localStorage.getItem(STORAGE_FILTER_KEY);
            if (savedFilter && els.filtroProf) {
                els.filtroProf.value = savedFilter;
            }
            var savedProf = window.localStorage.getItem(STORAGE_PROF_KEY);
            if (savedProf && els.selectProf) {
                els.selectProf.value = savedProf;
            }
        } catch (e) {}

        if (els.formUpload) {
            els.formUpload.addEventListener('submit', handleUploadCitas);
        }

        if (els.btnLimpiar) {
            els.btnLimpiar.addEventListener('click', function () {
                if (!window.confirm('¿Desea limpiar todas las citas cargadas en la agenda?')) {
                    return;
                }
                window.fetch('api/citas.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ accion: 'limpiar' })
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.ok) {
                            showToast('Agenda limpiada.', 'success');
                            loadCitas();
                        } else {
                            showToast((data && data.error) ? data.error : 'No se pudo limpiar la agenda.', 'error');
                        }
                    })
                    .catch(function () {
                        showToast('Error de conexión.', 'error');
                    });
            });
        }

        if (els.filtroProf) {
            els.filtroProf.addEventListener('change', function () {
                try { window.localStorage.setItem(STORAGE_FILTER_KEY, els.filtroProf.value); } catch (e) {}
                if (els.formEditarBox) { els.formEditarBox.classList.remove('is-open'); }
                loadCitas();
                if (state.lastProfData) {
                    renderEstado(state.lastProfData);
                }
            });
        }

        var searchTimer = null;
        if (els.buscarCita) {
            els.buscarCita.addEventListener('input', function () {
                if (searchTimer) { clearTimeout(searchTimer); }
                searchTimer = setTimeout(loadCitas, 250);
            });
        }

        if (els.btnAbrirEditorBox) {
            els.btnAbrirEditorBox.addEventListener('click', function () {
                var pid = getSelectedFilterProfId();
                if (!pid) {
                    showToast('Primero seleccione un profesional en el filtro.', 'error');
                    return;
                }
                var prof = findProfById(pid);
                if (!prof) {
                    showToast('Profesional no encontrado.', 'error');
                    return;
                }
                if (els.editorBoxLabel) {
                    els.editorBoxLabel.textContent = 'Box / Agenda en TV para ' + prof.nombre + ':';
                }
                if (els.inputNombreBox) {
                    els.inputNombreBox.value = prof.especialidad_o_box || '';
                    els.inputNombreBox.focus();
                }
                if (els.formEditarBox) {
                    els.formEditarBox.classList.add('is-open');
                }
            });
        }

        if (els.btnCancelarEditorBox) {
            els.btnCancelarEditorBox.addEventListener('click', function () {
                if (els.formEditarBox) { els.formEditarBox.classList.remove('is-open'); }
            });
        }

        if (els.formEditarBox) {
            els.formEditarBox.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var pid = getSelectedFilterProfId();
                var nuevoBox = els.inputNombreBox ? els.inputNombreBox.value.trim() : '';
                if (!pid || !nuevoBox) {
                    return;
                }
                window.fetch('api/citas.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        accion: 'actualizar_box',
                        profesional_id: pid,
                        especialidad_o_box: nuevoBox
                    })
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.ok) {
                            showToast('Nombre de box actualizado para la TV.', 'success');
                            els.formEditarBox.classList.remove('is-open');
                            loadCitas();
                            refreshEstado();
                        } else {
                            showToast((data && data.error) ? data.error : 'No se pudo actualizar.', 'error');
                        }
                    })
                    .catch(function () {
                        showToast('Error de conexión.', 'error');
                    });
            });
        }

        // Acciones en 1 clic sobre la tabla de agenda
        if (els.agendaBody) {
            els.agendaBody.addEventListener('click', function (ev) {
                var target = ev.target;
                if (!target || !target.getAttribute) { return; }

                var llamarCitaId = target.getAttribute('data-llamar-cita');
                if (llamarCitaId) {
                    postCallAction({ accion: 'llamar', cita_id: parseInt(llamarCitaId, 10) }, function (ll) {
                        showToast('Llamando cita ' + (ll ? ll.hora_cita : '') + ' en TV (voz anunciará el nombre).', 'success');
                    });
                    return;
                }

                var rellamarCitaId = target.getAttribute('data-rellamar-cita');
                if (rellamarCitaId) {
                    postCallAction({ accion: 'rellamar', cita_id: parseInt(rellamarCitaId, 10) }, function (ll) {
                        showToast('Re-llamando cita ' + (ll ? ll.hora_cita : '') + ' en TV.', 'success');
                    });
                    return;
                }

                var atenderCitaId = target.getAttribute('data-atender-cita');
                if (atenderCitaId) {
                    postCallAction({ accion: 'atendido', cita_id: parseInt(atenderCitaId, 10) }, function () {
                        showToast('Cita marcada como atendida.', 'success');
                    });
                }
            });
        }

        // Selector manual de profesional
        if (els.selectProf) {
            els.selectProf.addEventListener('change', function () {
                try { window.localStorage.setItem(STORAGE_PROF_KEY, els.selectProf.value); } catch (e) {}
            });
        }

        // Formulario manual rápido
        if (els.formManual) {
            els.formManual.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var profId = getSelectedManualProfId();
                var horaCita = els.inputHora ? els.inputHora.value.trim() : '';
                var numero = els.inputNumero ? els.inputNumero.value.trim() : '';
                var paciente = els.inputPaciente ? els.inputPaciente.value.trim() : '';

                if (!profId) {
                    showToast('Seleccione un profesional o box.', 'error');
                    return;
                }
                if (!horaCita) {
                    showToast('Ingrese la hora de la cita.', 'error');
                    return;
                }
                if (!paciente) {
                    showToast('Ingrese el nombre del paciente.', 'error');
                    return;
                }

                postCallAction({
                    accion: 'llamar',
                    profesional_id: profId,
                    hora_cita: horaCita,
                    numero: numero,
                    paciente: paciente
                }, function (ll) {
                    showToast('Llamando cita ' + (ll ? ll.hora_cita : horaCita) + ' en TV (voz anunciará el nombre).', 'success');
                });
            });
        }

        // Botones del panel "Llamado actual"
        if (els.btnRellamar) {
            els.btnRellamar.addEventListener('click', function () {
                if (state.currentBoxCall && state.currentBoxCall.id) {
                    postCallAction({ accion: 'rellamar', id: state.currentBoxCall.id }, function (ll) {
                        showToast('Re-llamando cita ' + (ll ? (ll.hora_cita || ll.numero) : '') + ' en TV.', 'success');
                    });
                }
            });
        }

        if (els.btnAtendido) {
            els.btnAtendido.addEventListener('click', function () {
                if (state.currentBoxCall && state.currentBoxCall.id) {
                    postCallAction({ accion: 'atendido', id: state.currentBoxCall.id }, function () {
                        showToast('Llamado marcado como atendido.', 'success');
                    });
                }
            });
        }

        // Re-llamar desde historial inferior
        if (els.tbody) {
            els.tbody.addEventListener('click', function (ev) {
                var target = ev.target;
                if (target && target.getAttribute && target.getAttribute('data-rellamar-id')) {
                    var id = parseInt(target.getAttribute('data-rellamar-id'), 10);
                    if (id > 0) {
                        postCallAction({ accion: 'rellamar', id: id }, function (ll) {
                            showToast('Re-llamando cita ' + (ll ? (ll.hora_cita || ll.numero) : '') + ' en TV.', 'success');
                        });
                    }
                }
            });
        }

        loadCitas();
        refreshEstado();
        setInterval(refreshEstado, POLL_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
