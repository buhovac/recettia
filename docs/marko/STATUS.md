# État de Marko, mis à jour le 2026-12-13

## Où j'en suis

MB-005 (étape 3, O7) est codé et testé en local sur `feature/legal-pages`, sans commit pour l'instant : page `/legal`, lien depuis toutes les pages, marquage IA de l'écran d'analyse, test de suppression de compte et `docs/fiche-legale.md`.
MB-004 est fusionné par la PR #11. Les PR #8, #9 et #10 sont fusionnées, leurs derniers critères restent à vérifier. D-003 garde le statut « proposée » dans son fichier.
Échéance : page en production le mardi 15 décembre 2026 à 18:00.

## Tickets ouverts

| Ticket | Sujet                                        | Statut                      |
| ------ | -------------------------------------------- | --------------------------- |
| MB-001 | Tableau de bord des coûts IA et rôle admin   | en cours (PR #8 fusionnée)  |
| MB-002 | Page d'accueil publique                      | en cours (PR #9 fusionnée)  |
| MB-003 | Quota mensuel et garde-fou de budget IA      | en cours (PR #10 fusionnée) |
| MB-004 | Tableau de bord et menu en français          | fusionné (PR #11)           |
| MB-005 | Page légale, transparence IA et fiche légale | en cours                    |

## Prochaine action

1. Remplacer `PUT_EMAIL_HERE` dans `resources/js/pages/Legal.vue`, remplir la colonne « case de l'arbre » de la fiche, relire `git diff`, commiter et ouvrir la PR.
2. Vérifier les cookies avec F12 (navigation privée, avant et après connexion) et la page à 320 px et en mode sombre.
3. Créer les issues GitHub listées dans `docs/fiche-legale.md` et reporter leurs numéros.
4. Après la fusion, déployer et vérifier `/legal` en production avant le 15 décembre 18:00.
