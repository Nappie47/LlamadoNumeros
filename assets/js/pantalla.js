/* =====================================================================
   CESFAM Chépica · Pantalla de TV (Polling AJAX + Cola de voz TTS)
   Compatible con navegadores de escritorio y Smart TV.
   ===================================================================== */
(function () {
    'use strict';

    var POLL_MS = 1500;
    var SPEECH_WATCHDOG_MS = 14000;

    var state = {
        initialized: false,
        inFlight: false,
        seenKeys: {},
        audioUnlocked: false,
        muted: false,
        speaking: false,
        speechQueue: [],
        selectedVoice: null,
        audioCtx: null,
        watchdogTimer: null,
        flashTimers: { corr: null, prof: null }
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
        if (!mysqlDateTime) {
            return '--:--';
        }
        var m = String(mysqlDateTime).match(/(\d{2}:\d{2})(?::\d{2})?/);
        return m ? m[1] : String(mysqlDateTime);
    }

    function updateClock() {
        var now = new Date();
        var hh = String(now.getHours());
        var mm = String(now.getMinutes());
        var ss = String(now.getSeconds());
        if (hh.length < 2) { hh = '0' + hh; }
        if (mm.length < 2) { mm = '0' + mm; }
        if (ss.length < 2) { ss = '0' + ss; }

        if (els.clockTime) {
            els.clockTime.textContent = hh + ':' + mm + ':' + ss;
        }
        if (els.clockDate) {
            try {
                els.clockDate.textContent = now.toLocaleDateString('es-CL', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                });
            } catch (e) {
                els.clockDate.textContent = now.toDateString();
            }
        }
    }

    function setConnectionStatus(ok, text) {
        if (els.connDot) {
            if (ok) {
                els.connDot.classList.remove('is-offline');
            } else {
                els.connDot.classList.add('is-offline');
            }
        }
        if (els.connText) {
            els.connText.textContent = text;
        }
    }

    /* ---------------- Selección fija de voz: Google español [es-ES] ---------------- */
    function normalizeLang(lang) {
        return String(lang || '').toLowerCase().replace(/_/g, '-');
    }

    function loadSpanishVoice() {
        if (!('speechSynthesis' in window)) {
            return null;
        }
        var voices = window.speechSynthesis.getVoices() || [];
        var i;
        var v;
        var name;
        var lang;

        // 1. Exacta: Google español [es-ES]
        for (i = 0; i < voices.length; i++) {
            v = voices[i];
            if (!v) { continue; }
            name = String(v.name || '').toLowerCase();
            lang = normalizeLang(v.lang);
            if (name === 'google español' && lang === 'es-es') {
                state.selectedVoice = v;
                return v;
            }
        }

        // 2. Cualquier voz Google en es-ES
        for (i = 0; i < voices.length; i++) {
            v = voices[i];
            if (!v) { continue; }
            name = String(v.name || '').toLowerCase();
            lang = normalizeLang(v.lang);
            if (name.indexOf('google') !== -1 && lang === 'es-es') {
                state.selectedVoice = v;
                return v;
            }
        }

        // 3. Respaldo si el navegador no incluye Google español
        var fallbacks = ['es-es', 'es-cl'];
        for (var f = 0; f < fallbacks.length; f++) {
            for (i = 0; i < voices.length; i++) {
                v = voices[i];
                if (v && normalizeLang(v.lang) === fallbacks[f]) {
                    state.selectedVoice = v;
                    return v;
                }
            }
        }
        for (i = 0; i < voices.length; i++) {
            v = voices[i];
            if (v && normalizeLang(v.lang).indexOf('es') === 0) {
                state.selectedVoice = v;
                return v;
            }
        }

        return null;
    }

    /* ---------------- Timbre suave (Web Audio API) ---------------- */
    function ensureAudioContext() {
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return null;
        }
        if (!state.audioCtx) {
            try {
                state.audioCtx = new AudioCtx();
            } catch (e) {
                return null;
            }
        }
        if (state.audioCtx && state.audioCtx.state === 'suspended') {
            try {
                state.audioCtx.resume();
            } catch (e) {}
        }
        return state.audioCtx;
    }

    function playChime(doneCallback) {
        var ctx = ensureAudioContext();
        if (!ctx) {
            if (doneCallback) { setTimeout(doneCallback, 120); }
            return;
        }
        try {
            var now = ctx.currentTime;
            var notes = [
                { freq: 659.25, start: 0.00, dur: 0.22 }, // E5
                { freq: 880.00, start: 0.20, dur: 0.34 }  // A5
            ];
            for (var i = 0; i < notes.length; i++) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(notes[i].freq, now + notes[i].start);
                gain.gain.setValueAtTime(0.0001, now + notes[i].start);
                gain.gain.exponentialRampToValueAtTime(0.16, now + notes[i].start + 0.025);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + notes[i].start + notes[i].dur);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + notes[i].start);
                osc.stop(now + notes[i].start + notes[i].dur + 0.02);
            }
            if (doneCallback) {
                setTimeout(doneCallback, 580);
            }
        } catch (e) {
            if (doneCallback) { setTimeout(doneCallback, 100); }
        }
    }

    /* ---------------- Expansión natural para voz ---------------- */
    function expandClinicalText(text) {
        var s = String(text || '');
        s = s.replace(/·/g, ', ');
        s = s.replace(/\bDra\.\s*/gi, 'Doctora ');
        s = s.replace(/\bDr\.\s*/gi, 'Doctor ');
        s = s.replace(/\bEnf\.\s*/gi, 'Enfermera ');
        s = s.replace(/\bMat\.\s*/gi, 'Matrona ');
        s = s.replace(/\bNut\.\s*/gi, 'Nutricionista ');
        s = s.replace(/\bKlgo\.\s*/gi, 'Kinesiólogo ');
        s = s.replace(/\bKlga\.\s*/gi, 'Kinesióloga ');
        s = s.replace(/\bPs\.\s*/gi, 'Psicología ');
        s = s.replace(/\bOdont\.\s*/gi, 'Odontología ');
        s = s.replace(/\bTENS\b/gi, 'Tens');
        s = s.replace(/\s+/g, ' ').trim();
        return s;
    }

    function buildCorrelativoSpeech(item) {
        var isRecall = (parseInt(item.version_llamado, 10) || 1) > 1;
        var prefix = isRecall ? 'Nuevo llamado. ' : 'Atención. ';
        return prefix + 'Número ' + item.numero + '. Por favor, acercarse a recepción.';
    }

    function toTitleCaseEs(text) {
        var s = String(text || '').trim().toLowerCase();
        if (!s) {
            return '';
        }
        var lowerWords = { 'de': true, 'del': true, 'la': true, 'las': true, 'los': true, 'y': true, 'o': true, 'en': true };
        var parts = s.split(/\s+/);
        for (var i = 0; i < parts.length; i++) {
            var word = parts[i];
            if (!word) { continue; }
            if (i > 0 && lowerWords[word]) {
                parts[i] = word;
            } else {
                parts[i] = word.charAt(0).toUpperCase() + word.slice(1);
            }
        }
        return parts.join(' ');
    }

    function formatHoraParaVoz(horaStr) {
        var s = String(horaStr || '').trim();
        var m = s.match(/^(\d{1,2}):(\d{2})/);
        if (!m) {
            return '';
        }
        var h = parseInt(m[1], 10);
        var min = parseInt(m[2], 10);
        var art = (h === 1) ? 'la ' : 'las ';
        if (min === 0) {
            return art + h + (h === 1 ? ' hora' : ' horas');
        }
        return art + h + ' con ' + min + ' minutos';
    }

    function buildProfesionalSpeech(item) {
        var isRecall = (parseInt(item.version_llamado, 10) || 1) > 1;
        var prefix = isRecall ? 'Nuevo llamado. ' : 'Atención. ';
        var box = expandClinicalText(toTitleCaseEs(item.especialidad_o_box));
        var prof = expandClinicalText(toTitleCaseEs(item.profesional_nombre));
        var paciente = toTitleCaseEs(item.paciente);
        var horaVoz = formatHoraParaVoz(item.hora_cita);
        var numero = String(item.numero || '').replace('-', ' ').trim();

        var refCita = '';
        if (horaVoz) {
            refCita = 'Cita de ' + horaVoz + '. ';
        } else if (numero) {
            refCita = 'Número ' + numero + '. ';
        }

        return prefix +
            refCita +
            'Paciente ' + paciente + '. ' +
            'Pasar a ' + box + ', con ' + prof + '.';
    }

    /* ---------------- Cola FIFO de voz ---------------- */
    function updateAudioUI() {
        if (!els.audioChip) {
            return;
        }
        els.audioChip.classList.remove('is-pending', 'is-active', 'is-muted');
        if (!state.audioUnlocked) {
            els.audioChip.classList.add('is-pending');
            els.audioChip.textContent = 'Activar audio';
        } else if (state.muted) {
            els.audioChip.classList.add('is-muted');
            els.audioChip.textContent = 'Audio silenciado';
        } else {
            els.audioChip.classList.add('is-active');
            var q = state.speechQueue.length;
            els.audioChip.textContent = (state.speaking || q > 0)
                ? 'Anunciando (' + (q + (state.speaking ? 1 : 0)) + ')'
                : 'Audio activo';
        }
    }

    function clearWatchdog() {
        if (state.watchdogTimer) {
            clearTimeout(state.watchdogTimer);
            state.watchdogTimer = null;
        }
    }

    function finishCurrentSpeech() {
        clearWatchdog();
        state.speaking = false;
        updateAudioUI();
        setTimeout(processSpeechQueue, 350);
    }

    function enqueueSpeech(text) {
        if (!state.audioUnlocked || state.muted) {
            return;
        }
        if (!('speechSynthesis' in window)) {
            playChime(null);
            return;
        }
        state.speechQueue.push(String(text));
        updateAudioUI();
        if (!state.speaking) {
            processSpeechQueue();
        }
    }

    function processSpeechQueue() {
        if (state.speaking || state.muted || !state.audioUnlocked) {
            return;
        }
        if (state.speechQueue.length === 0) {
            updateAudioUI();
            return;
        }

        var text = state.speechQueue.shift();
        state.speaking = true;
        updateAudioUI();

        playChime(function () {
            if (state.muted || !('speechSynthesis' in window)) {
                finishCurrentSpeech();
                return;
            }
            try {
                var utter = new SpeechSynthesisUtterance(text);
                var voice = state.selectedVoice || loadSpanishVoice();
                if (voice) {
                    utter.voice = voice;
                    utter.lang = voice.lang;
                } else {
                    utter.lang = 'es-ES';
                }
                utter.rate = 0.94;
                utter.pitch = 1.0;
                utter.volume = 1.0;

                var finished = false;
                var done = function () {
                    if (finished) { return; }
                    finished = true;
                    finishCurrentSpeech();
                };

                utter.onend = done;
                utter.onerror = done;

                clearWatchdog();
                state.watchdogTimer = setTimeout(function () {
                    try { window.speechSynthesis.cancel(); } catch (e) {}
                    done();
                }, SPEECH_WATCHDOG_MS);

                window.speechSynthesis.speak(utter);
            } catch (e) {
                finishCurrentSpeech();
            }
        });
    }

    function requestFullscreen() {
        var docEl = document.documentElement;
        var fn = docEl.requestFullscreen ||
                 docEl.webkitRequestFullscreen ||
                 docEl.mozRequestFullScreen ||
                 docEl.msRequestFullscreen;
        if (fn) {
            try {
                var res = fn.call(docEl);
                if (res && typeof res.catch === 'function') {
                    res.catch(function () {});
                }
            } catch (e) {}
        }
    }

    function toggleFullscreen() {
        var fsEl = document.fullscreenElement ||
                   document.webkitFullscreenElement ||
                   document.mozFullScreenElement ||
                   document.msFullscreenElement;
        if (!fsEl) {
            requestFullscreen();
        } else {
            var exitFn = document.exitFullscreen ||
                         document.webkitExitFullscreen ||
                         document.mozCancelFullScreen ||
                         document.msExitFullscreen;
            if (exitFn) {
                try { exitFn.call(document); } catch (e) {}
            }
        }
    }

    function unlockAudio(withFullscreen) {
        state.audioUnlocked = true;
        state.muted = false;
        ensureAudioContext();
        loadSpanishVoice();

        if (els.overlay) {
            els.overlay.classList.add('is-hidden');
        }
        if (withFullscreen) {
            requestFullscreen();
        }
        updateAudioUI();
        enqueueSpeech('Audio activado. Pantalla de llamado de turnos de CESFAM Chépica lista.');
    }

    /* ---------------- Animación de llamado ---------------- */
    function triggerFlash(key, el) {
        if (!el) { return; }
        if (state.flashTimers[key]) {
            clearTimeout(state.flashTimers[key]);
        }
        el.classList.remove('is-flashing');
        void el.offsetWidth; // reinicia animación CSS
        el.classList.add('is-flashing');
        state.flashTimers[key] = setTimeout(function () {
            el.classList.remove('is-flashing');
        }, 3200);
    }

    /* ---------------- Renderizado de pantalla ---------------- */
    function renderCorrelativo(corr) {
        var actual = corr && corr.actual ? corr.actual : null;
        var ultimos = corr && corr.ultimos ? corr.ultimos : [];
        var enEspera = corr && typeof corr.en_espera !== 'undefined' ? corr.en_espera : 0;

        if (els.corrEspera) {
            els.corrEspera.textContent = enEspera === 1 ? '1 en espera' : enEspera + ' en espera';
        }

        if (actual) {
            if (els.corrNumero) { els.corrNumero.textContent = actual.numero; }
            var ver = parseInt(actual.version_llamado, 10) || 1;
            if (els.corrRecall) {
                if (ver > 1) {
                    els.corrRecall.textContent = 'RE-LLAMADO #' + ver;
                    els.corrRecall.classList.add('is-visible');
                } else {
                    els.corrRecall.classList.remove('is-visible');
                }
            }
            if (els.corrFoot) {
                els.corrFoot.textContent = 'Acercarse a recepción · Llamado a las ' + formatHora(actual.actualizado_en);
            }
        } else {
            if (els.corrNumero) { els.corrNumero.textContent = '--'; }
            if (els.corrRecall) { els.corrRecall.classList.remove('is-visible'); }
            if (els.corrFoot) { els.corrFoot.textContent = 'En espera de próximo llamado en recepción'; }
        }

        if (els.corrList) {
            var html = '';
            var maxRows = 5;
            if (ultimos.length === 0) {
                html = '<li class="tv-hist-row is-empty">Sin llamados anteriores registrados</li>';
            } else {
                var limit = Math.min(ultimos.length, maxRows);
                for (var i = 0; i < limit; i++) {
                    var row = ultimos[i];
                    var rowVer = parseInt(row.version_llamado, 10) || 1;
                    var isAct = row.estado === 'llamado';
                    html += '<li class="tv-hist-row' + (isAct ? ' is-active' : '') + '">';
                    html += '<span class="tv-hist-num">' + escapeHtml(row.numero) + '</span>';
                    html += '<div class="tv-hist-main">';
                    html += '<div class="tv-hist-patient">Recepción / SOME</div>';
                    html += '<div class="tv-hist-sub">' + (rowVer > 1 ? 'Llamado ' + rowVer + ' veces' : 'Turno correlativo') + '</div>';
                    html += '</div>';
                    html += '<div class="tv-hist-meta">';
                    html += '<span class="tv-hist-time">' + escapeHtml(formatHora(row.actualizado_en)) + '</span>';
                    html += '<span class="tv-hist-status">' + (isAct ? 'En llamado' : 'Atendido') + '</span>';
                    html += '</div>';
                    html += '</li>';
                }
            }
            els.corrList.innerHTML = html;
        }
    }

    function renderProfesionales(profData) {
        var actual = profData && profData.actual ? profData.actual : null;
        var ultimos = profData && profData.ultimos ? profData.ultimos : [];
        var activos = profData && profData.activos_box ? profData.activos_box : [];

        if (els.profCount) {
            var n = activos.length;
            els.profCount.textContent = n === 1 ? '1 llamado activo' : n + ' llamados activos';
        }

        if (actual) {
            var horaMostrar = actual.hora_cita ? actual.hora_cita : (actual.numero ? actual.numero : '--:--');
            if (els.profHoraCita) { els.profHoraCita.textContent = horaMostrar; }
            if (els.profTurnoBadge) {
                if (actual.hora_cita && actual.numero) {
                    els.profTurnoBadge.textContent = 'Cita programada · Turno ' + actual.numero;
                } else if (actual.hora_cita) {
                    els.profTurnoBadge.textContent = 'Cita programada';
                } else {
                    els.profTurnoBadge.textContent = 'Turno de atención';
                }
            }
            if (els.profBox) { els.profBox.textContent = actual.especialidad_o_box; }
            if (els.profDoctor) { els.profDoctor.textContent = actual.profesional_nombre; }

            var ver = parseInt(actual.version_llamado, 10) || 1;
            if (els.profRecall) {
                if (ver > 1) {
                    els.profRecall.textContent = 'RE-LLAMADO #' + ver;
                    els.profRecall.classList.add('is-visible');
                } else {
                    els.profRecall.classList.remove('is-visible');
                }
            }
        } else {
            if (els.profHoraCita) { els.profHoraCita.textContent = '--:--'; }
            if (els.profTurnoBadge) { els.profTurnoBadge.textContent = 'Esperando llamado'; }
            if (els.profBox) { els.profBox.textContent = 'Box de atención'; }
            if (els.profDoctor) { els.profDoctor.textContent = 'Esperando próximo llamado de profesional'; }
            if (els.profRecall) { els.profRecall.classList.remove('is-visible'); }
        }

        if (els.profList) {
            var html = '';
            var maxRows = 5;
            if (ultimos.length === 0) {
                html = '<li class="tv-hist-row is-empty">Sin llamados de box registrados</li>';
            } else {
                var limit = Math.min(ultimos.length, maxRows);
                for (var i = 0; i < limit; i++) {
                    var row = ultimos[i];
                    var isAct = row.estado === 'llamado';
                    var rowRef = row.hora_cita ? row.hora_cita : (row.numero ? row.numero : '--');
                    html += '<li class="tv-hist-row' + (isAct ? ' is-active' : '') + '">';
                    html += '<span class="tv-hist-num">' + escapeHtml(rowRef) + '</span>';
                    html += '<div class="tv-hist-main">';
                    html += '<div class="tv-hist-patient">' + escapeHtml(row.especialidad_o_box) + '</div>';
                    html += '<div class="tv-hist-sub">' + escapeHtml(row.profesional_nombre) + '</div>';
                    html += '</div>';
                    html += '<div class="tv-hist-meta">';
                    html += '<span class="tv-hist-status">' + (isAct ? 'Llamando' : 'Atendido') + '</span>';
                    html += '</div>';
                    html += '</li>';
                }
            }
            els.profList.innerHTML = html;
        }
    }

    function detectAndAnnounce(data) {
        var corrActual = data.correlativo && data.correlativo.actual ? data.correlativo.actual : null;
        var activosBox = data.profesionales && data.profesionales.activos_box ? data.profesionales.activos_box : [];
        var profActual = data.profesionales && data.profesionales.actual ? data.profesionales.actual : null;

        if (!state.initialized) {
            // Registrar estado inicial sin reproducir anuncios históricos
            if (corrActual && corrActual.event_key) {
                state.seenKeys[corrActual.event_key] = true;
            }
            for (var i = 0; i < activosBox.length; i++) {
                if (activosBox[i] && activosBox[i].event_key) {
                    state.seenKeys[activosBox[i].event_key] = true;
                }
            }
            if (profActual && profActual.event_key) {
                state.seenKeys[profActual.event_key] = true;
            }
            state.initialized = true;
            return;
        }

        // 1. Nuevo llamado o re-llamado correlativo
        if (corrActual && corrActual.event_key && !state.seenKeys[corrActual.event_key]) {
            state.seenKeys[corrActual.event_key] = true;
            triggerFlash('corr', els.corrHero);
            enqueueSpeech(buildCorrelativoSpeech(corrActual));
        }

        // 2. Nuevos llamados o re-llamados de boxes en orden cronológico
        var announcedProf = false;
        for (var j = 0; j < activosBox.length; j++) {
            var item = activosBox[j];
            if (item && item.event_key && !state.seenKeys[item.event_key]) {
                state.seenKeys[item.event_key] = true;
                announcedProf = true;
                enqueueSpeech(buildProfesionalSpeech(item));
            }
        }
        if (!announcedProf && profActual && profActual.event_key && !state.seenKeys[profActual.event_key]) {
            state.seenKeys[profActual.event_key] = true;
            announcedProf = true;
            enqueueSpeech(buildProfesionalSpeech(profActual));
        }
        if (announcedProf) {
            triggerFlash('prof', els.profHero);
        }
    }

    function handleStatePayload(data) {
        if (!data || !data.ok) {
            setConnectionStatus(false, 'Error en respuesta de servidor');
            return;
        }
        setConnectionStatus(true, 'Conectado · Actualización cada 1,5 s');
        renderCorrelativo(data.correlativo);
        renderProfesionales(data.profesionales);
        detectAndAnnounce(data);
    }

    function fetchEstado() {
        if (state.inFlight) {
            return;
        }
        state.inFlight = true;
        var url = 'api/estado.php?_t=' + (new Date().getTime());

        if (typeof window.fetch === 'function') {
            window.fetch(url, { cache: 'no-store' })
                .then(function (resp) { return resp.json(); })
                .then(function (data) { handleStatePayload(data); })
                .catch(function () {
                    setConnectionStatus(false, 'Reconectando con servidor local...');
                })
                .then(function () { state.inFlight = false; });
        } else {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', url, true);
            xhr.onreadystatechange = function () {
                if (xhr.readyState === 4) {
                    state.inFlight = false;
                    if (xhr.status >= 200 && xhr.status < 300) {
                        try {
                            handleStatePayload(JSON.parse(xhr.responseText));
                        } catch (e) {
                            setConnectionStatus(false, 'Respuesta JSON inválida');
                        }
                    } else {
                        setConnectionStatus(false, 'Reconectando con servidor local...');
                    }
                }
            };
            xhr.send();
        }
    }

    function init() {
        els.clockTime = byId('tvClockTime');
        els.clockDate = byId('tvClockDate');
        els.connDot = byId('tvConnDot');
        els.connText = byId('tvConnText');
        els.audioChip = byId('btnAudioToggle');
        els.overlay = byId('audioUnlockOverlay');

        els.corrHero = byId('corrHero');
        els.corrNumero = byId('corrNumero');
        els.corrRecall = byId('corrRecallTag');
        els.corrFoot = byId('corrFoot');
        els.corrEspera = byId('corrEsperaBadge');
        els.corrList = byId('corrHistoryList');

        els.profHero = byId('profHero');
        els.profHoraCita = byId('profHoraCita');
        els.profTurnoBadge = byId('profTurnoBadge');
        els.profBox = byId('profBox');
        els.profDoctor = byId('profDoctor');
        els.profRecall = byId('profRecallTag');
        els.profCount = byId('profActivosBadge');
        els.profList = byId('profHistoryList');

        if ('speechSynthesis' in window) {
            loadSpanishVoice();
            if (typeof window.speechSynthesis.onvoiceschanged !== 'undefined') {
                window.speechSynthesis.onvoiceschanged = loadSpanishVoice;
            }
            setTimeout(loadSpanishVoice, 500);
        }

        var btnUnlockFs = byId('btnUnlockAudioFullscreen');
        var btnUnlockOnly = byId('btnUnlockAudioOnly');
        var btnFullscreen = byId('btnFullscreen');
        var btnTestSound = byId('btnTestSound');

        if (btnUnlockFs) {
            btnUnlockFs.addEventListener('click', function () { unlockAudio(true); });
        }
        if (btnUnlockOnly) {
            btnUnlockOnly.addEventListener('click', function () { unlockAudio(false); });
        }
        if (els.audioChip) {
            els.audioChip.addEventListener('click', function () {
                if (!state.audioUnlocked) {
                    unlockAudio(false);
                } else {
                    state.muted = !state.muted;
                    if (state.muted && 'speechSynthesis' in window) {
                        state.speechQueue = [];
                        clearWatchdog();
                        state.speaking = false;
                        try { window.speechSynthesis.cancel(); } catch (e) {}
                    }
                    updateAudioUI();
                }
            });
        }
        if (btnFullscreen) {
            btnFullscreen.addEventListener('click', toggleFullscreen);
        }
        if (btnTestSound) {
            btnTestSound.addEventListener('click', function () {
                if (!state.audioUnlocked) {
                    unlockAudio(false);
                    return;
                }
                enqueueSpeech('Prueba de audio. Sistema de turnos CESFAM Chépica funcionando correctamente.');
            });
        }

        updateAudioUI();
        updateClock();
        setInterval(updateClock, 1000);

        fetchEstado();
        setInterval(fetchEstado, POLL_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
