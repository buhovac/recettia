---
id: MB-002
titre: Page d'accueil publique de recettIA
statut: en cours
branche: feature/landing-page
créé: 2026-11-30
mis-à-jour: 2026-11-30
---

## Contexte

O6 : remplacer la page d'accueil du kit Laravel par une page recettIA en français. Elle ne présente comme disponible que ce qui existe. Le reste porte la mention « À venir ».

## Critères d'acceptation

- [x] `/` affiche la page aux visiteurs et aux utilisateurs connectés (tests).
- [x] Le bouton principal mène à l'inscription, à la connexion si l'inscription est fermée, ou à l'analyse pour un utilisateur connecté (props testées, liens vus à l'écran sauf inscription fermée).
- [x] Les allergènes de la démo viennent de `Allergen::label()` (test).
- [x] Aucun formulaire ne collecte de données, et la page ne charge rien depuis un autre site.
- [x] Aucun débordement de 320 à 1280 px, et les textes respectent le contraste AA.
- [x] La photo ne montre plus l'écran avec la comparaison de prix.
- [ ] Les droits d'utilisation de la photo sont confirmés.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-11-30 : créé, plan validé par Marko, page et tests écrits, puis page vérifiée dans Chrome.
- 2026-11-30 : `STATUS.md` et le journal du jour sont sur la branche `feature/admin-ai-cost-dashboard`. Pour éviter un conflit, ils seront mis à jour après sa fusion (accord de Marko).
