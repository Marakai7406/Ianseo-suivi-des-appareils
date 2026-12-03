# Historique des versions

## 1.0.1 — 2026-12-03

- Une requête sans réponse d'IANSEO est abandonnée au bout de 10 s : la page ne reste plus figée
  et affiche « IANSEO ne répond pas », puis réessaie au cycle suivant.
- Un archer sans aucune flèche dans la session (probablement absent, sans statut DNS) n'empêche
  plus sa cible de passer en « importée » et ne fait plus passer la tablette pour en retard.
  Il est signalé sur la carte et dans le détail des volées.

## 1.0.0 — 2026-12-02

- Première version : une carte par tablette, état de chaque volée, alerte de retard, journal.
