---
id: JM-002
titre: Enregistrer une analyse comme brouillon (O1, issue #16)
statut: en cours
branche: feature/save-draft
créé: 2026-12-14
mis-à-jour: 2026-12-14
---

## Contexte

Étape 1, deuxième partie : la PR #14 a livré les tables et les modèles. Il manquait le bouton qui transforme une analyse réussie en plat brouillon (BR12), avec la correspondance des ingrédients à la liste de prix (BR07) et le texte de la recette gardé dans `dishes.recipe_text`. L'issue #16 demande de mettre à jour la page de confidentialité dans la même PR.

## Critères d'acceptation

- [x] Rien n'est enregistré par l'analyse seule ; un bouton « Enregistrer comme brouillon » apparaît après une analyse réussie.
- [x] `POST /recipes/drafts` relit la recette validée depuis la session, jamais depuis le navigateur.
- [x] `App\Actions\SaveDraftDish` crée le `Dish`, les `RecipeItem` et les `DishAllergen` dans une seule transaction (test : un échec ne laisse rien).
- [x] Un ingrédient est retrouvé par son nom exact, casse ignorée (accents compris), dans la liste de prix du chef seulement ; sinon `needs_price`.
- [x] Un double clic ne crée pas deux brouillons ; une analyse ratée efface l'ancienne recette en attente.
- [x] Page « Mes recettes » (`GET /recipes`) : seulement les plats du chef.
- [x] Ligne « Analyse » de `/legal`, fiche légale et README mis à jour.
- [x] Tests, Pint, PHPStan, vue-tsc et lint passent ; tests du brouillon verts aussi sur PostgreSQL.
- [ ] PR ouverte et relue par Marko et Anyssa.

## Journal du ticket

- 2026-12-14 : créé, codé avec Claude, 10 tests ; commit local, en attente de l'accord de Jean-Marie pour pousser.
