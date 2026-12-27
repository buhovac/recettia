---
id: D-005
titre: Deux offres, Free (20 appels) et Pro (200 appels), dont le prix indicatif découle des coûts mesurés
statut: acceptée
proposée-par: marko
date: 2026-12-27
---

## Contexte

O6 demande un prix qui découle des coûts observés. Le quota mensuel de D-003 existe, mais une seule valeur valait pour tous. recettIA est un projet pédagogique : rien n'est vendu, il n'y a ni paiement ni bouton de commande (issue #21).

## Décision

### Les offres

| Offre | Appels à l'IA par mois | Prix indicatif par mois |
| ----- | ---------------------- | ----------------------- |
| Free  | 20                     | 0,00 €                  |
| Pro   | 200                    | 3,50 €                  |

- Les deux offres ouvrent les mêmes fonctions. Une analyse de recette et une lecture de facture comptent dans le même quota ; seuls `success` et `no_ingredients` le consomment (D-003).
- L'offre est dans `users.tier` (`free` par défaut, enum `App\Enums\Tier`). Un admin la change sur `/admin/users` ou avec `php artisan user:set-tier <email> <free|pro>`.
- Ordre des limites : un admin n'a pas de quota, puis `users.ai_quota_monthly` (`user:set-quota`), puis le quota de l'offre (`AI_QUOTA_MONTHLY`, `AI_QUOTA_MONTHLY_PRO`). Le garde-fou de budget s'applique à tous, admins compris.

### Coûts observés

| Appel                           | Coût mesuré | Source                                       |
| ------------------------------- | ----------- | -------------------------------------------- |
| Recette courte (6 ingrédients)  | 0,00015 $   | README, D-001 (0,000153 $, 2026-11-24)       |
| Recette longue (13 ingrédients) | 0,0006 $    | README, D-001 (0,000644 $, 2026-11-24)       |
| Facture en PDF (1 page)         | 0,0014 $    | AN-006, journal du 2026-12-22                |
| Facture en photo                | 0,002 $     | AN-006, journal du 2026-12-22                |
| **Mesure production**           | **à compléter** | `/admin/ai-usage`, carte « Par fonction » |

Ce sont des mesures uniques, arrondies. **À actualiser avant la remise** avec les moyennes du tableau de bord de production.

- Coût le plus élevé observé : 0,002 $.
- Coût moyen, moyenne simple des quatre mesures : (0,00015 + 0,0006 + 0,0014 + 0,002) ÷ 4 = 0,0010375 $.

### Coût variable de l'IA par utilisateur et par mois

| Offre | Cas typique (quota × coût moyen) | Pire cas (quota × coût le plus élevé) | Pire cas en euros |
| ----- | -------------------------------- | ------------------------------------- | ----------------- |
| Free  | 0,02075 $                        | 0,04 $                                | 0,036 €           |
| Pro   | 0,2075 $                         | 0,40 $                                | 0,36 €            |

L'offre Free reste à 0 € : son pire cas, 0,036 € par utilisateur et par mois, est à notre charge.

### Formule du prix

`prix = arrondi_supérieur((quota × coût_max × taux + frais_fixes ÷ utilisateurs_pro) ÷ (1 − marge))`

| Paramètre          | Valeur                            | Nature                                                    |
| ------------------ | --------------------------------- | --------------------------------------------------------- |
| `quota`            | 200                               | décision ci-dessus                                        |
| `coût_max`         | 0,002 $                           | mesure                                                    |
| `taux`             | 0,90 € par dollar                 | hypothèse, à vérifier à la remise                         |
| `frais_fixes`      | 6,00 € par mois                   | hypothèse : serveur 5 €, domaine 1 €                      |
| `utilisateurs_pro` | 10                                | hypothèse                                                 |
| `marge`            | 70 %                              | objectif, en pourcentage du prix                          |
| `arrondi`          | au multiple supérieur de 0,50 €       | décision : la marge réelle ne descend jamais sous l'objectif                                                  |

### Calcul du prix Pro

1. IA, pire cas : 200 × 0,002 $ = 0,40 $, puis 0,40 × 0,90 = 0,36 €.
2. Part des frais fixes : 6,00 ÷ 10 = 0,60 €.
3. Coût par utilisateur : 0,36 + 0,60 = 0,96 €.
4. Avec la marge : 0,96 ÷ (1 − 0,70) = 3,20 €.
5. Arrondi au multiple supérieur de 0,50 € : **3,50 €** par mois, soit une marge réelle de (3,50 − 0,96) ÷ 3,50 = 72,6 %, au-dessus de l'objectif de 70 %.

Tous ces nombres viennent de `App\Services\Pricing\TierPricing`, que lit la page `/tarifs`. `PricingConsistencyTest` échoue si ce fichier, le README et la classe divergent.

## Écarté

- **Une table `tiers`** : deux offres fixes tiennent dans un enum.
- **Un paiement ou un bouton de commande** : le projet ne vend rien (issue #21).
- **Un prix calculé sur le cas typique** : une utilisation intensive des photos coûterait deux fois plus que prévu.

## Conséquences

- Il faut lancer `php artisan migrate` (le déploiement le fait). Les comptes existants deviennent Free, et la valeur par défaut d'`AI_QUOTA_MONTHLY` passe de 10 à 20.
- **Le budget de la clé reste la vraie limite** : au pire cas, un seul utilisateur Pro dépense 0,40 $ sur les 0,50 $ de la clé partagée. Le garde-fou de budget (D-003) peut donc bloquer avant le quota.
- Le pire cas n'est pas un maximum théorique : un document plus lourd peut coûter plus, et une réponse invalide est facturée sans consommer de quota.
- Le prix dépend surtout de deux hypothèses, les frais fixes et le nombre d'utilisateurs Pro. Il ne comprend ni TVA, ni support, ni temps de travail, ni le coût absorbé des comptes Free.
