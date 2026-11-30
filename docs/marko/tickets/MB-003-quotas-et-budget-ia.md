---
id: MB-003
titre: Quota mensuel par utilisateur et garde-fou de budget IA
statut: en cours
branche: feature/ai-quota
créé: 2026-11-30
mis-à-jour: 2026-11-30
---

## Contexte

O4 et O6 : empêcher qu'un compte épuise la clé OpenRouter partagée. Hors périmètre : offres Free et Pro, page de tarifs. Décision liée : D-003.

## Critères d'acceptation

- [x] Seuls `success` et `no_ingredients` consomment le quota du mois UTC en cours (tests).
- [x] Quota atteint : le modèle n'est pas appelé, une ligne à coût zéro est écrite et le message français s'affiche (tests).
- [x] Budget atteint : tout appel est bloqué, même pour un admin ; un plafond à 0 désactive le garde-fou (tests).
- [x] La page d'analyse reçoit les analyses restantes, la limite et la date de renouvellement, et « illimité » pour un admin (tests).
- [x] `user:set-quota` fixe une limite, la retire avec `default` et refuse un email inconnu ou une limite invalide (tests).
- [x] Le tableau de bord montre les deux nouveaux résultats et le quota des utilisateurs (tests).
- [x] La migration passe sur PostgreSQL en local : aller, retour, aller.
- [x] La page d'analyse et le tableau de bord ont été regardés à l'écran, en largeur ordinateur.
- [ ] La PR est relue et fusionnée.
- [ ] Le quota et le budget sont vérifiés en production.

## Journal du ticket

- 2026-11-30 : créé, plan validé par Marko, code et tests écrits.
- 2026-11-30 : migration vérifiée sur PostgreSQL (aller, retour, aller). Pages vérifiées dans Chrome, avec une base SQLite temporaire et une clé vide : quota bas, quota atteint, admin, budget dépassé, tentatives bloquées seules. Non vérifiés à l'écran : 375 px, mode sombre, lecteur d'écran, plafond à 0.
