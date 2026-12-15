---
id: AN-007
titre: Essai : un agent propose les prix manquants depuis Open Prices (étape 4)
statut: essai
branche: experiment/price-lookup-agent
créé: 2026-12-15
mis-à-jour: 2026-12-15
---

## Contexte

Étape 4 de la feuille de route (prix, coût, fiche technique). La base du calcul (AN-005) est fusionnée. Cet essai part de l'idée du professeur (un agent qui va chercher les prix, par exemple une fois par semaine) dans une version qui respecte BR07 : le prix n'est jamais écrit par le modèle. Le code cherche des produits dans Open Food Facts, le modèle choisit seulement lequel correspond à l'ingrédient parmi des candidats, puis le code lit lui-même les prix relevés en Belgique dans Open Prices et propose le plus récent, avec sa source, son lien et sa date. Le chef confirmerait (hors de cet essai).

Essai gardé en local (pas de push), pour la revue du 15 décembre. Branche sœur : `experiment/invoice-to-price-list` (AN-006).

## Critères d'acceptation

Lot B (B1 à B3 réunis, petit).

- [ ] Une interface `PriceLookupSource` et `OpenPricesSource` (recherche de produits dans Open Food Facts, prix en Belgique dans Open Prices) ; une source d'exemple clairement étiquetée « données d'exemple, pas de vrais prix », pour la démo tant qu'Open Prices ne répond pas. Fait, mais la lecture des prix d'Open Prices n'est pas essayée en vrai : l'API ne répond pas.
- [x] `PriceLookupAgent` : le modèle choisit un code produit parmi les candidats que le code lui donne, ou aucun ; un code qui ne figure pas dans la liste est refusé. Le modèle ne renvoie aucun prix (BR07, BR08).
- [x] Une proposition contient le prix d'un paquet, la taille du paquet et l'unité, la source, le lien, la date du relevé et le crédit « Open Prices (ODbL) ».
- [x] La commande `php artisan prices:lookup "beurre"` affiche la proposition, ou dit clairement qu'il n'y en a pas ; rien n'est enregistré.
- [x] Un appel au modèle = une ligne dans `ai_call_logs` (fonctionnalité `price_lookup`), avec le budget global respecté.
- [x] Tests sans appel réel au modèle ni au réseau ; Pint, Larastan, Pest et `npm run check` passent.

Pas dans cet essai : la source Delhaize, la tâche hebdomadaire, la table de propositions, la page de confirmation.

## Questions ouvertes

- L'API d'Open Prices ne répondait pas le 2026-12-15 (erreur 504, puis plus de réponse après 15 s), alors qu'elle marchait le 13. Les tests utilisent des réponses d'exemple ; la source réelle n'est pas essayée tant qu'elle ne répond pas.
- Delhaize : leurs conditions (art. 2.3.2) demandent un accord écrit pour reproduire les informations du site ; la demande reste à envoyer. Sans accord, aucune source Delhaize. Open Prices contient des prix relevés chez Delhaize par des contributeurs (licence ODbL : citer Open Prices, partager les modifications du jeu de données).
- Le prix de détail d'un supermarché, TVA comprise, n'est pas le prix grossiste d'un restaurant : à dire à l'oral.
- Peu de prix belges dans Open Prices (environ 2 655 le 2026-12-13) : beaucoup d'ingrédients n'auront aucune proposition.
- Si l'essai est fusionné un jour : la page `/legal` doit citer Open Prices et sa licence, et le modèle utilisé (issues #17 et #19).

## Journal du ticket

- 2026-12-15 : créé ; branche créée depuis `main` (8f71978). Choix de conception : le code cherche, le modèle choisit seulement parmi des candidats (pas d'outils), ce qui garde le prix hors de portée du modèle.
- 2026-12-15 : lot B fait (agent, source Open Prices, source d'exemple, service, commande, 103 tests) et revérifié : Pint, Larastan, Pest (363 tests, 354 réussis, 9 ignorés) et `npm run check` passent ; les 4 fichiers JSON des tests ont dû être remis en forme par `vp check --fix`. Essai réel avec GPT-6 Luna : `prices:lookup "beurre" --sample` choisit « Beurre doux (exemple) » et affiche la bannière d'exemple (565 jetons en entrée et 42 en sortie, environ 0,00008 $, 1,5 s). `prices:lookup "beurre doux"` sans `--sample` : la recherche de produits (Open Food Facts) répond et le modèle est appelé, puis la lecture du prix échoue proprement (« la source de prix ne répond pas », code de sortie 1) parce qu'Open Prices est toujours en panne. Les noms de filtres et de champs d'Open Prices viennent du code source de leur projet sur GitHub, pas d'une réponse réelle.
