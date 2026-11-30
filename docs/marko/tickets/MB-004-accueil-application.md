---
id: MB-004
titre: Tableau de bord utile et menu de l'application en français
statut: en cours
branche: feature/dashboard-home
créé: 2026-11-30
mis-à-jour: 2026-11-30
---

## Contexte

Remplacer le tableau de bord vide du kit Laravel par une carte « Vos analyses », et retirer les restes du kit dans le menu. Hors périmètre : traduction des pages de connexion et de paramètres, favicons, `AppHeader.vue` et `AppHeaderLayout.vue`. Décision liée : D-003.

## Critères d'acceptation

- [x] `/dashboard` renvoie un visiteur vers la connexion et répond 200 à un utilisateur connecté (tests).
- [x] La page reçoit le quota (normal, personnalisé, atteint, zéro, illimité) et `budgetExhausted` (tests).
- [x] Les props propres à la page ne contiennent aucun montant (test).
- [x] Budget épuisé : le message passe avant celui du quota, et le bouton d'analyse disparaît, même pour un admin (vu à l'écran).
- [x] Le lien « Voir les coûts IA » est visible pour un admin, même quand le budget est épuisé, et caché pour les autres (vu à l'écran).
- [x] Le menu n'a plus de lien externe, montre le logo recettIA et ses textes visibles sont en français (vu à l'écran).
- [x] Aucun débordement horizontal à 375 px avec le budget épuisé, vue admin (vu dans une iframe de 375 px).
- [ ] Le menu utilisateur et le bouton du menu latéral sont essayés à la souris et au clavier.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-11-30 : créé, plan validé par Marko, code et tests écrits. Page vérifiée dans Chrome avec une base SQLite temporaire et une clé vide : quota normal, bas et à zéro, admin, budget épuisé (utilisateur et admin), menu réduit, mode sombre (quota bas).
- 2026-11-30 : les clics et les touches envoyés par l'outil n'arrivaient pas au menu utilisateur. Ce menu et le menu latéral ont été ouverts par script. `SidebarRail.vue` est traduit, mais n'est pas affiché dans l'application.
