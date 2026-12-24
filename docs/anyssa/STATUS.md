# État d'Anyssa, mis à jour le 2026-12-24

## Où j'en suis

AN-005 (calcul du coût) et AN-006 (facture, PDF ou photo vers la liste de prix, PR #30) sont fusionnés.
AN-008 (fiche du plat : coût par portion, marge cible, lien à la main vers la liste de prix, seeder de démo) est en revue dans la PR #34, vérifications GitHub vertes.
AN-007 (prix depuis Open Prices) est abandonné : l'essai marche (prix belge pour 9 ingrédients sur 15) mais n'est pas retenu ; son code reste sur `experiment/price-lookup-agent`, non fusionnée. Delhaize : demande envoyée, pas de réponse.

## Tickets ouverts

| Ticket | Sujet                                       | Statut                                           |
| ------ | ------------------------------------------- | ------------------------------------------------ |
| AN-008 | Fiche du plat : coût, marge, lien à un prix | en cours (PR #34 ouverte)                        |
| AN-006 | Facture, PDF ou photo vers la liste de prix | en cours (PR #30 fusionnée, 3 critères)          |
| AN-003 | Essai : prix des ingrédients par l'IA       | en cours (essai, `experiment/ai-price-estimate`) |
| AN-002 | Suggestion de recette depuis un nom de plat | ouvert (idée, à valider par le groupe)           |

## Prochaine action

1. Regarder la fiche à la main (aperçu avant impression avec Ctrl+P, 375 px en mode clair), puis suivre les retours sur la PR #34.
2. `/legal` doit dire qu'une facture est envoyée à l'IA et les limites d'envoi du serveur sont à régler : c'est la part de Marko.
3. Décider comment traiter la TVA (prix HT ou TTC) et les remises (-10 %).
