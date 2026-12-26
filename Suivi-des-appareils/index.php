<?php
// Suivi des appareils pour IANSEO — Idée originale et développement : Marakai7406
// SPDX-FileCopyrightText: 2026 Marakai7406
// SPDX-FileContributor: clepoittevin
// SPDX-License-Identifier: LGPL-3.0-only

/** Suivi en direct des tablettes Scorekeeper NG : une carte par tablette, volée par volée. */
require_once __DIR__ . '/lib/boot.php';
CheckTourSession(true);
checkFullACL(AclISKServer, 'iskUser', AclReadOnly);

$config = array(
    // la page reste attachée à cette compétition, même si une autre est ouverte dans un autre onglet
    'api' => df_url('api.php') . '?tour=' . intval($_SESSION['TourId']),
    'tourCode' => $_SESSION['TourCode'] ?? '',
    'refresh' => 3000,
    'timeout' => 10000, // une requête sans réponse est abandonnée au bout de 10 s
);

$PAGE_TITLE = 'Suivi des appareils';
$JS_SCRIPT = array(
    '<link rel="stylesheet" href="' . df_asset('follow.css') . '">',
);
include 'Common/Templates/head.php';
?>
<div class="df">
    <div class="df-bar">
        <h2>Suivi des appareils</h2>
        <span id="dfStatus" class="df-status" role="status">Chargement…</span>
        <span class="df-spacer"></span>
        <label id="dfSessionBox" title="« Départ en cours » : tablettes connectées, et celles du départ qui se sont déconnectées" hidden>Afficher
            <select id="dfSession"><option value="">Départ en cours</option></select></label>
        <label id="dfGroupBox" hidden>Groupe <select id="dfGroup"><option value="">Tous</option></select></label>
        <label>Alerte à partir de
            <select id="dfLag">
                <option value="1">1 volée</option>
                <option value="2">2 volées</option>
                <option value="3">3 volées</option>
            </select> de retard</label>
        <label title="Une tablette qui n’a pas contacté IANSEO depuis ce délai est grisée">Hors ligne après
            <select id="dfOffline">
                <option value="2">2 min</option>
                <option value="5">5 min</option>
                <option value="10">10 min</option>
                <option value="15">15 min</option>
            </select></label>
        <label class="df-check"><input type="checkbox" id="dfOnlyAlerts"> En retard uniquement</label>
        <input type="search" id="dfSearch" placeholder="Cible, code, archer…">
        <button type="button" id="dfPause">Pause</button>
    </div>

    <div class="df-legend">
        <span><i class="df-end s-none"></i> Rien reçu</span>
        <span><i class="df-end s-partial"></i> Partielle (des flèches ou des archers manquent)</span>
        <span><i class="df-end s-pending"></i> Reçue, en attente d’import</span>
        <span><i class="df-end s-ok"></i> Importée dans IANSEO</span>
        <span class="df-hint">Survolez une case pour le détail archer par archer.</span>
    </div>

    <div class="df-summary" id="dfSummary"></div>

    <div class="df-layout">
        <div id="dfCards" class="df-cards"></div>
        <aside class="df-journal">
            <h3>Journal des remontées <button type="button" id="dfClear" class="df-link">Effacer</button></h3>
            <ol id="dfLog"></ol>
        </aside>
    </div>
</div>
<script>window.DFC = <?php echo df_js($config); ?>;</script>
<script src="<?php echo df_asset('follow.js'); ?>"></script>
<?php
include 'Common/Templates/tail.php';
