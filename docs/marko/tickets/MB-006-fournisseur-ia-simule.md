---
id: MB-006
titre: Fournisseur d'IA simulé et scénarios d'erreur choisis par un admin (étape 2, O5)
statut: fusionné
branche: feature/fake-ai-provider
créé: 2026-12-14
mis-à-jour: 2026-12-27
---

## Contexte

O5 : montrer chaque erreur de l'IA à la demande, sans dépenser de crédit ni attendre une vraie panne. Un admin choisit à l'exécution le mode réel ou simulé et un scénario, sans toucher au `.env` du serveur. Décision liée : D-004. Hors périmètre : `Legal.vue` et `docs/fiche-legale.md` (MB-005, en revue).

## Critères d'acceptation

- [x] Le mode simulé remplace seulement l'appel au modèle ; validation, résultat, journal et messages restent réels (tests par scénario sur la vraie route).
- [x] Sept scénarios, dont `rate_limited`, nouveau résultat aussi pour les vrais HTTP 429 et 502/503/504 (tests).
- [x] Les appels simulés ont `is_fake`, coûtent zéro, ne consomment pas de quota et ne comptent ni dans le budget ni dans les totaux (tests).
- [x] `/admin/ai-provider` : invité redirigé, non-admin 403, admin lit et change, valeurs invalides refusées, valeur inconnue = réel (tests).
- [x] Mention « Mode démonstration » sur l'écran d'analyse en mode simulé.
- [ ] Essayé dans un navigateur : chaque scénario, la mention, le badge « Simulé », le retour au mode réel.
- [ ] `AI_PROVIDER` vérifié dans le `.env` de production avant le déploiement.
- [ ] La PR est relue, fusionnée et migrée en production.

## Journal du ticket

- 2026-12-14 : créé. Code, tests et documentation écrits. Tests, Pint, Larastan, `vp check`, `types:check` et build passent en local. Pas encore vu dans un navigateur.
- 2026-12-27 : PR #26 fusionnée ; statut corrigé.
