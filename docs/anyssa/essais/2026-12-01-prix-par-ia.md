# Essai : l'IA peut-elle donner un prix de supermarché belge ? (AN-003)

Date : 2026-12-01. Modèle : `openai/gpt-6-luna` via OpenRouter. Ingrédients : beurre doux, riz arborio, parmesan, œufs.
Commandes lancées par l'agent, à la demande d'Anyssa.

## Les deux appels

| Variante | Commande | Jetons entrée / sortie | Coût facturé | Durée |
| --- | --- | --- | --- | --- |
| Sans internet | `php artisan price:try "beurre doux" "riz arborio" "parmesan" "oeufs"` | 448 / 324 | 0,00020473 $ | 4,0 s |
| Avec recherche web (Exa « fast », 4 recherches au plus, sites colruyt.be, collectandgo.be, delhaize.be, carrefour.be) | même commande avec `--web --searches=4` | 7 954 / 1 096 | 0,02951086 $ | 7,8 s |

Total : 0,0297 $. Pour comparer : une analyse de recette coûte environ 0,0002 à 0,0006 $ (D-001).

## Ce que l'IA a répondu, comparé aux prix lus sur les sites

Prix de référence lus le 2026-12-01 sur les pages des magasins (lecture directe, sans passer par la clé).

| Ingrédient | Sans internet | Avec internet | Prix lu sur le site | Écart |
| --- | --- | --- | --- | --- |
| Beurre doux | 9,00 €/kg (7,50 à 11) | 8,50 €/kg ; cite Delhaize 7,56 €/kg et Carrefour 7,80 €/kg | Delhaize : 1,89 € les 250 g, soit 7,56 €/kg. Carrefour : page refusée (403), non vérifié | Delhaize cité juste. L'estimation finale (8,50) est 12 % au-dessus |
| Riz arborio | 4,00 €/kg | 4,50 €/kg, aucun prix trouvé | Colruyt : produit trouvé, prix non affiché dans la page | Non vérifiable |
| Parmesan | 22 €/kg (17 à 29) | 22 €/kg (16 à 32), aucun prix trouvé | Delhaize Parmigiano Reggiano : 8,95 € les 250 g, soit 35,80 €/kg | **39 % trop bas**, et hors de la fourchette donnée |
| Œufs | 0,32 €/pièce | 0,30 €/pièce, aucun prix trouvé | Pas de boîte standard trouvée (seulement du bio à 0,51 €/pièce) | Non vérifiable |

## Constats

1. **Colruyt n'est pas lisible.** Ses pages produit chargent le prix en JavaScript : ni la recherche web d'OpenRouter ni notre lecture n'ont vu un seul prix Colruyt. Le magasin choisi comme référence principale est donc hors de portée de cette méthode.
2. **Peu de prix réels trouvés.** Avec 4 recherches pour 4 ingrédients, un seul ingrédient (le beurre) a reçu des prix sourcés. Les trois autres sont des estimations de mémoire, comme sans internet.
3. **Une erreur grave sur le parmesan.** 22 €/kg annoncé, 35,80 €/kg en rayon chez Delhaize, et la vraie valeur est hors de la fourchette « plausible ». Sur une recette au parmesan, le coût matière serait faux sans que le chef le voie.
4. **Le format strict n'est plus respecté avec la recherche web.** Sans internet, la réponse suit exactement le schéma JSON. Avec la recherche, le modèle a renvoyé une autre forme : une liste au lieu de l'objet `items`, des champs renommés (`detail`, `price_eur_per_unit`) et des noms de magasins qui ne sont plus dans la liste fermée. L'outil de recherche et la sortie structurée ne font pas bon ménage avec ce modèle, ce que le cours signale. Dans l'application, il faudrait un validateur qui rejetterait cette réponse.
5. **Le coût.** Un appel avec recherche coûte environ 144 fois un appel sans recherche, et 50 fois une analyse de recette. La clé de 0,50 $ en paierait environ 17.

## Conclusion proposée (à discuter en groupe)

Dans cette forme, l'IA ne donne pas un prix fiable : les prix sourcés sont rares, Colruyt est illisible, l'erreur peut être grande, et le coût est élevé. La règle actuelle (les prix viennent du restaurant, BR07) reste la plus sûre.

Piste moins risquée, si le groupe veut quand même aider un restaurant sans liste de prix : une estimation **sans internet**, très peu chère, toujours marquée « estimation IA », et que le chef doit confirmer ou corriger avant le calcul. L'essai montre qu'elle peut se tromper beaucoup (parmesan) : elle ne peut servir que de point de départ.

Limites de l'essai : un seul appel par variante et quatre ingrédients. C'est une tendance, pas une mesure. Le compteur de recherches web n'apparaît pas dans la réponse (`usage.server_tool_use` absent), donc le nombre réel de recherches n'est pas connu, seulement le coût total.
