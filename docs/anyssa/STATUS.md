# État d'Anyssa, mis à jour le 2026-12-22

## Où j'en suis

AN-005 (calcul du coût matière) et sa précision sur `target_margin` sont fusionnés (PR #27 et #28), backend seul : aucune page n'utilise encore le calcul.
AN-006 (l'IA lit une facture, un PDF ou une photo et remplit la liste de prix) est proposé en PR depuis `experiment/invoice-to-price-list` : écran « Ajouter des prix », page « Liste des prix » en lecture seule, étiquette « mise à jour, ancien prix ». Lecture testée avec le vrai modèle (environ 0,002 $ par lecture) ; la TVA et les remises (-10 %) ne sont pas traitées.
AN-007 (agent de recherche de prix) : branche `experiment/price-lookup-agent` poussée, sans PR. Delhaize : demande envoyée, pas de réponse.

## Tickets ouverts

| Ticket | Sujet                                               | Statut                                    |
| ------ | --------------------------------------------------- | ----------------------------------------- |
| AN-006 | Essai : facture, PDF ou photo vers la liste de prix | en revue (PR)                             |
| AN-007 | Essai : agent de recherche de prix                  | essai, branche poussée sans PR            |
| AN-003 | Essai : prix des ingrédients par l'IA               | essai, sur `experiment/ai-price-estimate` |
| AN-002 | Suggestion de recette depuis un nom de plat         | idée, à valider par le groupe             |

## Prochaine action

1. Avant de fusionner la PR AN-006 : la page `/legal` doit dire qu'une facture (texte, photo, PDF) est envoyée à l'IA (issue #23), et Marko doit régler les limites d'envoi du serveur (voir le ticket).
2. Décider comment traiter la TVA (prix HT ou TTC) et les remises (-10 %) dans la lecture des factures.
3. Décider avec le groupe qui fait la page du plat (coût, lignes sans prix, lien vers un ingrédient de la liste) ; le plan l'attribue à l'étape 4.
