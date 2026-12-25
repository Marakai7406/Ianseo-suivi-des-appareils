# Suivi des appareils (Scorekeeper NG)

Version 1.1.2

Module complémentaire IANSEO : affiche en direct chaque tablette Scorekeeper NG rattachée à la
compétition ouverte et l'état de ses volées de qualification, pour contrôler volée par volée que
les scores remontent bien.

Menu : **Modules › Suivi des appareils** (visible si la compétition utilise ISK NG Lite, Pro ou
Live et que le poste a au moins le droit « ISK – utilisateur » en lecture).

## Ce que montre chaque carte

- cible(s) de la tablette, code de la tablette (et groupe ISK hors mode Lite) ;
- batterie (🔌 = en charge), version de Scorekeeper, session si la compétition en a plusieurs ;
- une case par volée et par distance de la séquence du groupe :
  - gris : rien reçu ;
  - hachuré jaune : partielle (flèches ou archers manquants) ;
  - orange : reçue, en attente d'import (table tampon `IskData`) ;
  - vert : importée dans les scores IANSEO ;
- la dernière volée reçue et son heure ;
- « Hors ligne depuis HH:MM », bandeau rouge et carte grisée, si la tablette n'a pas contacté IANSEO depuis le délai
  choisi (5 min par défaut). IANSEO garde les tablettes enregistrées tant qu'on ne les retire pas
  de sa page de gestion des appareils ISK : une tablette éteinte du départ en cours reste donc affichée.
  Celles d'un autre départ sont masquées (menu « Afficher » pour les voir) ; le départ en cours est celui de la
  majorité des tablettes connectées ;
- un bandeau rouge si la tablette a N volées de retard (réglable) sur la médiane de son groupe
  (en mode Lite : sur les autres tablettes de la même session).

Le survol d'une case donne le détail archer par archer. Le journal à droite liste chaque
changement (volée reçue, importée, modifiée…) depuis l'ouverture de la page.

## Limites

- Qualifications seulement ; les groupes en phase finale sont signalés mais non suivis.
- L'heure de réception n'est connue par IANSEO que tant que la volée est en attente d'import ;
  une fois importée, la page affiche l'heure à laquelle elle l'a vue changer.
- Mode Lite : la session et la cible sont celles choisies dans la tablette (IskDvSchedKey =
  'Q' + nb de distances + session). Les volées y sont importées immédiatement, l'état orange
  est donc rare.
- IANSEO ne conserve ni le modèle ni l'adresse IP des tablettes.
- Un archer qui n'a aucune flèche dans la session, alors qu'un autre archer de la tablette a déjà
  terminé 2 volées, est considéré comme absent : il est ignoré dans l'état des volées et le calcul du retard, et
  signalé sur la carte (« Ignoré (aucune flèche) »). Avant ce seuil, la volée reste « partielle », sans déclencher d'alerte
  de retard.
- Une requête sans réponse d'IANSEO est abandonnée au bout de 10 s ; la page réessaie au cycle suivant.

Lecture seule : le module ne modifie rien dans la base IANSEO.

## Installation

Requiert IANSEO à jour (testé sur 2026-10-26) : sur la version 2025-02-10 jamais mise à jour, ISK-NG enregistre
les volées reçues sous un autre format et l'état « en attente d'import » n'apparaît pas.

Extraire le zip de la release, puis copier **le dossier `Suivi-des-appareils`** (celui qui contient `menu.php`)
dans `htdocs/Modules/Custom/` (sous Windows : `C:\ianseo\htdocs\Modules\Custom\`). Sous Windows, « Extraire
tout » crée un dossier au nom du zip autour : ne pas copier ce dossier-là, sinon le module n'apparaît pas.

Avant la 1.1.0, les fichiers étaient à la racine du dépôt : le dossier installé porte alors le nom de l'archive
téléchargée (par exemple `Ianseo-devices-follow-main`). Le supprimer, sinon le module apparaît deux fois dans le
menu.

## Fichiers (dans `Suivi-des-appareils/`)

- `menu.php` : entrée de menu ;
- `index.php` : la page ;
- `api.php` + `lib/data.php` : lecture de `IskDevices`, `IskData`, `Qualifications` ;
- `assets/follow.js`, `assets/follow.css` : affichage, rafraîchissement toutes les 3 s.
