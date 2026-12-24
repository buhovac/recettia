---
id: AN-007
titre: Essai : un agent propose les prix manquants depuis Open Prices (étape 4)
statut: abandonné
branche: experiment/price-lookup-agent
créé: 2026-12-15
mis-à-jour: 2026-12-24
---

## Contexte

Étape 4 de la feuille de route (prix, coût, fiche technique). La base du calcul (AN-005) est fusionnée. Cet essai part de l'idée du professeur (un agent qui va chercher les prix, par exemple une fois par semaine) dans une version qui respecte BR07 : le prix n'est jamais écrit par le modèle. Le code cherche des produits dans Open Food Facts, le modèle choisit seulement lequel correspond à l'ingrédient parmi des candidats, puis le code lit lui-même les prix dans Open Prices et propose le plus récent, avec sa source, son lien et sa date. Le chef confirmerait (hors de cet essai).

Branche poussée sur GitHub le 2026-12-21, sans PR. Hors de l'application finale (décision d'Anyssa le 2026-12-24) : l'essai sera discuté dans le rapport. Branche sœur : `experiment/invoice-to-price-list` (AN-006, fusionné). Une branche sœur pour tester Delhaize (`experiment/price-lookup-supermarket`) viendra plus tard, depuis celle-ci.

Évolution du 2026-12-24 : la première version cherchait dans le monde entier et ne trouvait aucun prix belge. L'essai cherche maintenant **d'abord parmi les produits belges de la bonne catégorie, avec le droit pour le modèle de répondre « aucun ne convient », puis il élargit** (recherche mondiale, puis prix d'un autre pays, avec le pays indiqué).

## Conclusion

Abandonné le 2026-12-24 : l'essai fonctionne, mais il n'est pas retenu dans l'application finale (décision d'Anyssa).

Ce qui a pesé, d'après les mesures de ce ticket :

- peu de prix belges dans Open Prices (2 654 prix pour 1 372 produits) : sur 15 ingrédients essayés, 9 ont un prix belge, 1 un prix allemand, 5 aucun prix ;
- c'est un prix de détail, TVA comprise, et non un prix de gros ;
- les prix à la pièce ne sont pas lus (les oeufs n'ont aucune proposition) ;
- Delhaize demande un accord écrit pour ses données : la demande est envoyée, sans réponse.

Le code reste sur la branche `experiment/price-lookup-agent`, non fusionnée. L'essai sera discuté dans le rapport. Une suite possible : la branche `experiment/price-lookup-supermarket` (Delhaize), à créer seulement sur demande.

## Critères d'acceptation

Lot B (15 décembre).

- [x] Une interface `PriceLookupSource` et `OpenPricesSource` (recherche de produits dans Open Food Facts, prix dans Open Prices) ; une source d'exemple clairement étiquetée « données d'exemple, pas de vrais prix ». La lecture réelle d'Open Prices est essayée le 2026-12-24 : l'API répond et 10 prix sont lus (voir « Essai réel »).
- [x] `PriceLookupAgent` : le modèle choisit un code produit parmi les candidats que le code lui donne, ou aucun ; un code qui ne figure pas dans la liste est refusé. Le modèle ne renvoie aucun prix (BR07, BR08).
- [x] Une proposition contient le prix d'un paquet, la taille du paquet et l'unité, la source, le lien, la date du relevé et le crédit « Open Prices (ODbL) ».
- [x] La commande `php artisan prices:lookup "beurre"` affiche la proposition, ou dit clairement qu'il n'y en a pas ; rien n'est enregistré.
- [x] Un appel au modèle = une ligne dans `ai_call_logs` (fonctionnalité `price_lookup`), avec le budget global respecté.
- [x] Tests sans appel réel au modèle ni au réseau ; Pint, Larastan, Pest et `npm run check` passent.

Lots du 24 décembre (« Belgique d'abord, sinon ailleurs »).

- [x] Lot 1 : la catégorie d'un ingrédient est trouvée par le code (`CategoryFinder`), à partir du champ `categories` de la recherche Open Food Facts. Essayé sur 12 ingrédients réels : `en:butters`, `en:olive-oils`, `en:basmati-rices`, `en:eggs`, `en:potatoes`…
- [x] Lot 2 : les produits belges de cette catégorie d'abord (filtre `product__categories_tags__contains` d'Open Prices), jusqu'à 3 catégories toujours interrogées, 5 candidats au moins et 10 au plus, le modèle pouvant répondre « aucun ».
- [x] Lot 3 : sinon, la recherche élargie, puis le prix d'un autre pays (euros, non soldé), avec le pays en français et un avertissement « aucun prix belge, à titre indicatif » ; un prix belge est toujours préféré.
- [x] Tests sans réseau ni modèle réel : 557 tests au total (363 avant les lots du 24 décembre), 548 réussis, 9 ignorés comme avant ; Pint, Larastan et `npm run check` passent.
- [x] Essai réel sur 15 ingrédients (voir ci-dessous).

Pas dans cet essai : la source Delhaize, la tâche hebdomadaire, la table de propositions, la page de confirmation.

## Essai réel (2026-12-24, GPT-6 Luna, `php artisan prices:lookup`)

Avant les lots, avec la recherche mondiale seulement : aucune proposition sur 4 ingrédients (beurre doux, beurre, farine, riz basmati). Les produits choisis étaient français, sans prix belge.

Après : 15 ingrédients.

| Ingrédient    | Résultat                                                                          |
| ------------- | --------------------------------------------------------------------------------- |
| beurre doux   | Belgique : Beurre de baratte, 3,59 € pour 250 g                                   |
| oignon        | Belgique : Oignons jaunes, 2,59 € pour 1 kg                                       |
| farine        | Belgique : farine de blé, 0,35 € pour 1 kg                                        |
| riz basmati   | Belgique : Tilda, 5,89 € pour 1 kg                                                |
| huile d'olive | Belgique : extra vierge, 19,99 € pour 750 ml                                      |
| crème fraîche | Belgique : épaisse entière, 1,85 € pour 200 ml                                    |
| sel fin       | Belgique : Jozo, 1,13 € pour 1 kg                                                 |
| jambon blanc  | Belgique : 3,59 € pour 200 g                                                      |
| chocolat noir | Belgique : 6,19 € pour 250 g                                                      |
| spaghetti     | Allemagne (avertissement) : Barilla n° 5, 0,77 € pour 500 g                       |
| oeufs         | aucun prix                                                                        |
| parmesan      | aucun prix                                                                        |
| tomate        | aucun prix                                                                        |
| moutarde      | aucun prix                                                                        |
| camembert     | aucun prix (une coupure de la source à la première tentative, passé à la seconde) |

Bilan : un prix belge pour 9 ingrédients sur 15, un prix étranger pour 1, aucun pour 5. Les dates de relevé vont de février 2025 à décembre 2026. Coût : 32 appels au modèle depuis le début de l'essai (journal `price_lookup`), environ 0,0023 $ au total.

## Questions ouvertes

- Delhaize : leurs conditions (art. 2.3.2) demandent un accord écrit pour reproduire les informations du site ; la demande est envoyée, sans réponse. Sans accord, aucune source Delhaize : elle resterait locale et désactivée par défaut. Open Prices contient des prix relevés chez Delhaize par des contributeurs (licence ODbL : citer Open Prices, partager les modifications du jeu de données).
- Open Prices a peu de prix belges : 2 654 prix pour 1 372 produits (2026-12-24), contre 227 823 prix français. Les noms belges sont souvent en néerlandais ou en anglais. Pour les ingrédients de base il reste quelques prix par catégorie (lait 32, oeufs 31, riz 19, oignons 12, beurre 11, sucre 10, huile d'olive 7, farine de blé 6, sel 1).
- Les prix « à la pièce » ne sont pas lus (le code écarte l'unité « piece ») : les oeufs n'ont donc aucune proposition. Pas cherché pourquoi tomate, parmesan, moutarde et camembert n'ont aucun prix : soit aucun prix en euros avec une taille de paquet lisible, soit aucun prix du tout.
- Une panne de la source sur l'une des requêtes (jusqu'à 5 par ingrédient, 8 secondes chacune) fait échouer toute la recherche : vu une fois sur « camembert ».
- La petite liste « la plus précise en Belgique » est une heuristique : une petite liste de bruit peut passer avant la bonne.
- Le prix d'un autre pays est « le plus récent », pas « le plus représentatif » ; `latestPrice` lit les 10 prix les plus récents tous pays confondus et ignore ceux qui ne sont pas en euros.
- Le prix de détail d'un supermarché, TVA comprise, n'est pas le prix grossiste d'un restaurant : à dire à l'oral.
- Si l'essai est fusionné un jour : la page `/legal` doit citer Open Prices et sa licence, et le modèle utilisé (issues #17 et #19).

## Journal du ticket

- 2026-12-15 : créé ; branche créée depuis `main` (8f71978). Choix de conception : le code cherche, le modèle choisit seulement parmi des candidats (pas d'outils), ce qui garde le prix hors de portée du modèle.
- 2026-12-15 : lot B fait (agent, source Open Prices, source d'exemple, service, commande, 103 tests) et revérifié : Pint, Larastan, Pest (363 tests, 354 réussis, 9 ignorés) et `npm run check` passent. Essai réel avec GPT-6 Luna : `prices:lookup "beurre" --sample` choisit « Beurre doux (exemple) » et affiche la bannière d'exemple. `prices:lookup "beurre doux"` sans `--sample` : la recherche de produits répond et le modèle est appelé, puis la lecture du prix échoue proprement parce qu'Open Prices est en panne. Les noms de filtres et de champs d'Open Prices viennent du code source de leur projet, pas d'une réponse réelle.
- 2026-12-24 : Open Prices répond de nouveau. Essai réel sur 4 ingrédients : aucune proposition (candidats français, aucun prix belge). Mesures : 2 654 prix belges, 1 372 produits ; la recherche de produits ne peut pas être filtrée par pays (`countries_tags` n'est pas un champ de recherche) ; les filtres d'Open Prices par nom de produit sont ignorés, mais le filtre par catégorie (`product__categories_tags__contains`) marche (11 prix belges pour `en:butters`) ; la recherche renvoie la catégorie de chaque produit dans le champ `categories` (et non `categories_tags`, vide).
- 2026-12-24 : décision d'Anyssa : « Belgique d'abord, sinon on élargit », la pertinence étant jugée par le modèle (qui peut répondre « aucun ») et non par le pays. Découpage en 4 lots validé. Le filtre par pays n'est pas une consigne pour le modèle : il se fait dans le code.
- 2026-12-24 : lot 1 (`d6de7a0`), lot 2 (`f710896`), lot 3 (`9ed5f75`). Correction pendant le lot 2 : le premier rendu arrêtait d'interroger les catégories dès 5 produits, ce qui ignorait la catégorie précise de « oignon » (la première catégorie était générale, avec 10 produits de légumes) ; les 3 catégories sont maintenant toujours interrogées, puis triées par nombre de produits belges.
- 2026-12-24 : essai réel sur 15 ingrédients (tableau ci-dessus) ; le modèle appelé 1 ou 2 fois par ingrédient, environ 0,00007 $ par appel.
