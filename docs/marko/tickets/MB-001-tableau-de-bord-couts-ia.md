---
id: MB-001
titre: Tableau de bord des coûts IA et rôle admin
statut: en cours
branche: feature/admin-ai-cost-dashboard
créé: 2026-11-30
mis-à-jour: 2026-11-30
---

## Contexte

O4 : `ai_call_logs` enregistre chaque appel, mais rien ne lit cette table. Une page réservée aux admins montre le coût des appels. Hors périmètre : quotas et blocage des appels. Décision liée : D-001.

## Critères d'acceptation

- [x] `/admin/ai-usage` renvoie un visiteur vers la connexion, répond 403 à un non-admin et 200 à un admin (tests).
- [x] `user:make-admin` donne le rôle, `--revoke` le retire, et un email inconnu donne une erreur (tests).
- [x] Les sommes gardent 8 décimales et les jours sans appel valent zéro (tests).
- [x] Le budget compte tous les appels, quelle que soit la période (test).
- [x] Le seeder de démonstration refuse de tourner en production et ne crée pas de doublons (tests).
- [x] La migration passe sur PostgreSQL en local : aller, retour, aller.
- [x] La page a été regardée en largeur ordinateur et en 375 px, sans débordement.
- [ ] La PR est relue et fusionnée.
- [ ] Le premier admin existe en production et voit la page.

## Journal du ticket

- 2026-11-30 : créé, plan validé par Marko, code et tests écrits. Page vérifiée dans Chrome avec une base SQLite temporaire : budget normal, à plus de 80 % et dépassé, page sans appel, mode sombre.
