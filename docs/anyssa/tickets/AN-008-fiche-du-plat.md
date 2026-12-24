---
id: AN-008
titre: Fiche du plat : coût par portion, marge et prix manquants (O1)
statut: en cours
branche: feature/dish-cost-sheet
créé: 2026-12-24
mis-à-jour: 2026-12-24
---

## Contexte

Fin de l'étape 4 de la feuille de route. Le calcul du coût (AN-005) et la liste de prix (AN-006) sont fusionnés, mais aucun écran n'utilise encore le calcul : le chef ne voit nulle part ce que coûte son plat. Cette branche ajoute une page par plat (la fiche), la marge cible, le lien à la main entre une ligne de recette et la liste de prix, et des données de démonstration. Aucun appel au modèle (BR08) : tout vient de `FoodCostCalculator`.

Deux choix faits avec Anyssa le 2026-12-24 :

- la marge suit le README : le chef saisit une **marge cible** (en %, colonne `dishes.target_margin` qui existe déjà), le code calcule le prix de vente conseillé et le ratio de coût matière. Pas de colonne « prix de vente » : pas de migration ;
- la fiche s'ouvre **dès le brouillon**, avec un bandeau « allergènes non confirmés » qui s'imprime aussi.

La page de modification d'un plat (`recipes.edit`) est celle de Jean-Marie (PR #33) : la fiche (`recipes.show`) est une page à part.

## Critères d'acceptation

- [ ] `GET recipes/{dish}` affiche la fiche : lignes avec quantité, perte, prix et coût, statut de chaque ligne, total connu, coût par portion, allergènes. Le plat d'un autre chef donne 403 (BR01), un visiteur est renvoyé vers la connexion.
- [ ] Un plat en brouillon affiche le bandeau « allergènes non confirmés ».
- [ ] Un coût incomplet (prix manquant ou unités incompatibles) est signalé et aucun prix conseillé n'est affiché (BR13).
- [ ] Un bouton imprime la fiche, sans menu ni boutons dans l'aperçu avant impression.
- [ ] Un lien « Fiche et coût » part de la liste « Mes recettes ».
- [ ] La marge cible se modifie sur la fiche (de 0 inclus à 100 exclu) ; le prix conseillé et le ratio s'affichent si le coût est complet ; changer la marge ne repasse pas un plat validé en brouillon.
- [ ] Une ligne sans prix ou aux unités incompatibles se relie à un ingrédient de la liste de prix du chef, et se délie ; l'ingrédient d'un autre chef et la ligne d'un autre plat sont refusés (BR01).
- [ ] Le seeder de démo se relance sans doublons : environ 10 ingrédients et 4 plats (complet validé, incomplet, unités incompatibles, brouillon), et un test vérifie leurs coûts.
- [ ] Aucun appel au modèle dans le code ajouté.
- [ ] Pint, Larastan, Pest et `npm run check` passent.
- [ ] Les pages sont regardées dans un navigateur : ordinateur et 375 px, mode clair et sombre.
- [ ] Le README décrit la fiche du plat.

## Questions ouvertes

- TVA (prix HT ou TTC) et remises (-10 %) ne sont pas traitées : le prix lu sur la facture est le prix imprimé.
- Les modèles `Dish`, `Ingredient` et `RecipeItem` n'ont pas de factory (étape 1 de Jean-Marie) : le seeder et les tests créent leurs lignes directement.
- L'étape 1 prévoyait aussi D-002 (propriété des données) : absente de `docs/decisions/`.

## Journal du ticket

- 2026-12-24 : créé ; branche créée depuis `main` (bdf1599, fusion de la PR #33).
