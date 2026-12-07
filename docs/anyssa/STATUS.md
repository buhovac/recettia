# État d'Anyssa, mis à jour le 2026-12-07

## Où j'en suis

L'étape 7 de la feuille de route (AN-004) est faite sur `feature/french-ui-and-roles` : interface et messages du serveur en français, rôles décrits et testés, favicons recettIA, vérification responsive, clavier et contraste.
La CI passe en local (Pint, Larastan, `vp check`, `types:check`, build, Pest). Il reste à commiter et ouvrir la PR.
Mon étape suivante est l'étape 4 (prix fournisseurs, coût, fiche technique) : elle attend les tables de l'étape 1 de Jean-Marie, dont aucune branche n'est visible sur GitHub au 2026-12-07.

## Tickets ouverts

| Ticket | Sujet                                              | Statut                                    |
| ------ | -------------------------------------------------- | ----------------------------------------- |
| AN-004 | Rôles, interface en français, responsive (étape 7) | en cours, PR à ouvrir                     |
| AN-003 | Essai : prix des ingrédients par l'IA              | essai, sur `experiment/ai-price-estimate` |
| AN-002 | Suggestion de recette depuis un nom de plat        | idée, à valider par le groupe             |

## Prochaine action

1. Commiter AN-004 et ouvrir la PR ; demander à Marko de mettre `APP_LOCALE=fr` dans le `.env` du serveur.
2. Prévenir le groupe que chacun doit mettre `APP_LOCALE=fr` dans son `.env` local.
3. Vérifier mercredi si une branche de l'étape 1 existe ; sinon, décider comment débloquer l'étape 4.
