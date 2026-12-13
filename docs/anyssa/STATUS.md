# État d'Anyssa, mis à jour le 2026-12-14

## Où j'en suis

L'étape 7 (AN-004) est fusionnée (PR #13). L'étape 4 a commencé : la base du calcul du coût matière (AN-005) est en PR (#27), backend seul, sans page.
Deux essais partiront de cette base : `experiment/invoice-to-price-list` (l'IA lit une facture fournisseur) et `experiment/price-lookup-agent` (un agent cherche les prix manquants chaque semaine, dans Open Prices, et sur delhaize.be seulement avec leur accord écrit).
L'étape 1 de Jean-Marie n'a livré que les tables et les modèles (PR #14) : pas de factories, de policies, de routes ni de pages des plats.

## Tickets ouverts

| Ticket | Sujet                                        | Statut                                    |
| ------ | -------------------------------------------- | ----------------------------------------- |
| AN-005 | Calcul du coût matière (étape 4, base)       | en revue (PR #27)                         |
| AN-003 | Essai : prix des ingrédients par l'IA        | essai, sur `experiment/ai-price-estimate` |
| AN-002 | Suggestion de recette depuis un nom de plat  | idée, à valider par le groupe             |

## Prochaine action

1. Envoyer la demande d'autorisation à Delhaize (brouillon dans le journal du 2026-12-14) par https://help.delhaize.be/s/contactsupport?language=fr.
2. Prévenir Jean-Marie : 3 nouvelles colonnes dans `ingredients`, `target_margin` lu en pourcentage (à confirmer), toujours une nouvelle migration.
3. Créer `experiment/invoice-to-price-list` depuis `feature/food-cost-calculator` (ou depuis `main` si la PR #27 est fusionnée), avec le ticket AN-006.
4. Plus tard : décider si une lecture de facture compte dans le quota mensuel d'analyses.
