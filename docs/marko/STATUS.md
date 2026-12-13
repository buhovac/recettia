# État de Marko, mis à jour le 2026-12-14

## Où j'en suis

MB-006 (étape 2, O5) est codé et testé en local sur `feature/fake-ai-provider`, sans commit pour l'instant : fournisseur d'IA simulé, page `/admin/ai-provider`, résultat `rate_limited`, colonne `ai_call_logs.is_fake` et D-004.
MB-005 (page légale, étape 3, O7) est en revue sur `feature/legal-pages`.
MB-004 est fusionné par la PR #11. Les PR #8, #9 et #10 sont fusionnées, leurs derniers critères restent à vérifier. D-003 et D-004 ont le statut « proposée ».

## Tickets ouverts

| Ticket | Sujet                                         | Statut                      |
| ------ | --------------------------------------------- | --------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin    | en cours (PR #8 fusionnée)  |
| MB-002 | Page d'accueil publique                       | en cours (PR #9 fusionnée)  |
| MB-003 | Quota mensuel et garde-fou de budget IA       | en cours (PR #10 fusionnée) |
| MB-004 | Tableau de bord et menu en français           | fusionné (PR #11)           |
| MB-005 | Page légale, transparence IA et fiche légale  | en revue                    |
| MB-006 | Fournisseur d'IA simulé et scénarios d'erreur | en cours                    |

## Prochaine action

1. Essayer chaque scénario dans un navigateur, relire `git diff`, commiter et ouvrir la PR de MB-006.
2. Avant le déploiement, vérifier `AI_PROVIDER` dans le `.env` de production (l'ancien `.env.example` disait `fake`).
3. Après la fusion de MB-005, résoudre le conflit attendu sur ce fichier `STATUS.md`.
