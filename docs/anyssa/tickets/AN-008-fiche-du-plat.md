---
id: AN-008
titre: Fiche du plat : coût par portion, marge et prix manquants (O1)
statut: en cours
branche: feature/dish-cost-sheet
créé: 2026-12-24
mis-à-jour: 2026-12-29
---

## Contexte

Fin de l'étape 4 de la feuille de route. Le calcul du coût (AN-005) et la liste de prix (AN-006) sont fusionnés, mais aucun écran n'utilise encore le calcul : le chef ne voit nulle part ce que coûte son plat. Cette branche ajoute une page par plat (la fiche), la marge cible, le lien à la main entre une ligne de recette et la liste de prix, et des données de démonstration. Aucun appel au modèle (BR08) : tout vient de `FoodCostCalculator`.

Deux choix faits avec Anyssa le 2026-12-24 :

- la marge suit le README : le chef saisit une **marge cible** (en %, colonne `dishes.target_margin` qui existe déjà), le code calcule le prix de vente conseillé et le ratio de coût matière. Pas de colonne « prix de vente » : pas de migration ;
- la fiche s'ouvre **dès le brouillon**, avec un bandeau « allergènes non confirmés » qui s'imprime aussi.

La page de modification d'un plat (`recipes.edit`) est celle de Jean-Marie (PR #33) : la fiche (`recipes.show`) est une page à part.

## Critères d'acceptation

- [x] `GET recipes/{dish}` affiche la fiche : lignes avec quantité, perte, prix et coût, statut de chaque ligne, total connu, coût par portion, allergènes. Le plat d'un autre chef donne 403 (BR01), un visiteur est renvoyé vers la connexion. (12 tests ; vu dans le navigateur sur une base jetable, 403 compris.)
- [x] Un plat en brouillon affiche le bandeau « allergènes non confirmés ». (Test et navigateur.)
- [x] Un coût incomplet (prix manquant ou unités incompatibles) est signalé et aucun prix conseillé n'est affiché (BR13). Sans aucune ligne chiffrée, les totaux montrent un tiret et non « 0,00 € ». (Tests et navigateur.)
- [ ] Un bouton imprime la fiche, sans menu ni boutons dans l'aperçu avant impression. Le bouton existe et les règles d'impression ont été appliquées à la page dans le navigateur (menu, en-tête, boutons, pied de page masqués, tableau à la place des cartes, texte foncé sur blanc), mais l'aperçu avant impression réel (Ctrl+P) n'a pas été regardé.
- [x] Un lien « Fiche et coût » part de la liste « Mes recettes ». (Navigateur.)
- [x] La marge cible se modifie sur la fiche (de 0 inclus à 100 exclu, virgule acceptée, vide = retirer) ; le prix conseillé et le ratio s'affichent si le coût est complet ; changer la marge ne repasse pas un plat validé en brouillon. (25 tests ; navigateur : 72,5 donne 0,73 € et 27,5 %, 100 est refusé avec la saisie gardée, le champ vide retire la marge.)
- [x] Une ligne sans prix ou aux unités incompatibles se relie à un ingrédient de la liste de prix du chef, et se délie ; l'ingrédient d'un autre chef et la ligne d'un autre plat sont refusés (BR01). (17 tests ; navigateur : relier « crème » à « Lait entier » ajoute 0,16 € au total, délier le retire.)
- [x] Le seeder de démo se relance sans doublons : 12 ingrédients et 4 plats (complet validé, brouillon incomplet, unités incompatibles, brouillon complet), et un test vérifie leurs coûts à la main. (9 tests ; lancé deux fois sur une base jetable : mêmes nombres.)
- [x] Aucun appel au modèle dans le code ajouté. (Recherche de `Agent`, `Analyzer`, `OpenRouter` dans les fichiers de la branche : rien.)
- [x] Pint, Larastan, Pest et `npm run check` passent. (Pest : 612 tests, 603 réussis, 9 ignorés comme avant.)
- [ ] Les pages sont regardées dans un navigateur : ordinateur et 375 px, mode clair et sombre. Fait : ordinateur en sombre et en clair, 375 px en sombre. Pas fait : 375 px en mode clair, et la liste de prix de la démo à 375 px.
- [x] Le README décrit la fiche du plat.

## Questions ouvertes

- TVA (prix HT ou TTC) et remises (-10 %) ne sont pas traitées : le prix lu sur la facture est le prix imprimé.
- Les modèles `Dish`, `Ingredient` et `RecipeItem` n'ont pas de factory (étape 1 de Jean-Marie) : le seeder et les tests créent leurs lignes directement.
- L'étape 1 prévoyait aussi D-002 (propriété des données) : absente de `docs/decisions/`.
- Les listes déroulantes de prix coupent les noms longs dans la colonne « Prix » sur ordinateur (colonne étroite, environ 150 px) : lisible, mais serré.

## Journal du ticket

- 2026-12-24 : créé ; branche créée depuis `main` (bdf1599, fusion de la PR #33).
- 2026-12-24 : lot 1, la fiche (`DishSheetController`, `recipes/Show.vue`, lien dans « Mes recettes », impression). Défauts trouvés au navigateur et corrigés avant le commit : « 0,00 € » affiché quand aucune ligne n'a de prix (tiret à la place, « partiel » sur le coût par portion incomplet) ; nom d'ingrédient très long qui poussait le coût hors de l'écran à 375 px.
- 2026-12-24 : lot 2, marge cible (`DishMarginController`, `UpdateDishMarginRequest`). Un serveur d'essai avec une session « tableau » aurait refusé les envois (419) : relancé avec la session par défaut du projet.
- 2026-12-24 : lot 3, lien à la main d'une ligne vers la liste de prix (`RecipeItemPriceController`, composant `LinePriceLink.vue`). Le lien fait à la main survit à un enregistrement depuis la page de modification tant que le nom de la ligne ne change pas (test d'intégration).
- 2026-12-24 : lot 4, `DemoKitchenSeeder`. La marge du « Riz au lait » est passée de 75 à 65 % : avec 75 % et 4 portions, le prix conseillé par portion (1,99 €) était égal au coût total du plat, ce qui prêtait à confusion.
- 2026-12-24 : lot 5, README et documents. Le sous-agent du lot 3 a utilisé `git stash` puis `git stash pop` pour un contrôle, sans que ce soit demandé : rien n'a été perdu (liste des stash vide, fichiers intacts) ; l'interdiction est écrite dans les consignes suivantes.
- 2026-12-24 : PR #34 ouverte vers `main` ; ses vérifications GitHub passent (Frontend, Pint et Larastan, Pest). Le ticket reste « en cours » : deux critères ne sont pas regardés (aperçu avant impression réel, 375 px en mode clair).
- 2026-12-29 : PR #34 fusionnée dans `main` le 2026-12-24. Les deux mêmes critères restent à regarder.
