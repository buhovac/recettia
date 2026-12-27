---
id: MB-010
titre: Remettre /legal et la fiche légale d'accord avec le code (O7)
statut: en cours
branche: feat/legal-update
créé: 2026-12-27
mis-à-jour: 2026-12-27
---

## Contexte

Factures, liste de prix, marge, offres et page des utilisateurs sont arrivées après la page légale. Règle : chaque promesse de la page correspond au code. La suppression du compte dépend de la PR #35 (MB-007).

## Critères d'acceptation

- [x] `/legal` décrit les 8 traitements, le transfert des factures, les offres et ce que voient les administrateurs (tests).
- [x] Quotas et durée de session lus par le serveur, sans deuxième copie (tests).
- [x] Aucun texte de l'utilisateur dans `ai_call_logs.error` ni dans le journal de Laravel (tests).
- [x] Avertissement sur l'écran des recettes (issue 23), liens du kit Laravel retirés (issue 24).
- [x] Mode sombre de `/legal` réparé.
- [x] Fiche : références `fichier:ligne` recalculées.
- [ ] Issue 18 : durée de conservation du journal décidée par le groupe.
- [ ] Issue 20 : cookies vérifiés en production.
- [ ] Marquage chez le fournisseur : lien et date.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-12-27 : créé. Code, tests et documentation écrits.
