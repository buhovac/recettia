# État de Marko, mis à jour le 2026-12-27

## Où j'en suis

MB-007 (suppression du compte sur PostgreSQL, O7) est codé et testé en local, sur SQLite et PostgreSQL 16 : transaction unique, déconnexion après la suppression, nouveau job CI « Tests on PostgreSQL 16 ».
MB-005 (page légale, PR #25) et MB-006 (fournisseur d'IA simulé, PR #26) sont fusionnés.
MB-004 est fusionné par la PR #11. Les PR #8, #9 et #10 sont fusionnées, leurs derniers critères restent à vérifier. D-003 et D-004 ont le statut « proposée ».

## Tickets ouverts

| Ticket | Sujet                                         | Statut                      |
| ------ | --------------------------------------------- | --------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin    | en cours (PR #8 fusionnée)  |
| MB-002 | Page d'accueil publique                       | en cours (PR #9 fusionnée)  |
| MB-003 | Quota mensuel et garde-fou de budget IA       | en cours (PR #10 fusionnée) |
| MB-004 | Tableau de bord et menu en français           | fusionné (PR #11)           |
| MB-005 | Page légale, transparence IA et fiche légale  | fusionné (PR #25)           |
| MB-006 | Fournisseur d'IA simulé et scénarios d'erreur | fusionné (PR #26)           |
| MB-007 | Suppression du compte sur PostgreSQL          | en cours                    |

## Prochaine action

1. Relire `git diff`, essayer la suppression avec un compte jetable, commiter et ouvrir la PR de MB-007.
2. Vérifier `AI_PROVIDER` dans le `.env` de production (l'ancien `.env.example` disait `fake`).
