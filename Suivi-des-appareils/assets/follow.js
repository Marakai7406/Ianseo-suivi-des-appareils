/* Suivi des tablettes Scorekeeper NG — rafraîchissement, cartes, alertes de retard et journal. */
(function () {
    'use strict';

    var C = window.DFC || {};
    var $ = function (id) { return document.getElementById(id); };
    var RANK = { empty: -1, none: 0, partial: 1, pending: 2, ok: 3 };
    var LABEL = {
        none: 'Rien reçu',
        partial: 'Partielle',
        pending: 'Reçue, en attente d’import',
        ok: 'Importée',
        empty: 'Aucun archer'
    };
    var ARCHER = { o: 'importée', p: 'en attente d’import', h: 'partielle', '-': 'rien', x: 'aucune flèche dans la session, ignoré' };
    var STATE = {
        unassigned: 'Aucune cible choisie dans la tablette',
        noseq: 'Groupe sans séquence ISK',
        match: 'Phase finale (non suivie)',
        elim: 'Éliminatoires (non suivies)',
        inactive: 'Tablette désactivée'
    };

    var store = {
        get: function (k, d) { try { var v = localStorage.getItem('df.' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
        set: function (k, v) { try { localStorage.setItem('df.' + k, JSON.stringify(v)); } catch (e) { /* stockage indisponible */ } }
    };
    var LOGKEY = 'df.log.' + (C.tourCode || '');

    var data = null;
    var prev = null;          // état précédent de chaque volée : "tablette|distance|volée" -> statut
    var seenAt = {};          // premier moment où l'on a vu une volée passer à son statut actuel
    var log = [];
    var offset = 0;           // décalage horloge serveur - navigateur (secondes)
    var timer = null;
    var paused = false;
    var busy = false;
    var lastCards = '', lastLog = '';

    try { log = JSON.parse(sessionStorage.getItem(LOGKEY) || '[]') || []; } catch (e) { log = []; }

    $('dfLag').value = String(store.get('lag', 1));
    $('dfOffline').value = String(store.get('offline', 5));
    $('dfOnlyAlerts').checked = !!store.get('onlyAlerts', false);

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function hhmmss(t) {
        if (!t) return '';
        var d = new Date((t - offset) * 1000);
        return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    /* Heure du dernier contact ; avec la date s'il remonte à plus de 20 h. */
    function since(t, now) {
        if (now - t < 72000) return hhmmss(t);
        var d = new Date((t - offset) * 1000);
        return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' }) + ' '
            + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    }
    /* Hors ligne : aucun contact avec IANSEO depuis le délai choisi (ou jamais). */
    function markOffline(devices, now) {
        var limit = (parseInt($('dfOffline').value, 10) || 5) * 60;
        devices.forEach(function (d) { d._off = !d.lastSeen || now - d.lastSeen > limit; });
    }
    function targetLabel(d) {
        if (!d.target) return 'Sans cible';
        return d.targets.length > 1 ? 'Cibles ' + d.targets.join('-') : 'Cible ' + d.target;
    }

    /* Avancement d'une tablette, en nombre de volées cumulé sur ses distances. */
    function progress(d) {
        var total = 0, done = 0, last = null, idx = 0;
        d.distances.forEach(function (dist) {
            dist.ends.forEach(function (e) {
                idx++;
                if (e.s === 'ok' || e.s === 'pending') done = idx;
                if (RANK[e.s] > 0) last = { dist: dist.distance, end: e };
            });
            total += dist.ends.length;
        });
        return { done: done, total: total, last: last };
    }

    /* Retard = médiane haute des tablettes du même groupe - avancement de la tablette. */
    function computeLags(devices) {
        var byGroup = {};
        devices.forEach(function (d) {
            d._p = progress(d);
            d._lag = 0;
            if (d.state !== 'ok' || !d.distances.length || !d.archers.length) return;
            if (unconfirmed(d)) return; // peut encore être sur l'ancienne séquence
            var g = d.group + '|' + d.session; // les tablettes Lite d'une même session se comparent entre elles
            (byGroup[g] = byGroup[g] || []).push(d);
        });
        Object.keys(byGroup).forEach(function (g) {
            var list = byGroup[g];
            if (list.length < 2) return;
            // référence = tablettes en ligne s'il y en a au moins 2 (une tablette oubliée ne doit pas la fausser)
            var online = list.filter(function (d) { return !d._off; });
            var base = online.length >= 2 ? online : list;
            var v = base.map(function (d) { return d._p.done; }).sort(function (a, b) { return a - b; });
            var ref = v[Math.floor(v.length / 2)];
            list.forEach(function (d) { d._ref = ref; d._lag = Math.max(0, ref - d._p.done); });
        });
    }

    /* Pro/Live : la tablette n'a pas encore confirmé la configuration envoyée (ISK-NG la remet à zéro à chaque envoi). */
    function unconfirmed(d) {
        return d.app !== 'Lite' && d.confirmed === false;
    }

    function addLog(entry) {
        log.unshift(entry);
        if (log.length > 300) log.length = 300;
        try { sessionStorage.setItem(LOGKEY, JSON.stringify(log)); } catch (e) { /* ignoré */ }
    }

    /* Repère les volées qui ont changé depuis le dernier passage et alimente le journal. */
    function detectChanges(devices, t) {
        var cur = {}, changed = {};
        devices.forEach(function (d) {
            d.distances.forEach(function (dist) {
                dist.ends.forEach(function (e) {
                    var k = d.id + '|' + dist.distance + '|' + e.n;
                    cur[k] = e.s;
                    if (!prev) return;
                    var old = prev[k];
                    if (old === undefined || old === e.s) return;
                    changed[k] = true;
                    seenAt[k] = t;
                    var what = null;
                    if (e.s === 'pending' && old === 'ok') what = 'modifiée, en attente d’import';
                    else if (e.s === 'pending') what = 'reçue (en attente d’import)';
                    else if (e.s === 'ok') what = 'importée';
                    else if (e.s === 'partial') what = 'partielle';
                    else if (e.s === 'none') what = 'effacée';
                    if (what) {
                        addLog({
                            t: t, s: e.s, dev: d.code, tgt: targetLabel(d),
                            txt: (d.distances.length > 1 ? 'D' + dist.distance + ' ' : '') + 'volée ' + e.n + ' ' + what
                        });
                    }
                });
            });
        });
        prev = cur;
        return changed;
    }

    function endTitle(d, dist, e) {
        var k = d.id + '|' + dist.distance + '|' + e.n;
        var lines = [(d.distances.length > 1 ? 'Distance ' + dist.distance + ' – ' : '') + 'Volée ' + e.n + ' : ' + LABEL[e.s]];
        if (e.at) lines.push('Reçue à ' + hhmmss(e.at) + (e.other ? ' (par une autre tablette)' : ''));
        else if (seenAt[k]) lines.push('Vue à ' + hhmmss(seenAt[k]));
        for (var i = 0; i < e.d.length; i++) {
            lines.push((d.archers[i] || '?') + ' : ' + ARCHER[e.d.charAt(i)]);
        }
        return lines.join('\n');
    }

    function card(d, changed, lagMin) {
        var alert = d._lag >= lagMin && d._ref > 0;
        var cls = ['df-card', 'st-' + d.state];
        if (alert) cls.push('df-alert');
        if (d._off) cls.push('df-offline');
        var h = '<article class="' + cls.join(' ') + '">';
        h += '<header><strong>' + esc(targetLabel(d)) + '</strong>'
            + (d.app !== 'Lite' ? '<span class="df-grp" title="Groupe de tablettes">' + esc(d.groupName) + '</span>' : '')
            + '<span class="df-code" title="Code de la tablette">#' + esc(d.code) + '</span></header>';
        if (d._off) {
            h += '<div class="df-off" title="Aucun contact de la tablette avec IANSEO depuis le délai choisi">'
                + (d.lastSeen ? 'Hors ligne depuis ' + since(d.lastSeen, data.now) : 'Hors ligne (jamais connectée)') + '</div>';
        }

        h += '<div class="df-meta">';
        if (d.battery !== null) {
            h += '<span class="df-bat' + (d.battery <= 20 && !d.charging ? ' low' : '') + '" title="Batterie'
                + (d.charging ? ' (en charge)' : '') + '">' + (d.charging ? '🔌 ' : '🔋 ') + d.battery + ' %</span>';
        }
        if (d.sessionName && Object.keys(data.sessions).length > 1) {
            h += '<span class="df-ses" title="Session choisie dans la tablette">' + esc(d.sessionName) + '</span>';
        }
        if (d.version) {
            h += '<span class="df-app" title="Version de Scorekeeper">v' + esc(d.version)
                + (d.app !== 'Lite' ? ' ' + esc(d.app) : '') + '</span>';
        }
        h += '</div>';

        if (STATE[d.state]) {
            h += '<div class="df-state">' + esc(STATE[d.state]) + '</div>';
        } else if (!d.archers.length) {
            h += '<div class="df-state">Aucun archer sur cette cible</div>';
        } else {
            d.distances.forEach(function (dist) {
                h += '<div class="df-dist">';
                if (d.distances.length > 1) h += '<span class="df-dlabel">D' + dist.distance + '</span>';
                h += '<span class="df-ends">';
                dist.ends.forEach(function (e) {
                    var k = d.id + '|' + dist.distance + '|' + e.n;
                    h += '<i class="df-end s-' + e.s + (changed[k] ? ' df-flash' : '') + '" title="'
                        + esc(endTitle(d, dist, e)) + '">' + e.n + '</i>';
                });
                h += '</span></div>';
            });
            var l = d._p.last;
            if (l) {
                var k = d.id + '|' + l.dist + '|' + l.end.n;
                var at = l.end.at || seenAt[k];
                h += '<div class="df-last">Dernière : ' + (d.distances.length > 1 ? 'Série ' + l.dist + ' ' : '')
                    + '- Volée ' + l.end.n + ' – ' + esc(LABEL[l.end.s].toLowerCase())
                    + (at ? ' à ' + hhmmss(at) : '') + '</div>';
            } else {
                h += '<div class="df-last">Aucune volée reçue</div>';
            }
            if (unconfirmed(d)) {
                h += '<div class="df-note" title="Tant qu’elle n’a pas confirmé, la tablette peut encore être sur l’ancienne séquence">'
                    + 'Configuration pas encore confirmée par la tablette : non comptée dans le retard</div>';
            }
            if (d.absent && d.absent.length) {
                h += '<div class="df-note" title="Aucune flèche dans la session alors que les autres archers ont tiré : '
                    + 'probablement absent. Ignoré dans l’état des volées et le calcul du retard.">Ignoré (aucune flèche) : '
                    + esc(d.absent.join(', ')) + '</div>';
            }
            if (alert) {
                h += '<div class="df-lag">En retard de ' + d._lag + ' volée' + (d._lag > 1 ? 's' : '')
                    + (d.app !== 'Lite' ? ' sur le groupe ' + esc(d.groupName) : ' sur les autres tablettes') + '</div>';
            }
        }
        return h + '</article>';
    }

    function fillSelect(sel, items, keep) {
        var v = sel.value;
        var html = keep || '';
        items.forEach(function (it) { html += '<option value="' + esc(it[0]) + '">' + esc(it[1]) + '</option>'; });
        if (sel.innerHTML !== html) { sel.innerHTML = html; sel.value = v; }
        if (sel.value !== v && v !== '') sel.value = '';
    }

    function render() {
        if (!data) return;
        var lagMin = parseInt($('dfLag').value, 10) || 1;
        var group = $('dfGroup').value;
        var only = $('dfOnlyAlerts').checked;
        var q = $('dfSearch').value.trim().toLowerCase();

        // filtre par groupe ISK : inutile en mode Lite (un seul « groupe »)
        var groups = {};
        data.devices.forEach(function (d) { if (d.app !== 'Lite') groups[d.group] = d.groupName; });
        var gk = Object.keys(groups);
        $('dfGroupBox').hidden = gk.length < 2;
        if (gk.length < 2) $('dfGroup').value = '';
        fillSelect($('dfGroup'), gk.sort(function (a, b) { return a - b; })
            .map(function (g) { return [g, 'Groupe ' + groups[g]]; }), '<option value="">Tous</option>');

        var shown = data.devices.filter(function (d) {
            if (group !== '' && String(d.group) !== group) return false;
            if (only && !(d._lag >= lagMin && d._ref > 0)) return false;
            if (q) {
                var hay = (targetLabel(d) + ' ' + d.code + ' ' + d.archers.join(' ')).toLowerCase();
                if (hay.indexOf(q) < 0) return false;
            }
            return true;
        });

        var late = 0, pending = 0, off = 0;
        data.devices.forEach(function (d) {
            if (d._off) off++;
            if (d._lag >= lagMin && d._ref > 0) late++;
            d.distances.forEach(function (dist) { dist.ends.forEach(function (e) { if (e.s === 'pending') pending++; }); });
        });
        $('dfSummary').innerHTML = '<b>' + data.devices.length + '</b> tablette' + (data.devices.length > 1 ? 's' : '')
            + ' · <b class="' + (late ? 'df-red' : '') + '">' + late + '</b> en retard'
            + ' · <b>' + off + '</b> hors ligne'
            + ' · <b>' + pending + '</b> volée' + (pending > 1 ? 's' : '') + ' en attente d’import';

        var cards = shown.length
            ? shown.map(function (d) { return card(d, data._changed || {}, lagMin); }).join('')
            : '<p class="df-empty">' + (data.devices.length ? 'Aucune tablette ne correspond au filtre.'
                : 'Aucune tablette Scorekeeper NG n’est rattachée à cette compétition.') + '</p>';
        // on ne touche au DOM que si quelque chose a changé (les info-bulles restent ouvertes)
        if (cards !== lastCards) { $('dfCards').innerHTML = cards; lastCards = cards; }

        var logHtml = log.map(function (l) {
            return '<li class="s-' + esc(l.s) + '"><time>' + esc(hhmmss(l.t)) + '</time> <b>' + esc(l.tgt) + '</b> <small>#'
                + esc(l.dev) + '</small><br>' + esc(l.txt) + '</li>';
        }).join('') || '<li class="df-empty">Les volées apparaîtront ici dès qu’elles remontent.</li>';
        if (logHtml !== lastLog) { $('dfLog').innerHTML = logHtml; lastLog = logHtml; }
    }


    function setStatus(txt, err) {
        $('dfStatus').textContent = txt;
        $('dfStatus').className = 'df-status' + (err ? ' df-err' : '');
    }

    function load() {
        if (busy) return;
        busy = true;
        // abandon au bout de 10 s : sans délai, une requête sans réponse bloquerait tout rafraîchissement
        var ctrl = window.AbortController ? new AbortController() : null;
        var guard = setTimeout(function () { if (ctrl) ctrl.abort(); }, C.timeout || 10000);
        fetch(C.api, { credentials: 'same-origin', cache: 'no-store', signal: ctrl ? ctrl.signal : undefined })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || r.status); return j; }); })
            .then(function (j) {
                offset = j.now - Date.now() / 1000;
                markOffline(j.devices, j.now);
                computeLags(j.devices);
                j._changed = detectChanges(j.devices, j.now);
                data = j;
                render();
                j._changed = {}; // le clignotement ne se joue qu'une fois
                setStatus('Mis à jour à ' + hhmmss(j.now));
            })
            .catch(function (e) {
                setStatus(e && e.name === 'AbortError'
                    ? 'IANSEO ne répond pas (plus de ' + Math.round((C.timeout || 10000) / 1000) + ' s), nouvel essai…'
                    : 'Erreur : ' + e.message, true);
            })
            .then(function () { clearTimeout(guard); busy = false; });
    }

    function schedule() {
        clearInterval(timer);
        if (!paused) timer = setInterval(load, C.refresh || 3000);
    }

    $('dfPause').addEventListener('click', function () {
        paused = !paused;
        this.textContent = paused ? 'Reprendre' : 'Pause';
        this.classList.toggle('on', paused);
        setStatus(paused ? 'En pause' : 'Reprise…');
        if (!paused) load();
        schedule();
    });
    $('dfLag').addEventListener('change', function () { store.set('lag', parseInt(this.value, 10) || 1); render(); });
    $('dfOffline').addEventListener('change', function () {
        store.set('offline', parseInt(this.value, 10) || 5);
        if (!data) return;
        markOffline(data.devices, data.now);
        computeLags(data.devices);
        render();
    });
    $('dfOnlyAlerts').addEventListener('change', function () { store.set('onlyAlerts', this.checked); render(); });
    $('dfGroup').addEventListener('change', render);
    $('dfSearch').addEventListener('input', render);
    $('dfClear').addEventListener('click', function () {
        log = [];
        try { sessionStorage.removeItem(LOGKEY); } catch (e) { /* ignoré */ }
        render();
    });

    load();
    schedule();
}());
