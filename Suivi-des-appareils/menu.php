<?php
// Suivi des appareils pour IANSEO — Idée originale et développement : Marakai7406
// SPDX-FileCopyrightText: 2026 Marakai7406
// SPDX-License-Identifier: LGPL-3.0-only

// Module « Suivi des appareils » (Scorekeeper NG) : inclus par Common/Menu.php à chaque page, donc aucune requête ici.
// 11 = ISK NG Lite, 12 = ISK NG Pro, 13 = ISK NG Live (voir Api/ISK-NG/config_defines.php).
if (!empty($on) && !empty($_SESSION['TourId'])
    && in_array(intval($_SESSION['UseApi'] ?? 0), array(11, 12, 13), true)
    && subFeatureAcl($acl, AclISKServer, 'iskUser') >= AclReadOnly) {
    $ret['MODS'][] = 'Suivi des appareils|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/index.php';
}
