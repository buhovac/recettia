# État de Marko, mis à jour le 2026-11-30

## Où j'en suis

MB-003 : le quota mensuel et le garde-fou de budget (O4) sont codés et testés en local, sur la branche `feature/ai-quota`, sans commit pour l'instant.
Les PR #8 et #9 sont fusionnées, leurs derniers critères restent à vérifier. D-003 est proposée.

## Tickets ouverts

| Ticket | Sujet                                      | Statut                     |
| ------ | ------------------------------------------ | -------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin | en cours (PR #8 fusionnée) |
| MB-002 | Page d'accueil publique                    | en cours (PR #9 fusionnée) |
| MB-003 | Quota mensuel et garde-fou de budget IA    | en cours                   |

## Prochaine action

1. Relire `git diff` et les nouveaux fichiers de MB-003, commiter et ouvrir la PR.
2. Après le déploiement, choisir `AI_BUDGET_USD` et `AI_QUOTA_MONTHLY` en production (voir les limites dans D-003).
3. Vérifier que l'admin voit `/admin/ai-usage` en production (MB-001) et confirmer les droits de la photo (MB-002).
