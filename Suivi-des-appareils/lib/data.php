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
 *   x = ignoré : aucune flèche de toute la session alors qu'un autre archer de la tablette a déjà terminé
 *       DF_ABSENT_AFTER volées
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

/**
 * Regroupements de cibles ISK-NG, lus en une requête : [groupe de tablettes][cible] => cibles notées ensemble
 * (même règle que getGroupedTargets() dans Api/ISK-NG/config.php ; TgSession y contient le groupe de tablettes).
 */
function df_target_groups($TourId)
{
    $sets = array();
    $q = safe_r_sql("select TgSession, TgTargetNo, TgGroup from TargetGroups where TgTournament=$TourId order by TgTargetNo+0");
    while ($r = safe_fetch($q)) $sets[intval($r->TgSession)][$r->TgGroup][] = intval($r->TgTargetNo);
    $out = array();
    foreach ($sets as $g => $groups) {
        foreach ($groups as $targets) {
            foreach ($targets as $t) $out[$g][$t] = $targets;
        }
    }
    return $out;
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
 * Statut d'une volée d'après l'état de chaque archer compté (une lettre par archer, voir en tête de fichier) :
 * ok | pending | partial | none.
 */
function df_end_status($core)
{
    if ($core === '' || strspn($core, '-') === strlen($core)) return 'none';
    if (strspn($core, 'o') === strlen($core)) return 'ok';
    if (strspn($core, 'op') === strlen($core)) return 'pending';
    return 'partial';
}

/** État complet renvoyé à la page. */
function df_data($TourId)
{
    $TourId = intval($TourId);
    $now = time();
    $sequences = getModuleParameter('ISK-NG', 'Sequence', array(), $TourId);
    $grouping = getModuleParameter('ISK-NG', 'Grouping', array(), $TourId);
    $sessions = df_qual_sessions($TourId);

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
    $tgroups = null; // regroupements de cibles, lus à la première tablette qui en a besoin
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
            'archers' => array(),    // toujours présents : la page les lit pour toutes les tablettes
            'absent' => array(),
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
            // ISK-NG applique aussi le regroupement aux tablettes Lite (groupe 0, v1/manual.php)
            if (!empty($grouping[$group])) {
                if ($tgroups === null) $tgroups = df_target_groups($TourId);
                $d['targets'] = $tgroups[$group][$d['target']] ?? array($d['target']);
            } else {
                $d['targets'] = array($d['target']);
            }
            foreach ($d['targets'] as $t) $need[$d['session']][$t] = true;
        }
        $d['wanted'] = $distances; // vide = toutes les distances de la session (Lite)
        $devices[] = $d;
    }

    // 2. Distances, archers et volées en attente, session par session
    $info = array();   // [session][distance] = (ends, arrows)
    $archers = array(); // [session][cible][lettre] = (nom, chaînes par distance)
    $temp = array();   // [session][cible][lettre][distance][volée] = (chaîne, date, tablette)
    foreach ($need as $ses => $targets) {
        $ses = intval($ses);
        $list = implode(',', array_map('intval', array_keys($targets)));

        $q = safe_r_sql("select DiDistance, DiEnds, DiArrows from DistanceInformation
            where DiTournament=$TourId and DiSession=$ses and DiType='Q' order by DiDistance");
        while ($r = safe_fetch($q)) {
            $info[$ses][intval($r->DiDistance)] = array('ends' => intval($r->DiEnds), 'arrows' => max(1, intval($r->DiArrows)));
        }

        $cols = array();
        for ($n = 1; $n <= 8; $n++) $cols[] = "QuD{$n}Arrowstring as A{$n}";
        // mêmes archers que ceux envoyés à la tablette (Api/ISK-NG/config.php) : un archer sans club, catégorie,
        // blason ou distance définie pour sa catégorie n'arrive pas sur la tablette, il ne doit pas compter ici
        $q = safe_r_sql("select QuTarget, QuLetter, EnFirstName, EnName, " . implode(', ', $cols) . "
            from Qualifications
            inner join Entries on EnId=QuId and EnTournament=$TourId and EnAthlete=1 and EnStatus<=1
            inner join Tournament on ToId=EnTournament
            inner join Countries on CoId=EnCountry and CoTournament=EnTournament
            inner join Classes on ClId=EnClass and ClTournament=EnTournament
            inner join Divisions on DivId=EnDivision and DivTournament=EnTournament
            inner join TargetFaces on TfId=EnTargetFace and TfTournament=EnTournament
            inner join Session on SesTournament=EnTournament and SesType='Q' and SesOrder=QuSession
            where QuIrmType=0 and QuSession=$ses and QuTarget in ($list)
              and exists (select 1 from TournamentDistances
                  where TdTournament=ToId and TdType=ToType and concat(trim(EnDivision), trim(EnClass)) like TdClasses)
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
        $people = array();
        foreach ($d['targets'] as $t) {
            foreach (($archers[$ses][$t] ?? array()) as $l => $a) $people[] = array('t' => $t, 'l' => $l, 'a' => $a);
        }
        $d['archers'] = array_map(function ($p) use ($d) {
            return (count($d['targets']) > 1 ? $p['t'] : '') . $p['l'] . ' ' . $p['a']['name'];
        }, $people);

        // Archer sans aucune flèche alors qu'un autre archer de la tablette a déjà terminé DF_ABSENT_AFTER volées :
        // très probablement absent (sans statut DNS). On l'ignore dans l'état des volées, sinon sa cible resterait
        // « partielle » toute la session. Avant ce seuil, un archer pas encore saisi n'est pas un absent : la volée
        // reste « partielle » (le marqueur envoie souvent les archers un par un).
        $shot = array();
        $full = array();
        foreach ($people as $i => $p) {
            $n = 0;
            $f = 0;
            foreach ($dists as $dist) {
                $ends = $info[$ses][$dist]['ends'] ?? 0;
                $arrows = $info[$ses][$dist]['arrows'] ?? 1;
                $as = $p['a']['as'][$dist] ?? '';
                $tmps = $temp[$ses][$p['t']][$p['l']][$dist] ?? array();
                $n += df_count_arrows($as);
                foreach ($tmps as $tmp) $n += df_count_arrows($tmp['as']);
                for ($e = 1; $e <= $ends; $e++) {
                    $c = max(df_count_arrows(substr($as, ($e - 1) * $arrows, $arrows)),
                        isset($tmps[$e]) ? df_count_arrows($tmps[$e]['as']) : 0);
                    if ($c >= $arrows) $f++;
                }
            }
            $shot[$i] = $n > 0;
            $full[$i] = $f;
        }
        $mostFull = $full ? max($full) : 0;
        $skip = array();
        $d['absent'] = array();
        foreach ($people as $i => $p) {
            $skip[$i] = !$shot[$i] && $mostFull >= DF_ABSENT_AFTER;
            if ($skip[$i]) $d['absent'][] = $d['archers'][$i];
        }

        foreach ($dists as $dist) {
            if (empty($info[$ses][$dist])) continue;
            $ends = $info[$ses][$dist]['ends'];
            $arrows = $info[$ses][$dist]['arrows'];
            $row = array('distance' => $dist, 'arrows' => $arrows, 'ends' => array());
            for ($e = 1; $e <= $ends; $e++) {
                $detail = '';
                $shooters = ''; // comme $detail, sans les archers qui n'ont encore aucune flèche
                $at = null;
                $byDevice = null;
                foreach ($people as $i => $p) {
                    if ($skip[$i]) {
                        $detail .= 'x';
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
                    if ($shot[$i]) $shooters .= substr($detail, -1);
                }
                $core = str_replace('x', '', $detail); // archers ignorés (aucune flèche dans la session)
                $status = $detail === '' ? 'empty' : df_end_status($core);
                $row['ends'][] = array(
                    'n' => $e,
                    's' => $status,
                    'd' => $detail,
                    // terminée par tous ceux qui tirent : sert au retard, pour qu'un absent sans statut DNS ne
                    // déclenche pas d'alerte pendant les DF_ABSENT_AFTER premières volées
                    'c' => in_array(df_end_status($shooters), array('ok', 'pending'), true),
                    'at' => $at,
                    'other' => ($byDevice !== null && $byDevice !== $d['id']), // envoyée par une autre tablette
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
