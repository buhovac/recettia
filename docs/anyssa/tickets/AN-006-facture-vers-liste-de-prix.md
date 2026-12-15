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

- [x] Envoi d'un PDF, d'un JPEG ou d'un PNG (5 Mo au plus ; 2 Mo avec la configuration PHP locale), jamais gardé sur le disque ni dans le journal (tests avec `Storage::fake()`).
- [ ] L'image ou le PDF s'affiche à côté des lignes extraites : le code ne peut pas vérifier un prix lu sur une image, le chef compare. Aperçu regardé par le sous-agent (375 px et 1280 px, faux modèle), pas encore par moi ni sur un vrai téléphone.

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
- Lot A3 : la limite d'envoi de PHP est de 2 Mo en local (`upload_max_filesize=2M`), donc la page n'accepte pas plus de 2 Mo ici, même si le plafond du code est de 5 Mo. Une photo de téléphone fait souvent plus : il faudra la réduire (côté navigateur) si l'essai est gardé. Un envoi au-delà de `post_max_size` (8 Mo) donne une erreur 413 que la page ne gère pas ; le contrôle côté navigateur l'évite.
- Lot A3 : l'enregistrement du résultat a changé de place dans `Analyze.vue` (il se fait à la réussite de la requête et non plus par `watch`), parce qu'Inertia ne relance pas un `watch` quand deux réponses successives sont identiques. Relire un texte déjà lu remet donc le tableau à zéro.
- Lot A3 : `Image::fromUpload()` et `Document::fromUpload()` de `laravel/ai` copient le nom du fichier du navigateur, et la passerelle OpenRouter l'envoie pour un PDF. `InvoiceAnalyzer` construit donc les pièces jointes sans nom (`Image::fromBase64()`, `Document::fromBase64()`) : ne pas le « simplifier ».
- Lot A3 : le filtre automatique des IBAN, TVA, e-mails et téléphones ne peut pas s'appliquer à une image ou à un PDF : seul l'avertissement à l'écran protège les données personnelles.

## Journal du ticket

- 2026-12-15 : créé ; branche créée depuis `main` (8f71978). Plan validé par Anyssa : lots A1 à A3, un sous-agent par lot.
- 2026-12-15 : lot A1 fait (agent, validateur, analyseur, 80 tests) et revérifié ; Pint, Larastan et Pest passent (340 tests, 9 ignorés). Lot A2 fait (3 routes, page, enregistrement, lien « Factures » dans le menu, 52 tests) et revérifié : Pint, Larastan, Pest (392 tests, 383 réussis, 9 ignorés), `npm run check` passent. Le sous-agent a regardé la page à 375 px avec un modèle simulé : aucun vrai appel au modèle, aucune vraie facture lue. Lot A3 (PDF et photo) à faire.
- 2026-12-15 : lot A3 fait par un sous-agent (envoi JPG, PNG ou PDF, mode fichier du validateur, lignes décochées, aperçu à côté) et revérifié par l'agent principal : Pint, Larastan, Pest (478 tests, 469 réussis, 9 ignorés, 2645 assertions), `npm run check` et `npm run types:check` passent. Aucun vrai appel au modèle avec une image ou un PDF : la lecture réelle par GPT-6 Luna et son coût ne sont pas mesurés.
