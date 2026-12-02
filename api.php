<?php
/**
 * État des tablettes Scorekeeper NG, en JSON, pour la compétition ouverte.
 *   GET api.php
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
// la page interroge en continu : on libère la session pour ne pas bloquer les autres pages IANSEO
session_write_close();

df_reply(df_data($TourId));
