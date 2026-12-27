---
id: MB-008
titre: Offres Free et Pro, page /tarifs et changement d'offre par un admin (étape 6, O6)
statut: en cours
branche: feat/stage6-tiers
créé: 2026-12-27
mis-à-jour: 2026-12-27
---

## Contexte

O6 : un prix qui découle des coûts observés, sans aucune vente (issue #21). Décision liée : D-005. Hors périmètre : `Legal.vue` et `docs/fiche-legale.md`, mis à jour dans une PR à part.

## Critères d'acceptation

- [x] `users.tier` (Free par défaut), non assignable en masse ; quota : admin, puis limite personnelle, puis offre (tests).
- [x] `/tarifs` : publique, sans bouton de commande, avec la mention « aucune vente, aucun paiement » (tests).
- [x] `/admin/users` et `user:set-tier` changent l'offre (tests).
- [x] Le tableau de bord montre l'offre et un lien vers `/tarifs`.
- [x] Les coûts IA sont détaillés par fonction, sans les appels simulés (tests).
- [x] D-005, la page et le README ont les mêmes nombres (test).
- [ ] Mesures de production reportées dans D-005 avant la remise.
- [ ] Essayé dans un navigateur : `/tarifs` à 375 px, changement d'offre, blocage à 20 appels.
- [ ] PR juridique : `Legal.vue` et `docs/fiche-legale.md`.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-12-27 : créé. Code, tests et documentation écrits.
