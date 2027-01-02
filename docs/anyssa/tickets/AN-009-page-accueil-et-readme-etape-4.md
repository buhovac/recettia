---
id: AN-009
titre: Page d'accueil et README à jour pour l'étape 4
statut: terminé
branche: docs/stage4-landing-readme
créé: 2026-12-29
mis-à-jour: 2027-01-02
---

## Contexte

Demandé par Marko après relecture de `main` contre le code : la page d'accueil annonçait encore « À venir » des fonctions construites, et le README de l'étape 4 ne correspondait plus au code. Textes seulement, aucune fonction ajoutée.

## Critères d'acceptation

- [x] La page d'accueil n'annonce plus « À venir » les prix fournisseurs, le coût, la fiche technique ni le menu QR ; la seule mention restante est la photo de recette. (Compté dans le navigateur : 1.)
- [x] Le texte de la démo ne promet pas l'adaptation des quantités aux portions. (Navigateur.)
- [x] La page est regardée sur ordinateur et à 375 px, sans débordement horizontal. (Navigateur, serveur local.)
- [x] Le README décrit la liste de prix depuis une facture et la comparaison exacte des noms, sans alias ni suggestions approximatives. (Comparé avec `SaveDraftDish`, `UpdateDish`, `SaveInvoicePrices` et `InvoiceValidator`.)
- [x] Pint, Larastan, Pest et `npm run check` passent. (Pest : 710 tests, 699 réussis, 11 ignorés ; `npm run types:check` et `npm run build` passent aussi.)
- [x] La PR est relue par Marko. (PR #40 approuvée et fusionnée par Marko le 29 décembre.)

## Journal du ticket

- 2026-12-29 : créé ; branche créée depuis `main` (0e72b24, fusion de la PR #39).
