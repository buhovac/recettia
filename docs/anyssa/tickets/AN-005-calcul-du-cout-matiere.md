---
id: AN-005
titre: Calcul du coût matière, base commune de l'étape 4 (O1)
statut: terminé
branche: feature/food-cost-calculator
créé: 2026-12-13
mis-à-jour: 2026-12-14
---

## Contexte

Étape 4 de la feuille de route (prix, coût, fiche technique). L'étape 1 de Jean-Marie n'a livré que les tables et les modèles (PR #14) : pas de pages, de policies ni de factories. Cette branche ne fait que le calcul, en code pur et sans IA (BR08), pour que deux essais puissent en partir :

- `experiment/invoice-to-price-list` : l'IA lit une facture ou une mercuriale collée par le chef ;
- `experiment/price-lookup-agent` : un agent cherche chaque semaine les prix manquants (Open Prices, puis un site de magasin si son accord est obtenu).

## Critères d'acceptation

- [x] Migration additive sur `ingredients` : `purchase_quantity` (taille du paquet, 1 par défaut), `price_source`, `price_observed_at`.
- [x] `App\Enums\PriceSource` : manuel, facture, Open Prices, site d'un magasin.
- [x] `UnitConverter` : g et kg, ml, cl et l, pièce ; jamais de grammes en millilitres.
- [x] `FoodCostCalculator` : formules du README, `waste_pct` et `target_margin` en pourcentages ; prix manquant ou unités incompatibles = coût incomplet, sans prix de vente (BR07, BR13) ; quantité ≤ 0 et pourcentage hors de [0, 100[ refusés (BR05, BR06).
- [x] Tests unitaires des cas limites : prix manquant, unités incompatibles, 0 portion, perte de 0 et 99 %, paquet de 250 g.
- [x] `brick/math` déclaré dans `composer.json` (il était déjà installé par Laravel).
- [x] README : section des formules mise à jour.
- [x] Pint, Larastan et tous les tests Pest passent.
- [x] Migration essayée sur PostgreSQL 16 (les tests tournent sur SQLite).
- [x] PR ouverte (#27) et fusionnée.
- [x] `target_margin` confirmé comme pourcentage par Jean-Marie, qui a créé la colonne.

## Questions ouvertes

- Le schéma du README (section Data model) ne correspond plus aux tables réelles (`restaurant_id`, `aliases`, `unit_price`) : c'est à mettre à jour avec D-002, à l'étape 1.

## Journal du ticket

- 2026-12-13 : créé ; branche créée depuis `main` (9552f1f). Calcul, migration, enum et 22 tests unitaires écrits. Les modèles `Ingredient`, `RecipeItem` et `Dish` reçoivent des `@property` (colonnes décimales lues comme des textes, comme `AiCallLog`), pour Larastan. Pint, Larastan et Pest passent (241 réussis, 9 ignorés).
- 2026-12-13 : relecture avant commit. Corrigé : contrainte `brick/math` figée à `1.0` au lieu de `^1.0` (le `^` est mangé par `cmd` sous Windows), noms des fonctions d'aide des tests rendus uniques, apostrophe d'un libellé. Vérifications relancées : mêmes résultats.
- 2026-12-14 : `target_margin` noté comme une supposition (README, calculateur). `php artisan migrate` sur le PostgreSQL 16.15 local : les 7 tables de l'étape 1, les 2 migrations de l'étape 2 et celle-ci passent ; les 3 colonnes sont présentes avec leurs valeurs par défaut. Le retour arrière (`down()`) n'est pas essayé.
- 2026-12-14 : PR #27 fusionnée dans `main`. Jean-Marie confirme sur Teams : `target_margin` vaut 70 pour 70 %, divisé par 100 dans le calcul, comme le fait déjà `FoodCostCalculator`. La mention « supposition » est retirée du README et du calculateur (branche `docs/confirm-target-margin`).
