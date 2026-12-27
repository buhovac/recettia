---
id: MB-009
titre: Le mode simulé couvre aussi l'analyse de facture (O5)
statut: en cours
branche: feat/invoice-simulated-mode
créé: 2026-12-27
mis-à-jour: 2026-12-27
---

## Contexte

En mode « Simulé », l'analyse de facture faisait encore de vrais appels payants, sans avis de démonstration. Décision liée : D-004 (complément). Hors périmètre : `Legal.vue` et `docs/fiche-legale.md`.

## Critères d'acceptation

- [x] Un seul réglage pour les recettes et les factures ; absent ou inconnu = réel (tests).
- [x] Chaque scénario, par la vraie route, avec un PDF et une image : aucun appel réseau, ligne `is_fake`, coût 0, quota et totaux inchangés (tests).
- [x] Avis « Mode démonstration » et étiquette « Généré par IA » sur la page des factures.
- [x] Ni nom de fichier ni base64 dans le journal de Laravel (test).
- [ ] Essayé dans un navigateur.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-12-27 : créé. Code, tests et documentation écrits.
