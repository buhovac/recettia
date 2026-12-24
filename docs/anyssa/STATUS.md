# État d'Anyssa, mis à jour le 2026-12-24

## Où j'en suis

AN-005 (calcul du coût) et AN-006 (facture, PDF ou photo vers la liste de prix, PR #30) sont fusionnés.
AN-008 (fiche du plat) est codé et testé sur `feature/dish-cost-sheet`, 6 commits locaux, pas encore poussé : coût par portion, marge cible, lien à la main d'une ligne vers la liste de prix, seeder de démo `DemoKitchenSeeder`, README.
AN-007 (agent de recherche de prix) : branche d'essai poussée, sans PR. Delhaize : demande envoyée, pas de réponse.

## Tickets ouverts

| Ticket | Sujet                                       | Statut                                    |
| ------ | ------------------------------------------- | ----------------------------------------- |
| AN-008 | Fiche du plat : coût, marge, lien à un prix | en cours (branche locale)                 |
| AN-006 | Facture, PDF ou photo vers la liste de prix | en cours (PR #30 fusionnée, 3 critères)   |
| AN-007 | Essai : agent de recherche de prix          | essai, branche poussée sans PR            |
| AN-003 | Essai : prix des ingrédients par l'IA       | essai, sur `experiment/ai-price-estimate` |
| AN-002 | Suggestion de recette depuis un nom de plat | idée, à valider par le groupe             |

## Prochaine action

1. Regarder la fiche à la main (aperçu avant impression avec Ctrl+P, 375 px en mode clair), puis pousser la branche et ouvrir la PR AN-008.
2. `/legal` doit dire qu'une facture est envoyée à l'IA et les limites d'envoi du serveur sont à régler : c'est la part de Marko.
3. Décider comment traiter la TVA (prix HT ou TTC) et les remises (-10 %).
