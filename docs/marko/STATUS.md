# État de Marko, mis à jour le 2026-11-30

## Où j'en suis

MB-001 : le tableau de bord des coûts IA (O4) est codé et vérifié en local, sur la branche `feature/admin-ai-cost-dashboard`.
Rien n'est encore commité. Il manque la relecture, la PR et la création du premier admin en production.
Les quotas par utilisateur (O4) restent à faire.

## Tickets ouverts

| Ticket | Sujet                                      | Statut   |
| ------ | ------------------------------------------ | -------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin | en cours |

## Prochaine action

1. Relire `git diff` et les nouveaux fichiers, commiter et ouvrir la PR.
2. Signaler au groupe dans la PR que le schéma du README passe de `role` à `is_admin`. La case « Roles » d'O3 reste ouverte.
3. Après le déploiement, sur le serveur : `php artisan user:make-admin <email>`, puis ouvrir `/admin/ai-usage`.
