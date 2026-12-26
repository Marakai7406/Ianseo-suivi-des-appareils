# Historique des versions

## 1.1.3 — 2026-12-26

- Le module est désormais sous licence GNU LGPL v3 (`COPYING.LESSER`, `COPYING`), avec un fichier `NOTICE` et une mention dans chaque fichier source. Aucun changement de fonctionnement.

## 1.1.2 — 2026-12-25

Tout ce qui change depuis la 1.1.0. La 1.1.1, version de test, n'a pas été publiée : son contenu est inclus ici.

### Affichage

- La page n'affiche plus que le départ en cours : les tablettes connectées, et celles de ce départ qui se sont
  déconnectées, signalées par un bandeau rouge. Les tablettes éteintes d'un autre départ sont masquées et comptées
  dans le résumé ; le menu « Afficher » permet de voir un autre départ ou toutes les tablettes.
- L'infobulle d'une case se met à jour en direct pendant que la souris reste dessus.

### Correctifs proposés par Cédric (clepoittevin)

- Première volée d'un départ : la case ne passe plus en « importée » dès le premier archer envoyé. Un archer sans
  flèche n'est considéré comme absent qu'une fois qu'un autre archer de la tablette a terminé 2 volées. Un absent
  sans statut DNS ne déclenche pas d'alerte de retard (#2).
- Mode Lite : les archers de toutes les cibles regroupées sont affichés, pas seulement ceux de la première (#3).
- La recherche ne bloque plus la page quand une tablette n'a pas d'archers : sans cible, en phase finale… (#4).
- Si une autre compétition est ouverte dans un autre onglet, la page le signale au lieu d'afficher ses
  tablettes (#6).
- Les cartes ne sont plus redessinées sans raison ; changer une tablette de cible ne remplit plus le journal de
  fausses lignes ; une erreur du serveur s'affiche clairement, par exemple « HTTP 500 » (#9).

## 1.1.0 — 2026-12-05

- Le module s'appelle désormais « Suivi des appareils » (menu IANSEO et titre de la page).
- Le module est rangé dans le dossier `Suivi-des-appareils/`, à copier tel quel dans `Modules/Custom/`.
  Supprimer l'ancien dossier du module après installation.
- Dépôt GitHub renommé `Ianseo-suivi-des-appareils`.

## 1.0.1 — 2026-12-03

- Une requête sans réponse d'IANSEO est abandonnée au bout de 10 s : la page ne reste plus figée
  et affiche « IANSEO ne répond pas », puis réessaie au cycle suivant.
- Un archer sans aucune flèche dans la session (probablement absent, sans statut DNS) n'empêche
  plus sa cible de passer en « importée » et ne fait plus passer la tablette pour en retard.
  Il est signalé sur la carte et dans le détail des volées.
- Repère de connexion : une tablette sans contact avec IANSEO depuis un délai réglable
  (2, 5, 10 ou 15 min ; 5 par défaut) est grisée avec « Hors ligne depuis HH:MM ». Le résumé
  compte les tablettes hors ligne, et la référence de retard ne se calcule que sur les tablettes
  en ligne (dès qu'il y en a au moins deux).

## 1.0.0 — 2026-12-02

- Première version : une carte par tablette, état de chaque volée, alerte de retard, journal.
