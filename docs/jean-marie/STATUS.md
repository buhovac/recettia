# État de Jean-Marie, mis à jour le 2026-12-14

## Où j'en suis

L'enregistrement d'une analyse comme brouillon (JM-002, issue #16) est codé et testé sur `feature/save-draft`, commit local non poussé.
Le menu QR public des allergènes (JM-003, issue #17) est codé et testé sur `feature/qr-menu`, qui part de `feature/save-draft`.
`target_margin` est confirmé en pourcentage (70 = 70 %).

## Tickets ouverts

| Ticket | Sujet                                   | Statut                               |
| ------ | --------------------------------------- | ------------------------------------ |
| JM-002 | Enregistrer une analyse comme brouillon | en cours (commit local, PR à ouvrir) |
| JM-003 | Menu QR public des allergènes           | en cours (après la PR de JM-002)     |

## Prochaine action

1. Relire `git diff main..feature/save-draft`, pousser la branche et ouvrir la PR (issue #16).
2. Après la fusion, `git rebase main` sur `feature/qr-menu`, pousser et ouvrir la PR (issue #17) avant le gel du 23 décembre.
3. Essayer Mes recettes et Menus dans le navigateur, connecté, avec l'IA simulée.
