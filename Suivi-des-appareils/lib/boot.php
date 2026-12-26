<?php
// Suivi des appareils pour IANSEO — Idée originale et développement : Marakai7406
// SPDX-FileCopyrightText: 2026 Marakai7406
// SPDX-FileContributor: clepoittevin
// SPDX-License-Identifier: LGPL-3.0-only

/** Amorçage commun : configuration IANSEO et petites fonctions utilitaires. */

require_once dirname(__DIR__, 4) . '/config.php';
require_once 'Common/Lib/CommonLib.php';
require_once 'Common/Lib/Fun_Modules.php';

define('DF_LITE', 11);
define('DF_PRO', 12);
define('DF_LIVE', 13);
// un archer sans flèche n'est compté absent qu'une fois qu'un autre archer de la tablette a terminé ce nombre de volées
define('DF_ABSENT_AFTER', 2);

function df_h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** URL du dossier du module. */
function df_url($file = '')
{
    global $CFG;
    return $CFG->ROOT_DIR . 'Modules/Custom/' . basename(dirname(__DIR__)) . '/' . $file;
}

/** URL d'un fichier statique, avec sa date pour éviter le cache après mise à jour. */
function df_asset($file)
{
    return df_h(df_url('assets/' . $file) . '?v=' . filemtime(dirname(__DIR__) . '/assets/' . $file));
}

/** JSON pour un script placé dans la page. */
function df_js($v)
{
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}
