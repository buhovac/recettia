---
id: D-003
titre: Un quota mensuel par utilisateur et un garde-fou de budget sont vérifiés avant chaque appel au modèle
statut: acceptée
proposée-par: marko
date: 2026-11-30
---
## Contexte

La clé OpenRouter est partagée, plafonnée à environ 0,50 $ et sans recharge (D-001). L'inscription est ouverte : sans limite, un seul compte peut épuiser la clé. O4 demande un quota vérifié avant chaque appel.

## Décision

- **Unité** : le nombre d'analyses par utilisateur et par mois civil (UTC). Le compteur repart à zéro le 1er du mois à 00:00 UTC.
- **Limite** : `AI_QUOTA_MONTHLY` (20 si la ligne est vide, 10 avant D-005, aucune analyse si elle vaut `0`). `users.ai_quota_monthly` la remplace pour un utilisateur ; `null` veut dire valeur par défaut. Cette colonne se change avec `php artisan user:set-quota <email> <limite|default>`. Les admins n'ont pas de quota.
- **Ce qui consomme le quota** : `success` et `no_ingredients`, car le modèle a donné une réponse exploitable et facturée. Les échecs d'O5 (`timeout`, `provider_down`, `credit_exhausted`, `invalid_response`) et les tentatives bloquées ne consomment rien. La règle est à un seul endroit : `AiCallOutcome::consumesQuota()`. Elle compte toutes les fonctions d'IA.
- **Garde-fou de budget** : quand la dépense enregistrée depuis le premier appel atteint `AI_BUDGET_USD`, tout appel est bloqué, même pour un admin ou `recipe:try`. Une ligne vide ou absente veut dire 0,50 $. Seul un `0` explicite désactive le garde-fou, pour qu'un oubli ne laisse pas la clé sans protection.
- **Ordre** : le budget d'abord, puis le quota. Ainsi, personne n'attend un renouvellement de quota qui ne débloquerait rien.
- **Trace** : une tentative bloquée écrit une ligne `quota_exceeded` ou `budget_exhausted`, avec zéro jeton, coût et durée. Le tableau de bord la montre dans les résultats et les derniers appels, mais pas dans les totaux.

## Écarté

- **Un quota en dollars** : difficile à comprendre pour un chef, et le coût n'est connu qu'après l'appel.
- **Un compteur stocké dans `users`** : il faudrait le remettre à zéro chaque mois et il pourrait s'écarter du journal des appels.
- **`no_ingredients` gratuit** : l'appel est facturé et pourrait être répété sans consommer de quota.
- **Garde-fou désactivé quand `AI_BUDGET_USD` est vide** : `.env.example` laisse cette ligne vide, donc la clé serait sans protection par défaut.

## Conséquences

- Il faut lancer `php artisan migrate` (le déploiement le fait). La colonne ajoutée accepte `null`, donc les comptes existants prennent la valeur par défaut.
- Les valeurs de quota servent aux offres Free et Pro (O6) : voir D-005.

Limites connues et acceptées :

- **Requêtes simultanées** : deux requêtes du même utilisateur peuvent passer toutes les deux quand il ne reste qu'une analyse. C'est acceptable à cette échelle.
- **Coûts non communiqués** : le garde-fou n'additionne que les coûts enregistrés. Un appel dont OpenRouter n'a pas donné le coût compte pour zéro.
- **Comptes multiples** : l'inscription est ouverte. Le quota limite un compte, pas une personne qui en crée plusieurs.
- **Clé partagée** : chaque base ne connaît que ses propres appels. La production ne voit pas ceux des postes, donc son garde-fou peut se déclencher trop tard. Un `AI_BUDGET_USD` plus bas en production laisse une marge.
- **Appels en cours** : un appel déjà lancé n'est pas interrompu, donc la dépense peut dépasser un peu le plafond. En local, les faux coûts de `AiUsageDemoSeeder` comptent aussi dans le budget.

`invalid_response` peut être facturé sans consommer de quota : seuls la limite de 10 analyses par minute et le garde-fou le freinent.
