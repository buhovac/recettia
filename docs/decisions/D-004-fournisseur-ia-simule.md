---
id: D-004
titre: Un fournisseur d'IA simulé, choisi à l'exécution par un admin, remplace seulement l'appel au modèle
statut: acceptée
proposée-par: marko
date: 2026-12-14
---

## Contexte

O5 demande de montrer chaque erreur de l'IA à la demande. Attendre une vraie panne est impossible, et la clé OpenRouter est plafonnée sans recharge (D-001, D-003). `AI_PROVIDER` et `AI_FAKE_SCENARIO` existaient dans `.env.example`, mais rien ne les lisait, et changer le `.env` du serveur demande un accès et un redéploiement.

## Décision

- **Où** : `FakeRecipeModel` remplace seulement l'appel `RecipeAnalysisAgent::prompt()` dans `RecipeAnalyzer`. Il renvoie une sortie brute ou lance l'exception du SDK `laravel/ai`. Validation, `outcomeFor()`, journal et messages français tournent pour de vrai. Aucun appel réseau.
- **Réglage** : table `app_settings` (clé, valeur), modifiée sur `/admin/ai-provider` par un admin (porte `manageAiProvider`). Repli sur `AI_PROVIDER` et `AI_FAKE_SCENARIO`. Une valeur absente ou inconnue veut dire « réel ». Chaque changement est écrit dans le journal de Laravel avec l'id de l'admin, l'ancienne et la nouvelle valeur.
- **Scénarios** : `success`, `timeout`, `provider_down`, `credit_exhausted`, `invalid_json`, `no_ingredients`, `rate_limited`.
- **Nouveau résultat `rate_limited`** : le SDK lance `RateLimitedException` (HTTP 429) et `ProviderOverloadedException` (502, 503, 504, 520, 522, 524 ; 529 chez Anthropic). Les deux donnent `rate_limited`, qui ne consomme pas de quota. Avant, ils tombaient dans `provider_down`.
- **Règle `is_fake`** : chaque ligne écrite en mode simulé a `ai_call_logs.is_fake = true`, un coût et des jetons à zéro. Elle ne compte jamais dans le quota (`AiQuota::usedBy`), la dépense et le garde-fou (`AiSpend::spent`), ni dans les totaux, moyennes, coûts par jour, par modèle ou par utilisateur (`AiUsageReport`). Le tableau de bord la compte à part avec un badge « Simulé ». L'étape 6 calculera les coûts observés sur les seuls appels réels.
- **Sécurité** : en mode simulé, l'écran d'analyse affiche « Mode démonstration : résultat simulé, ne pas utiliser pour de vrais allergènes ».

## Écarté

- **`RecipeAnalysisAgent::fake()` en production** : c'est un outil de test du SDK, qui garde les requêtes en mémoire et dont le comportement peut changer sans préavis.
- **Seulement `AI_PROVIDER` dans le `.env`** : il faut un accès au serveur et un redéploiement pour chaque démonstration.
- **Une passerelle `fake` dans `config/ai.php`** : elle se branche sous le SDK, donc les exceptions et le journal ne seraient plus ceux de l'application.
- **Supprimer les lignes simulées du journal** : on perdrait la trace des démonstrations. Une colonne est plus simple à filtrer.

## Conséquences

- Il faut lancer `php artisan migrate` : deux migrations qui ajoutent seulement (table `app_settings`, colonne `ai_call_logs.is_fake` à `false` par défaut).
- Un `.env` copié de l'ancien `.env.example` contient `AI_PROVIDER=fake` et passerait en mode simulé : à vérifier sur chaque machine et en production avant le déploiement.
- En mode simulé, le garde-fou de budget n'est pas vérifié : un appel simulé ne coûte rien, donc un budget épuisé ne doit pas bloquer une démonstration. Le quota par utilisateur reste vérifié, comme le reste du chemin réel.

## Complément du 2026-12-27 (MB-009) : les factures aussi

- Le même réglage et les mêmes scénarios couvrent l'analyse de facture (texte, photo, PDF). `FakeInvoiceModel` remplace l'appel `InvoiceExtractionAgent::prompt()` dans `InvoiceAnalyzer`. Le fichier est validé comme d'habitude, puis il n'est ni lu ni envoyé.
- `success` renvoie une facture fixe de 5 lignes, avec des noms qui finissent par « (simulé) ». `no_ingredients` veut dire ici « aucune ligne d'achat ».
- Pour un texte collé, la validation compare les lignes fixes avec le texte de la facture simulée, pas avec celui du chef, qui ne les contient pas.
- Journal, quota, budget et totaux : mêmes règles `is_fake` que pour les recettes.
- La page affiche « Mode démonstration : résultat simulé, ne pas utiliser pour de vrais prix ». L'avis reste à côté des lignes simulées même si le mode redevient réel. Rien n'empêche d'enregistrer ces lignes dans la liste de prix : leur nom les signale.
