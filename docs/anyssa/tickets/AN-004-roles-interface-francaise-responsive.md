---
id: AN-004
titre: Rôles, interface en français et vérification responsive (étape 7, O3)
statut: terminé
branche: feature/french-ui-and-roles
créé: 2026-12-07
mis-à-jour: 2026-12-14
---

## Contexte

Étape 7 de la feuille de route (« plan to the finish line »), à finir pour le 8 décembre, avant la revue n°2 du 15 décembre. O3 demande des comptes, des rôles et une interface responsive. Les rôles existent déjà dans le code (`is_admin`, règle `viewAiUsage`) mais ne sont pas décrits. Les écrans de connexion et de réglages viennent du kit de départ et sont encore en anglais.

## Critères d'acceptation

- [x] La langue de l'application est `fr` (`config/app.php`, `.env.example`), et `<html lang="fr">`.
- [x] Les messages de validation, de connexion et de mot de passe sont en français (`lang/fr/`, `lang/fr.json`), avec un test.
- [x] Les pages de connexion, d'inscription, de mot de passe oublié et réinitialisé, de confirmation, de double authentification et de vérification de l'e-mail sont en français.
- [x] Les pages de réglages (profil, sécurité, apparence) et les composants partagés (clés d'accès, double authentification, suppression du compte, menu, textes pour lecteurs d'écran) sont en français.
- [x] Le README décrit les deux rôles (restaurateur, admin) et ce que chacun peut ouvrir.
- [x] Un test montre ce que l'invité, le restaurateur et l'admin peuvent ouvrir.
- [x] Les trois favicons (SVG, ICO, Apple touch) reprennent le logo recettIA.
- [x] Les pages principales sont vérifiées à 320, 375, 768 et 1280 px, en clair et en sombre, et au clavier seul ; la checklist est dans `docs/anyssa/`.
- [x] Pint, Larastan, `npm run check`, `npm run types:check`, le build et tous les tests Pest passent.

## Journal du ticket

- 2026-12-07 : créé ; branche créée depuis `main` (5e81019). Plan découpé en 5 lots, validé par Anyssa.
- 2026-12-07 : lots 1 à 3 confiés à des sous-agents (langue serveur, pages de connexion, réglages et composants), relus ; lot 4 (rôles, favicons) fait. Pages d'erreur (403, 404, 419, 429, 500, 503) traduites aussi, avec `lang="fr"`. Vérification dans le navigateur : voir `docs/anyssa/verifications/2026-12-07-etape-7-responsive.md` ; trois contrastes trop faibles corrigés. Pages vues en vrai : connexion, inscription, mot de passe oublié, confirmation du mot de passe, réglages, tableau de bord, analyse, coûts IA ; réinitialisation, défi 2FA et vérification d'e-mail relues dans le diff seulement. CI locale : Pint, Larastan, `vp check`, `types:check`, build et Pest (172 réussis, 9 ignorés) passent.
- 2026-12-14 : fusionné dans `main` par la PR #13.
- Restent en anglais, choix assumé : les erreurs renvoyées par la bibliothèque des clés d'accès (hors périmètre du cours).
