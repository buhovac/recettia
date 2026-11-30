# État de Marko, mis à jour le 2026-11-30

## Où j'en suis

MB-004 : le nouveau tableau de bord et le menu en français sont codés et testés en local, sur la branche `feature/dashboard-home`, sans commit pour l'instant.
Les PR #8, #9 et #10 sont fusionnées, leurs derniers critères restent à vérifier. D-003 garde le statut « proposée » dans son fichier.

## Tickets ouverts

| Ticket | Sujet                                      | Statut                      |
| ------ | ------------------------------------------ | --------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin | en cours (PR #8 fusionnée)  |
| MB-002 | Page d'accueil publique                    | en cours (PR #9 fusionnée)  |
| MB-003 | Quota mensuel et garde-fou de budget IA    | en cours (PR #10 fusionnée) |
| MB-004 | Tableau de bord et menu en français        | en cours                    |

## Prochaine action

1. Essayer le menu utilisateur et le bouton du menu latéral à la souris et au clavier, relire `git diff` et les nouveaux fichiers de MB-004, commiter et ouvrir la PR.
2. En production, choisir `AI_BUDGET_USD` et `AI_QUOTA_MONTHLY` (voir D-003), puis vérifier le quota, le budget et `/admin/ai-usage`. Confirmer les droits de la photo (MB-002).
3. Créer les tickets suivants : passage en français (connexion, paramètres, locale), remplacement des trois favicons.
