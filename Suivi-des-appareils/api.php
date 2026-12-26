<?php
// Suivi des appareils pour IANSEO — Idée originale et développement : Marakai7406
// SPDX-FileCopyrightText: 2026 Marakai7406
// SPDX-FileContributor: clepoittevin
// SPDX-License-Identifier: LGPL-3.0-only

/**
 * État des tablettes Scorekeeper NG, en JSON, pour la compétition ouverte.
 *   GET api.php?tour=<TourId de la page>
 * Lecture seule : ce module ne modifie rien dans IANSEO.
 */
require_once __DIR__ . '/lib/boot.php';
require_once __DIR__ . '/lib/data.php';

function df_reply($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!CheckTourSession()) df_reply(array('error' => 'Aucune compétition ouverte.'), 403);
if (!hasFullACL(AclISKServer, 'iskUser', AclReadOnly)) df_reply(array('error' => 'Accès refusé.'), 403);

$TourId = intval($_SESSION['TourId']);
// la session IANSEO est partagée entre les onglets : si une autre compétition y a été ouverte, on le dit
// au lieu d'afficher ses tablettes sous le titre de la première
if (isset($_GET['tour']) && intval($_GET['tour']) !== $TourId) {
    df_reply(array('error' => 'Une autre compétition a été ouverte dans IANSEO : rechargez la page.', 'tourChanged' => true), 409);
}
// la page interroge en continu : on libère la session pour ne pas bloquer les autres pages IANSEO
session_write_close();

df_reply(df_data($TourId));
