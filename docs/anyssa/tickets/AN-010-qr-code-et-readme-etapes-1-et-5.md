---
id: AN-010
titre: QR code du menu et README des étapes 1 et 5
statut: en cours
branche: fix/menu-qr-and-readme
créé: 2027-01-02
mis-à-jour: 2027-01-02
---

## Contexte

La part du README confiée à Jean-Marie (étapes 1 et 5) n'avait pas été faite à la veille de la remise. En prenant des captures, les boutons de la page d'un menu recouvraient un coin du QR code. La partie légale du README, à Marko, contenait trois phrases contraires au code.

## Critères d'acceptation

- [x] Le QR code reste dans son cadre, sans être recouvert. (Navigateur sur une copie locale, à 1100 et 390 px : code de 174 px dans un cadre de 192 px.)
- [x] README : statut, cases O2 et O3, schéma relationnel tel que construit, arborescence, feuille de route et adresse de production. (Comparé avec les migrations, les contrôleurs et les dossiers.)
- [x] README, partie légale : les factures envoyées à OpenRouter, le transfert hors UE et l'avertissement sur les données personnelles. (Comparé avec `InvoiceAnalyzer` et les deux pages d'analyse.)
- [x] Pint, Larastan, Pest et `npm run check` passent. (Pest : 710 tests, 699 réussis, 11 ignorés ; `npm run types:check` passe aussi.)
- [x] Fiche légale : points 18, 19 et 20 cochés, d'après les issues fermées sur GitHub.
- [ ] La PR est relue par Marko.
- [ ] Le README et son schéma sont regardés sur GitHub.
- [ ] Le QR code est regardé sur le site après le déploiement.

## Journal du ticket

- 2027-01-02 : créé ; branche créée depuis `main` (118db2d).
- 2027-01-02 : PR #41 ouverte. Fiche légale ajoutée après la fermeture de l'issue 20.
