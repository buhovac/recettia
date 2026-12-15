---
id: AN-006
titre: Essai : de la facture fournisseur à la liste de prix (étape 4)
statut: essai
branche: experiment/invoice-to-price-list
créé: 2026-12-15
mis-à-jour: 2026-12-15
---

## Contexte

Étape 4 de la feuille de route (prix, coût, fiche technique). La base du calcul (AN-005) est fusionnée : les colonnes de prix de `ingredients` existent, le calcul est du code pur. Cet essai répond à la question « d'où viennent les prix ? » sans exiger un fichier CSV au bon format : le chef colle, ou envoie, la facture ou la mercuriale de son fournisseur, l'IA en sort les lignes d'achat, le code les vérifie, le chef relit et confirme. L'IA lit ce que le code ne sait pas lire (chaque fournisseur a sa mise en page) ; elle ne calcule rien et n'invente aucun prix (BR07, BR08).

Essai gardé en local (pas de push), pour la revue du 15 décembre. Branche sœur : `experiment/price-lookup-agent` (AN-007).

## Critères d'acceptation

Lot A1 : texte collé, côté serveur.

- [x] `InvoiceExtractionAgent` : sortie JSON structurée (fournisseur, date, lignes : nom, taille du paquet, unité, prix d'un paquet, texte exact de la ligne).
- [x] `InvoiceValidator` : paquet > 0, unité connue, prix > 0 ; une ligne dont le texte ou le prix n'apparaît pas dans le texte collé est écartée avec un avertissement (BR07).
- [x] `InvoiceAnalyzer` : budget global et quota mensuel comme `RecipeAnalyzer`, un appel = une ligne dans `ai_call_logs` (fonctionnalité `invoice_extraction`), jamais le texte de la facture dans le journal.
- [x] Tests sans appel réel au modèle ; Pint, Larastan et Pest passent.

Lot A2 : écran et enregistrement.

- [x] Page `invoices/Analyze.vue` : coller, voir les lignes, corriger, confirmer ; avertissement sur les données personnelles.
- [x] Les lignes confirmées sont enregistrées dans `ingredients` (prix, taille du paquet, unité, source « facture », date).
- [x] Le texte de la facture n'est pas conservé après l'enregistrement (voir « Questions ouvertes » pour le cas d'un texte refusé).

Lot A3 : PDF et photo.

- [ ] Envoi d'un PDF, d'un JPEG ou d'un PNG (5 Mo au plus), jamais gardé sur le disque.
- [ ] L'image ou le PDF s'affiche à côté des lignes extraites : le code ne peut pas vérifier un prix lu sur une image, le chef compare.

Pas dans cet essai : filtre des IBAN, numéros de TVA, e-mails et téléphones ; CSV et Excel ; mode simulé pour les factures.

## Questions ouvertes

- Une lecture de facture compte, pour l'instant, dans le même quota mensuel que les analyses de recette (`AiQuota` compte tous les appels réels). À revoir plus tard.
- GPT-6 Luna accepte les images et les fichiers d'après la liste des modèles d'OpenRouter ; sa précision sur de vraies factures n'est pas mesurée, ni le coût d'une image.
- Hors du texte collé, aucune vérification par le code n'est possible (BR07) : seul le chef relit.
- Un texte refusé par la validation (trop court, trop long) est remis dans les anciennes valeurs du formulaire : avec `SESSION_DRIVER=database`, il passe une requête dans la table `sessions`, comme pour les recettes. Le retirer demande de modifier `bootstrap/app.php`.
- La règle BR07 vérifie que le prix est un des nombres de la ligne, pas que c'est le bon : si le modèle prend la taille du paquet pour le prix, seul le chef le voit à l'écran.
- Pas de contrainte d'unicité sur `ingredients(user_id, name)` : deux enregistrements simultanés peuvent créer un doublon.
- Duplication volontaire avec `RecipeAnalyzer` et `SaveDraftDish` : à regrouper si l'essai est gardé.
- Si l'essai est fusionné un jour : la page `/legal` doit dire qu'un texte de facture peut être envoyé à l'IA, et l'issue #23 (avertissement sur les données personnelles) s'applique.

## Journal du ticket

- 2026-12-15 : créé ; branche créée depuis `main` (8f71978). Plan validé par Anyssa : lots A1 à A3, un sous-agent par lot.
- 2026-12-15 : lot A1 fait (agent, validateur, analyseur, 80 tests) et revérifié ; Pint, Larastan et Pest passent (340 tests, 9 ignorés). Lot A2 fait (3 routes, page, enregistrement, lien « Factures » dans le menu, 52 tests) et revérifié : Pint, Larastan, Pest (392 tests, 383 réussis, 9 ignorés), `npm run check` passent. Le sous-agent a regardé la page à 375 px avec un modèle simulé : aucun vrai appel au modèle, aucune vraie facture lue. Lot A3 (PDF et photo) à faire.
