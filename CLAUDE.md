# Suivi des appareils (tablettes Scorekeeper NG) pour IANSEO

Module IANSEO qui montre, tablette par tablette, l'état de chaque volée de qualification. Lecture seule.

## Règles de travail (John)
- Travail en local → John teste → push sur `dev`. `main` + tag uniquement sur décision de John. Jamais de push forcé.
- Mettre à jour ce CLAUDE.md (sur `dev`) à chaque nouvelle info de contexte. Poser des questions avant d'agir. Tout en français.
- Version : fichier `VERSION` + ligne du README + section en tête du `CHANGELOG.md` (semver).
- Fonctionnement d'IANSEO, tables, vocabulaire : base commune du projet Claude « Modules complémentaires Ianseo » (`kb/base-connaissance-ianseo.md`). Code de référence : dépôt `Marakai7406/Ianseo_20250210` (vérifier toute hypothèse sur le cœur dedans).

## État
- 1.0.1 (05/12/2026) ; tags et releases créés par `.github/workflows/release.yml` au push sur main quand VERSION change, à la racine ou dans `Suivi-des-appareils/`) : abandon d'une requête après 10 s, archer sans flèche ignoré, repère « Hors ligne depuis HH:MM », libellé « Série » au lieu de « D ».
- Utilisé avec Scorekeeper NG en mode **Lite** chez John.
- 1.1.0 (publiée le 05/12/2026 sans test, accord de John : simple renommage) : renommé « Suivi des appareils » (menu, titre), module dans `Suivi-des-appareils/` → `htdocs/Modules/Custom/Suivi-des-appareils/`. Ancien nom : « Suivi des tablettes », fichiers à la racine.
- Dépôt : `Marakai7406/Ianseo-suivi-des-appareils` (ancien nom `Ianseo-devices-follow`, renommage fait par John sur GitHub).
- `df_url()` utilise `basename()` : le nom du dossier n'est pas codé en dur.
- 1.1.2, publiée le 25/12/2026 sur décision de John après son test réel (il a écrit « 1.2.1 », inversion de chiffres) : infobulle maison (`.df-tip`, `data-tip`) mise à jour en direct, car le `title` du navigateur garde le texte du début du survol (retour de John).
- Test réel de la 1.1.1 par John (25/12/2026, une tablette, Lite) : tout est bon sauf l'infobulle figée. Il voit aussi des cartes d'un autre départ ou de cibles sans tablette connectée : ce sont des tablettes que IANSEO garde dans `IskDevices` avec leur dernier départ (`IskDvSchedKey`) et leur dernière cible ; PR #7 et #8 ne traitent pas ce cas. Décision de John (25/12/2026) : garder les déconnectées du départ, bien signalées ; masquer les autres départs. Fait en 1.1.2 (`currentSession()` et `markScope()` dans `follow.js`, menu « Afficher »). Une tablette connectée est toujours montrée, même sur un autre départ.
- 1.1.1 (25/12/2026), jamais publiée seule, incluse dans la 1.1.2. Demande de John : seulement les correctifs importants de Cédric (clepoittevin) dont l'absence d'impact est sûre. Repris par cherry-pick : PR #2, #3, #4, #6, #9. Laissés de côté jusqu'à un test : #5 (parcours/3D, change le calcul du retard), #7 (surtout Pro/Live), #8 (filtre des archers), #10 (workflow et README), #11 (détail figé après rafraîchissement, sans la cible).
- PR de Cédric : à chaque reprise d'un correctif, remercier et fermer sa PR (demande de John). #2, #3, #4, #6, #9 fermées le 25/12/2026 ; #5, #7, #8, #10, #11 et l'issue #1 restent ouvertes tant qu'elles ne sont pas reprises. Licence : voir plus bas.
- PR ouvertes revues face à la 1.1.2 (25/12/2026) : #7, #8, #10 toujours valables et sans conflit (#7 : l'ancien mode est en partie couvert par le filtre par départ ; #10 : « Requiert IANSEO à jour » trop strict). #5 en conflit, à adapter à `df_end_status()` et `c`, utile seulement en parcours/3D (et pour une volée incomplète au milieu). #11 en conflit et à réécrire : elle lit `title`, remplacé par `data-tip` ; le détail au toucher ne marche toujours pas en 1.1.2.
- Notes de version (demande de John, 25/12/2026) : la section du CHANGELOG d'une version publiée décrit tout ce qui change depuis la dernière version publiée sur `main`, correctifs de Cédric compris. Regrouper les versions de test jamais publiées avant de publier : le workflow ne reprend que la section de la version, et la session cloud ne peut pas modifier une release.
- Portée réelle du défaut corrigé par #2 : seulement la première volée d'un départ, si un archer a sa volée complète et que les autres n'ont aucune flèche dans tout le départ (1.1.0 et 1.0.1 : case verte + « Ignoré (aucune flèche) » jusqu'à la saisie des autres). Dès que les autres ont déjà tiré, ou si la volée envoyée est incomplète, la 1.1.0 affiche bien « partielle » : c'est ce que John a constaté sur la version non modifiée (25/12/2026).
- IANSEO 20250210 écrit `IskDtTargetNo` au format `1001A` (session + cible sur 3 chiffres + lettre), pas `1.1A` : `lib/data.php` ne lit que le second, donc jamais d'état « en attente » sur cette version. Non corrigé par les PR (#10 l'indique seulement dans le README).

## Structure (dans `Suivi-des-appareils/`)
- `menu.php` : visible si `$_SESSION['UseApi']` ∈ {11 Lite, 12 Pro, 13 Live} et `AclISKServer/'iskUser'` ≥ lecture.
- `index.php` (page), `api.php` → `lib/data.php::df_data()`, `assets/follow.js` (rafraîchit toutes les 3 s, `AbortController` 10 s, journal des changements), `assets/follow.css`.

## Logique (`lib/data.php`)
- Tablettes : `IskDevices` (AppVersion 11/12/13, hors portiques), batterie négative = en charge, `IskDvLastSeen` en UTC.
- Session : Lite → `IskDvSchedKey` = 'Q' + nb de distances (1 chiffre) + session ; Pro/Live → `getModuleParameter('ISK-NG','Sequence')[groupe]` (type 'Q', session, distances) + regroupement de cibles (`'Grouping'`, table `TargetGroups`), aussi en Lite (groupe 0).
- Archers : mêmes filtres que `Api/ISK-NG/config.php` (`EnAthlete=1`, `EnStatus<=1`, `QuIrmType=0`).
- `IskData` = tampon des volées pas encore importées (`IskDtTargetNo` = « session.cible+lettre ») ; ISK-NG supprime la ligne quand elle est identique à `Qualifications`.
- État par archer et volée : `p` en attente, `o` importée, `h` partielle, `-` rien, `x` ignoré. Statut de case : ok / pending / partial / none. `x` seulement après `DF_ABSENT_AFTER` (2) volées complètes d'un autre archer ; `c` = volée terminée par tous ceux qui tirent, seule valeur utilisée pour le retard (un absent ne crée pas de retard).
- Retard : écart à la médiane du groupe (Lite : même session), calculé sur les tablettes en ligne dès qu'il y en a deux.

## Bugs et leçons
- IANSEO garde les tablettes éteintes tant qu'on ne les retire pas : d'où le repère hors ligne.
- Un absent sans statut DNS laissait sa cible « partielle » et la tablette « en retard » : ignoré s'il n'a aucune flèche alors que les autres ont tiré.
- Sans réponse d'IANSEO la page restait figée : délai de 10 s.
- L'heure de réception n'existe que tant que la volée est dans `IskData`. IANSEO ne garde ni modèle ni IP des tablettes.

## Licence (décision de John, 26/12/2026)
- LGPL v3 (`LGPL-3.0-only`) pour tous les modules de John, actuels et futurs, sauf Entraîneurs (autre projet, non concerné). Mention obligatoire : « Idée originale et développement : Marakai7406 ».
- `COPYING` (GPL v3), `COPYING.LESSER` (LGPL v3) et `NOTICE` existent à la racine (pour GitHub) et dans `Suivi-des-appareils/` (pour rester avec le module installé) : garder les deux copies identiques. Tout nouveau fichier source reçoit l'en-tête SPDX.
- Buts de John : gratuit pour les clubs, intégration possible par l'équipe de IANSEO, idée toujours attribuée, pouvoir lui-même en tirer de l'argent, éviter la revente tel quel (la LGPL ne l'interdit pas).
- Contributions de Cédric (clepoittevin) : John a son accord écrit pour la LGPL v3 (26/12/2026), rien à lui redemander. Une autre licence (vente, intégration sous la licence de IANSEO) demande aussi son accord pour son code.
- IANSEO 20250210 n'est pas en LGPL : `LICENSE.txt` = FSL-1.1-ALv2 (usage non concurrent, puis Apache 2.0 deux ans après chaque version). Ne pas recopier de code de IANSEO dans un module sans le signaler dans `NOTICE`.
- `main` = `dev` = 1.1.3 (publiée le 26/12/2026 sur décision de John, sans test dans IANSEO) : ajout de la licence, aucun changement de fonctionnement.
