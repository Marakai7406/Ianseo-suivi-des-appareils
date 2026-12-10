<?php
/**
 * Lecture de l'état des tablettes Scorekeeper NG et de l'avancement de leurs volées.
 *
 * Une volée envoyée par une tablette passe par la table tampon IskData ; elle n'y reste
 * que tant qu'elle diffère de ce qui est enregistré dans Qualifications (sinon ISK-NG
 * supprime la ligne). D'où, pour chaque archer et chaque volée :
 *   p = reçue, en attente d'import (ligne complète dans IskData)
 *   o = importée (volée complète dans QuDxArrowstring, rien en attente)
 *   h = partielle (quelques flèches seulement, en attente ou importées)
 *   - = rien
 *   x = ignoré : aucune flèche de toute la session alors que d'autres archers de la tablette ont tiré
 */

/** Date « AAAA-MM-JJ HH:MM:SS » écrite en UTC par ISK-NG → horodatage Unix (null si vide). */
function df_utc($s)
{
    if (!$s || strpos($s, '0000-00-00') === 0) return null;
    $t = strtotime($s . ' UTC');
    return $t ?: null;
}

/** Nombre de flèches saisies dans un morceau de chaîne de flèches. */
function df_count_arrows($s)
{
    return strlen(str_replace(' ', '', (string) $s));
}

/** Sessions de qualification de la compétition : [numéro => libellé]. */
function df_qual_sessions($TourId)
{
    $out = array();
    $q = safe_r_sql("select SesOrder, SesName from Session where SesTournament=$TourId and SesType='Q' order by SesOrder");
    while ($r = safe_fetch($q)) {
        $out[intval($r->SesOrder)] = trim($r->SesName) !== '' ? $r->SesName : ('Session ' . $r->SesOrder);
    }
    return $out;
}

/** Cibles regroupées avec $target (regroupement ISK-NG d'un groupe de tablettes). */
function df_grouped_targets($TourId, $group, $target)
{
    $out = array();
    $q = safe_r_sql("select TgTargetNo from TargetGroups
        where TgTournament=$TourId and TgSession=$group
          and TgGroup in (select TgGroup from TargetGroups where TgTournament=$TourId and TgSession=$group and TgTargetNo=" . StrSafe_DB($target) . ")
        order by TgTargetNo+0");
    while ($r = safe_fetch($q)) $out[] = intval($r->TgTargetNo);
    return $out ?: array(intval($target));
}

/**
 * Session de qualification choisie dans une tablette Lite.
 * ISK-NG (v1/manual.php) enregistre IskDvSchedKey = 'Q' + nombre de distances (1 chiffre) + session ;
 * les matchs utilisent d'autres préfixes. Renvoie 0 si ce n'est pas une qualification.
 */
function df_lite_session($schedKey)
{
    return preg_match('/^Q\d(\d+)$/', (string) $schedKey, $m) ? intval($m[1]) : 0;
}

/**
 * Volées réellement tirées par une cible sur une distance, comme ISK-NG les envoie à la tablette
 * (Api/ISK-NG/config.php : endStartNumber et scoringEnds). En parcours et 3D (ToCategory 4 ou 8), chaque cible
 * commence à la volée de son numéro ; ailleurs à 1 + DiScoringOffset. ISK-NG calcule le départ une seule fois,
 * sur la première distance ($first). Renvoie [numéro de volée => rang de tir à partir de 0].
 */
function df_scored_ends($target, $first, $di, $field, $sesTargets)
{
    if ($field) {
        $total = max(1, $first['ends']);
        $start = $target > $total ? (($target - 1) % $total) + 1 : $target; // CheckBisTargets()
    } else {
        $total = max(1, $sesTargets);
        $start = 1;
    }
    $begin = (($start + $di['offset'] - 1) % $total) + 1;
    $ends = max(1, $di['ends']);
    $out = array();
    for ($k = 0; $k < min($di['scoring'], $ends); $k++) $out[(($begin - 1 + $k) % $ends) + 1] = $k;
    return $out;
}

/** État complet renvoyé à la page. */
function df_data($TourId)
{
    $TourId = intval($TourId);
    $now = time();
    $sequences = getModuleParameter('ISK-NG', 'Sequence', array(), $TourId);
    $grouping = getModuleParameter('ISK-NG', 'Grouping', array(), $TourId);
    $sessions = df_qual_sessions($TourId);
    $q = safe_r_sql("select ToCategory from Tournament where ToId=$TourId");
    $field = ($r = safe_fetch($q)) && in_array(intval($r->ToCategory), array(4, 8), true); // parcours, 3D

    $out = array(
        'now' => $now,
        'mode' => intval($_SESSION['UseApi'] ?? 0),
        'sessions' => $sessions,
        'groups' => array(),
        'devices' => array(),
    );

    foreach ((array) $sequences as $g => $seq) {
        $out['groups'][] = array(
            'id' => intval($g),
            'name' => chr(65 + intval($g)),
            'type' => $seq['type'] ?? '',
            'session' => intval($seq['session'] ?? 0),
            'distances' => array_map('intval', (array) ($seq['distance'] ?? array())),
        );
    }

    // 1. Tablettes Scorekeeper rattachées à la compétition (les portiques « Gate » sont exclus)
    $devices = array();
    $need = array(); // [session][cible] = true
    $q = safe_r_sql("select IskDvDevice, IskDvCode, IskDvGroup, IskDvTarget, IskDvProActive, IskDvAppVersion,
            IskDvVersion, IskDvBattery, IskDvSchedKey, IskDvLastSeen, IskDvSetupConfirmed
        from IskDevices
        where IskDvTournament=$TourId and IskDvAppVersion in (" . DF_LITE . ',' . DF_PRO . ',' . DF_LIVE . ")
        order by IskDvGroup, IskDvTarget+0, IskDvCode");
    while ($r = safe_fetch($q)) {
        $group = intval($r->IskDvGroup);
        $isLite = intval($r->IskDvAppVersion) === DF_LITE;
        // ISK-NG enregistre la batterie en négatif quand la tablette est en charge (v1/info.php)
        $bat = ($r->IskDvBattery === null || $r->IskDvBattery === '') ? null : intval($r->IskDvBattery);
        $d = array(
            'id' => $r->IskDvDevice,
            'code' => $r->IskDvCode,
            'group' => $isLite ? -1 : $group,
            'groupName' => $isLite ? 'Lite' : chr(65 + $group),
            'app' => $isLite ? 'Lite' : (intval($r->IskDvAppVersion) === DF_LIVE ? 'Live' : 'Pro'),
            'version' => $r->IskDvVersion,
            'battery' => $bat === null ? null : abs($bat),
            'charging' => $bat !== null && $bat < 0,
            'active' => intval($r->IskDvProActive) > 0,
            'confirmed' => intval($r->IskDvSetupConfirmed) > 0,
            'lastSeen' => df_utc($r->IskDvLastSeen),
            'target' => intval($r->IskDvTarget),
            'targets' => array(),
            'session' => 0,
            'state' => 'ok',         // ok | unassigned | noseq | match | inactive
            'distances' => array(),
        );

        $distances = array();
        if (!$d['target']) {
            $d['state'] = 'unassigned';
        } elseif ($isLite) {
            $d['session'] = df_lite_session($r->IskDvSchedKey);
            if (!$d['session']) $d['state'] = 'match';
            $d['sessionName'] = $sessions[$d['session']] ?? '';
        } elseif (empty($sequences[$group])) {
            $d['state'] = 'noseq';
        } elseif (($sequences[$group]['type'] ?? '') !== 'Q') {
            $d['state'] = 'match';
        } else {
            $d['session'] = intval($sequences[$group]['session']);
            $distances = array_map('intval', (array) ($sequences[$group]['distance'] ?? array()));
        }
        if (!$d['active'] && $d['state'] === 'ok') $d['state'] = 'inactive';

        if ($d['session'] && $d['target']) {
            $d['targets'] = (!$isLite && !empty($grouping[$group]))
                ? df_grouped_targets($TourId, $group, $d['target'])
                : array($d['target']);
            foreach ($d['targets'] as $t) $need[$d['session']][$t] = true;
        }
        $d['wanted'] = $distances; // vide = toutes les distances de la session (Lite)
        $devices[] = $d;
    }

    // 2. Distances, archers et volées en attente, session par session
    $info = array();   // [session][distance] = (ends, arrows, scoring, offset)
    $sesTargets = array(); // [session] = nombre de cibles
    $archers = array(); // [session][cible][lettre] = (nom, chaînes par distance)
    $temp = array();   // [session][cible][lettre][distance][volée] = (chaîne, date, tablette)
    foreach ($need as $ses => $targets) {
        $ses = intval($ses);
        $list = implode(',', array_map('intval', array_keys($targets)));

        $q = safe_r_sql("select SesTar4Session from Session where SesTournament=$TourId and SesType='Q' and SesOrder=$ses");
        $sesTargets[$ses] = ($r = safe_fetch($q)) ? intval($r->SesTar4Session) : 0;

        $q = safe_r_sql("select DiDistance, DiEnds, DiArrows, DiScoringEnds, DiScoringOffset from DistanceInformation
            where DiTournament=$TourId and DiSession=$ses and DiType='Q' order by DiDistance");
        while ($r = safe_fetch($q)) {
            $info[$ses][intval($r->DiDistance)] = array(
                'ends' => intval($r->DiEnds),
                'arrows' => max(1, intval($r->DiArrows)),
                'scoring' => intval($r->DiScoringEnds) ?: intval($r->DiEnds), // volées notées (parcours : parfois moins que DiEnds)
                'offset' => intval($r->DiScoringOffset),
            );
        }

        $cols = array();
        for ($n = 1; $n <= 8; $n++) $cols[] = "QuD{$n}Arrowstring as A{$n}";
        // mêmes archers que ceux envoyés à la tablette (Api/ISK-NG/config.php)
        $q = safe_r_sql("select QuTarget, QuLetter, EnFirstName, EnName, " . implode(', ', $cols) . "
            from Qualifications
            inner join Entries on EnId=QuId and EnTournament=$TourId and EnAthlete=1 and EnStatus<=1
            where QuIrmType=0 and QuSession=$ses and QuTarget in ($list)
            order by QuTarget, QuLetter");
        while ($r = safe_fetch($q)) {
            $a = array('name' => trim($r->EnFirstName . ' ' . $r->EnName), 'as' => array());
            for ($n = 1; $n <= 8; $n++) $a['as'][$n] = (string) $r->{"A$n"};
            $archers[$ses][intval($r->QuTarget)][$r->QuLetter] = $a;
        }

        $q = safe_r_sql("select IskDtTargetNo, IskDtDistance, IskDtEndNo, IskDtArrowstring, IskDtUpdate, IskDtDevice
            from IskData
            where IskDtTournament=$TourId and IskDtType='Q' and IskDtMatchNo=0
              and IskDtTargetNo like " . StrSafe_DB($ses . '.%'));
        while ($r = safe_fetch($q)) {
            if (!preg_match('/^(\d+)\.(\d+)([A-Z])$/', $r->IskDtTargetNo, $m) || intval($m[1]) !== $ses) continue;
            $temp[$ses][intval($m[2])][$m[3]][intval($r->IskDtDistance)][intval($r->IskDtEndNo)] = array(
                'as' => (string) $r->IskDtArrowstring,
                'at' => df_utc($r->IskDtUpdate),
                'dev' => $r->IskDtDevice,
            );
        }
    }

    // 3. État de chaque volée, pour chaque tablette
    foreach ($devices as &$d) {
        $ses = $d['session'];
        if (!$ses || !$d['targets']) {
            unset($d['wanted']);
            continue;
        }
        $dists = $d['wanted'] ?: array_keys($info[$ses] ?? array());
        $dists = array_values(array_filter($dists, function ($x) use ($info, $ses) { return !empty($info[$ses][$x]); }));
        sort($dists);
        $first = $dists ? $info[$ses][$dists[0]] : null;
        $people = array();
        foreach ($d['targets'] as $t) {
            foreach (($archers[$ses][$t] ?? array()) as $l => $a) $people[] = array('t' => $t, 'l' => $l, 'a' => $a);
        }
        // volées tirées par chaque archer (sa cible) et ordre de tir de la cible de la tablette
        $win = array();
        foreach ($people as $i => $p) {
            foreach ($dists as $dist) $win[$i][$dist] = df_scored_ends($p['t'], $first, $info[$ses][$dist], $field, $sesTargets[$ses]);
        }
        $order = array();
        $rank = 0;
        foreach ($dists as $dist) {
            $w = df_scored_ends($d['target'], $first, $info[$ses][$dist], $field, $sesTargets[$ses]);
            foreach ($w as $e => $k) $order[$dist][$e] = $rank + $k;
            $rank += count($w);
        }

        $d['archers'] = array_map(function ($p) use ($d) {
            return (count($d['targets']) > 1 ? $p['t'] : '') . $p['l'] . ' ' . $p['a']['name'];
        }, $people);

        // Archer sans aucune flèche dans la session alors que d'autres archers de la tablette ont tiré :
        // très probablement absent (sans statut DNS). On l'ignore dans l'état des volées, sinon sa cible
        // resterait « partielle » toute la session et la tablette semblerait en retard.
        $shot = array();
        foreach ($people as $i => $p) {
            $n = 0;
            foreach ($dists as $dist) {
                $n += df_count_arrows($p['a']['as'][$dist] ?? '');
                foreach (($temp[$ses][$p['t']][$p['l']][$dist] ?? array()) as $tmp) $n += df_count_arrows($tmp['as']);
            }
            $shot[$i] = $n > 0;
        }
        $someoneShot = in_array(true, $shot, true);
        $skip = array();
        $d['absent'] = array();
        foreach ($people as $i => $p) {
            $skip[$i] = $someoneShot && !$shot[$i];
            if ($skip[$i]) $d['absent'][] = $d['archers'][$i];
        }

        foreach ($dists as $dist) {
            $ends = $info[$ses][$dist]['ends'];
            $arrows = $info[$ses][$dist]['arrows'];
            $row = array('distance' => $dist, 'arrows' => $arrows, 'ends' => array());
            for ($e = 1; $e <= $ends; $e++) {
                $detail = '';
                $at = null;
                $byDevice = null;
                foreach ($people as $i => $p) {
                    if ($skip[$i]) {
                        $detail .= 'x';
                        continue;
                    }
                    if (!isset($win[$i][$dist][$e])) {
                        $detail .= 's'; // volée que la cible de cet archer ne tire pas (départ décalé, DiScoringEnds)
                        continue;
                    }
                    $db =df_count_arrows(substr($p['a']['as'][$dist] ?? '', ($e - 1) * $arrows, $arrows));
                    $tmp = $temp[$ses][$p['t']][$p['l']][$dist][$e] ?? null;
                    if ($tmp) {
                        $n = df_count_arrows($tmp['as']);
                        $detail .= $n >= $arrows ? 'p' : ($n > 0 ? 'h' : ($db >= $arrows ? 'o' : ($db > 0 ? 'h' : '-')));
                        if ($tmp['at'] && $tmp['at'] > $at) {
                            $at = $tmp['at'];
                            $byDevice = $tmp['dev'];
                        }
                    } else {
                        $detail .= $db >= $arrows ? 'o' : ($db > 0 ? 'h' : '-');
                    }
                }
                $core = str_replace(array('x', 's'), '', $detail); // archers ignorés, volées non tirées
                if ($detail === '') {
                    $status = 'empty';
                } elseif ($core === '') {
                    $status = strpos($detail, 's') !== false ? 'skip' : 'none'; // aucun archer présent ne tire cette volée
                } elseif (strspn($core, 'o') === strlen($core)) {
                    $status = 'ok';
                } elseif (strspn($core, 'op') === strlen($core)) {
                    $status = 'pending';
                } elseif (strspn($core, '-') === strlen($core)) {
                    $status = 'none';
                } else {
                    $status = 'partial';
                }
                $row['ends'][] = array(
                    'n' => $e,
                    's' => $status,
                    'd' => $detail,
                    'at' => $at,
                    'other' => ($byDevice !== null && $byDevice !== $d['id']), // envoyée par une autre tablette
                    'o' => $order[$dist][$e] ?? null, // rang de tir pour la cible de la tablette (null : non tirée)
                );
            }
            $d['distances'][] = $row;
        }
        unset($d['wanted']);
    }
    unset($d);

    $out['devices'] = $devices;
    return $out;
}
