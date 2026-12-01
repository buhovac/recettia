---
id: AN-003
titre: Essai - l'IA peut-elle donner le prix d'un ingrédient en supermarché belge ?
statut: en cours
branche: experiment/ai-price-estimate
créé: 2026-12-01
mis-à-jour: 2026-12-01
---
## Contexte

Aujourd'hui, le README dit que le modèle ne donne jamais de prix : le coût matière vient de la liste de prix du restaurant (BR07, BR08). Anyssa se demande si l'IA ne pourrait pas proposer des prix moyens, pour un restaurant qui n'a pas encore de liste. Cet essai mesure ce que ça vaudrait, sans rien changer à l'application. Magasins de référence : Colruyt au minimum, comparé à Delhaize et Carrefour. Budget de l'essai : 0,05 $ au plus.

Branche d'essai : elle ne sera pas forcément fusionnée. Les résultats sont gardés quoi qu'il arrive (`docs/anyssa/essais/2026-12-01-prix-par-ia.md`).

## Critères d'acceptation

- [x] Un agent `PriceEstimateAgent` et une commande `php artisan price:try` (avec ou sans `--web`), journalisés dans `ai_call_logs` avec `feature = price_estimate_spike`.
- [x] Un appel réel sans internet et un appel réel avec recherche web, sur les mêmes ingrédients, coût noté.
- [x] Les prix annoncés comparés à des prix lus sur les sites des magasins.
- [ ] Le groupe (et le professeur en review) a lu les résultats et décidé : on abandonne, ou on écrit une décision.

## Journal du ticket

- 2026-12-01 : créé à la demande d'Anyssa, plan validé. Requête vérifiée à blanc (réponse simulée) avant tout appel payant.
- 2026-12-01 : deux appels réels, 0,0297 $ au total. Résultats et comparaison dans la note d'essai.
