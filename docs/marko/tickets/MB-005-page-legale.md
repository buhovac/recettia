---
id: MB-005
titre: Page légale publique, transparence IA et fiche légale (étape 3, O7)
statut: en cours
branche: feature/legal-pages
créé: 2026-12-13
mis-à-jour: 2026-12-13
---

## Contexte

Le devoir de la semaine 6 demande, pour le mardi 15 décembre 18:00, une vraie page légale en production, liée depuis toutes les pages, en trois parties (mentions légales, confidentialité, transparence IA), et le fichier `docs/fiche-legale.md`. Règle du professeur : chaque promesse de la page doit correspondre au code. Ce qui n'est pas encore construit va dans la liste des changements de la fiche, pas sur la page.

## Critères d'acceptation

- [x] `/legal` (route `legal`) est publique et a trois sections ancrées avec un sommaire (tests).
- [x] La page nomme le modèle lu dans `config/ai.php`, jamais dans `.env` (test).
- [x] Le lien vers la page est présent sur l'accueil, les écrans de connexion et toutes les pages connectées (test sur les trois gabarits).
- [x] L'écran d'analyse affiche une phrase sur l'IA avec un lien vers `/legal#transparence-ia`, et le résultat porte « Généré par IA » et `data-ai-generated="true"`.
- [x] Supprimer son compte efface plats, lignes, allergènes, ingrédients et menus, et garde le journal IA avec `user_id` à null (test).
- [x] `docs/fiche-legale.md` : cinq questions, traitements, changements à faire, promesses de la page, questions.
- [ ] Adresse de contact remplacée (`PUT_EMAIL_HERE` dans `Legal.vue`).
- [ ] Colonne « case de l'arbre » remplie depuis le chapitre du cours.
- [ ] Cookies vérifiés dans un vrai navigateur (F12), navigation privée, avant et après connexion.
- [ ] Page lue à 320 px et en mode sombre dans un navigateur.
- [ ] Issues GitHub créées et numéros reportés dans la fiche.
- [ ] La PR est relue, fusionnée et la page est en production.

## Journal du ticket

- 2026-12-13 : créé. Page, pied de page commun, marquage de l'écran d'analyse, tests et fiche écrits. Les tests, Pint, Larastan, `vp check`, `types:check` et le build passent en local. Pas encore vu dans un navigateur.
