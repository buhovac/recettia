# État de Marko, mis à jour le 2026-12-27

## Où j'en suis

MB-011 (O3, O7) est codé et testé en local sur `feat/legal-update` : recettIA n'envoie aucun e-mail, la réinitialisation du mot de passe par e-mail est désactivée.
MB-010 (O7) est commité sur `feat/legal-update`, basée sur `feat/invoice-simulated-mode` : `/legal` et la fiche légale remises à jour, messages d'erreur sans texte de l'utilisateur, issues 21 à 24.
MB-009 (O5) est commité sur `feat/invoice-simulated-mode`, basée sur `feat/stage6-tiers` : le mode simulé couvre aussi les factures, et le journal de Laravel ne reçoit plus ni nom de fichier ni base64.
MB-008 (étape 6, O6) est commité sur `feat/stage6-tiers`, PR pas encore ouverte : offres Free et Pro, `/tarifs`, `/admin/users`, coûts par fonction et D-005.
MB-007 (suppression du compte sur PostgreSQL) est en revue, PR #35.
MB-005 (page légale, PR #25) et MB-006 (fournisseur d'IA simulé, PR #26) sont fusionnés.
MB-004 est fusionné par la PR #11. Les PR #8, #9 et #10 sont fusionnées, leurs derniers critères restent à vérifier. D-001, D-003, D-004 et D-005 ont le statut « acceptée ».

## Tickets ouverts

| Ticket | Sujet                                              | Statut                      |
| ------ | -------------------------------------------------- | --------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin         | en cours (PR #8 fusionnée)  |
| MB-002 | Page d'accueil publique                            | en cours (PR #9 fusionnée)  |
| MB-003 | Quota mensuel et garde-fou de budget IA            | en cours (PR #10 fusionnée) |
| MB-004 | Tableau de bord et menu en français                | fusionné (PR #11)           |
| MB-005 | Page légale, transparence IA et fiche légale       | fusionné (PR #25)           |
| MB-006 | Fournisseur d'IA simulé et scénarios d'erreur      | fusionné (PR #26)           |
| MB-007 | Suppression du compte sur PostgreSQL               | en revue (PR #35)           |
| MB-008 | Offres Free et Pro, page /tarifs (O6)              | en cours                    |
| MB-009 | Mode simulé pour les factures (O5)                 | en cours                    |
| MB-010 | Page légale et fiche remises à jour (O7)           | en cours                    |
| MB-011 | Pas de réinitialisation du mot de passe par e-mail | en cours                    |

## Prochaine action

1. Relire `git diff`, essayer `/tarifs` et `/admin/users` dans un navigateur, ouvrir la PR de MB-008, puis celle de MB-009.
2. Fusionner d'abord la PR #35 : la page légale promet la suppression du compte. Puis PR de MB-010, avec la décision de l'issue 18, les cookies en production (issue 20) et le marquage chez le fournisseur.
3. Avant la remise, reporter les coûts moyens de production dans D-005 et vérifier `AI_PROVIDER` et `AI_QUOTA_MONTHLY` dans le `.env` de production.
