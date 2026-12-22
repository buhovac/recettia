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

Lot A4 : liste des prix et menu.

- [x] Le menu a deux entrées au même niveau, « Liste des prix » puis « Ajouter des prix » ; l'écran d'ajout est renommé et n'emploie plus le mot « mercuriale » (regardé dans le navigateur par moi, base jetable).
- [x] Page `/prices`, en lecture seule : seuls les prix de l'utilisateur (BR01), triés par nom, bouton « Ajouter des prix » au-dessus de la recherche, recherche sans accents ni majuscules sur le nom et le fournisseur (27 tests dans `PriceListTest` ; écran regardé par moi sur ordinateur et à 375 px).
- [x] Après « Enregistrer les prix cochés », on arrive sur la liste avec le message de confirmation (test dans `PriceListTest`).
- [ ] Le message de confirmation et la liste vide regardés dans le navigateur par moi : vus seulement par le sous-agent ; ni mode clair ni vrai téléphone.
- [x] Sur l'écran « Ajouter des prix », une ligne dont le nom est déjà dans la liste porte « (mise à jour, ancien prix X,XX € pour N unité) » ; l'étiquette suit le nom corrigé à l'écran, dans les deux sens (regardé dans le navigateur, base jetable : « Crème » sans étiquette puis « Crème fraîche » avec ; « Poivre noir moul » sans, « FARINE t55 » avec, retour à « Poivre noir moulu » avec). Un test Pest vérifie que la page reçoit la liste de l'utilisateur seul, par ordre d'identifiant (BR01). L'étiquette est un indicateur : le serveur décide de la mise à jour, avec la même règle de nom (`SaveInvoicePrices`).
- [ ] L'étiquette « mise à jour » regardée à 375 px et en mode clair : pas fait.

Lot A5 (à faire) : modifier un prix par double-clic, avec un bouton de validation.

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
- Lot A3 (suite, 2026-12-22) : la limite locale est montée à 6 Mo dans le `php.ini` de Herd de cet ordinateur (`upload_max_filesize = 6M`, hors dépôt ; `post_max_size` reste à 8M) : la page accepte donc 5 Mo ici. Un autre ordinateur garde sa propre valeur (2M par défaut dans notre cas) : un fichier de plus de 2 Mo y sera refusé avec notre message.
- Lot A3, piège local sous Windows (2026-12-22) : avec `composer run dev`, tout envoi de fichier échouait (message « L'envoi du fichier a échoué. Il est peut-être plus gros que la limite de 5 Mo… » et, dans le terminal, « PHP Warning: File upload error - unable to create a temporary file »), même pour un PDF de 141 Ko. Cause : `php artisan serve` ne passe au vrai serveur qu'une courte liste de variables d'environnement (`PATH`, `SYSTEMROOT`, `APP_ENV`…) ; `TEMP` et `TMP` n'en font pas partie, et le `php.ini` de Herd (`variables_order = "EGPCS"`) applique ce tri à toutes les variables. Sans `TEMP`, PHP prend `C:\WINDOWS` comme dossier temporaire et ne peut pas y écrire. Parade, hors dépôt : dans le `php.ini` de Herd, `upload_tmp_dir = "C:/Users/<nom>/AppData/Local/Temp"` (ligne 845 ici), puis relancer `composer run dev`. Le serveur de production (Nginx et PHP-FPM) n'utilise pas `php artisan serve` : il n'est pas concerné (non vérifié). Un site servi par Herd (`recettia.test`) ne passe pas non plus par cette commande (non vérifié).
- Lot A3, durée d'une lecture (2026-12-22) : l'application laisse 60 s au modèle (`services.openrouter.timeout`) et affiche alors « La lecture a pris trop de temps… », mais seulement si PHP ne coupe pas avant. Le `php.ini` de Herd coupait à 30 s. Essai sur une copie de test avec une limite de 5 s et un vrai appel : la requête répond 500, la page affiche l'erreur « Maximum execution time of 5 seconds exceeded » dans une fenêtre (mode debug local), aucune ligne n'est écrite dans `ai_call_logs`, et l'appel était déjà parti, donc probablement facturé. La même coupure à 30 s est déjà dans `laravel.log` les 23 et 30 novembre (cause non vérifiée). Parade locale, hors dépôt : `max_execution_time = 120` dans le `php.ini` de Herd (ligne 407), pour que ce soit le message propre qui apparaisse. À demander aussi à Marko : `max_execution_time` de PHP-FPM et `fastcgi_read_timeout` de Nginx, qui doivent laisser passer 60 s. Sous Linux, le temps d'attente du réseau ne compte pas dans `max_execution_time` (de mémoire du manuel PHP, non vérifié) : le risque en production vient surtout de Nginx. Ce que verrait un utilisateur en production (sans mode debug) n'est pas testé.
- À faire plus tard (idée d'Anyssa) : des messages distincts selon l'erreur d'envoi de PHP (fichier trop gros, envoi interrompu, dossier temporaire absent, écriture impossible), au lieu du message unique de la règle `uploaded` de `AnalyzeInvoiceRequest`. Le code d'erreur se lit avec `getError()` sur le fichier reçu.
- Liste de prix, un seul prix par nom (2026-12-22, choix d'Anyssa) : la liste garde une ligne par nom. Une nouvelle facture met à jour la ligne existante (prix, taille du paquet, unité, source, date ; le fournisseur seulement s'il est donné), sans historique. Problème possible plus tard : un même produit acheté chez deux fournisseurs (une ligne par fournisseur, ou un historique des prix). Constats lus dans le code : la base n'a pas de contrainte d'unicité sur le nom ; `SaveInvoicePrices` rapproche par nom sans tenir compte des majuscules ni des espaces en trop, mais les accents comptent (« Creme » et « Crème » font deux lignes) ; `SaveDraftDish` (étape 1) rapproche une ligne de recette de la liste par nom exact, majuscules ignorées, et marque la ligne `needs_price` sans lien si rien ne correspond (« cream » ne trouve pas « crème ») ; aucun écran pour relier une ligne à la main ni rapprochement refait après coup n'a été trouvé. Pistes non retenues pour l'instant : comparaison sans accents, choix à la main d'un ingrédient de la liste, noms de la liste donnés au modèle dans l'appel d'extraction (le plan dit « No AI call is made after the extraction step »).
- À demander à Marko (serveur de production, pas encore fait) : monter ensemble la limite de Nginx (`client_max_body_size`) et celles de PHP-FPM (`upload_max_filesize` à 6M, `post_max_size` à 8M), puis recharger Nginx et PHP-FPM. `docs/deployment.md` n'en parle pas et les valeurs actuelles sont inconnues. Le code lit la limite de PHP (message d'erreur propre) mais pas celle de Nginx : un fichier refusé par Nginx donne une erreur 413 brute. De mémoire, Nginx limite à 1 Mo par défaut (à vérifier) : sans ce réglage, la lecture d'une photo ou d'un PDF de plus de 1 Mo peut échouer en production.
- Lot A3 : l'enregistrement du résultat a changé de place dans `Analyze.vue` (il se fait à la réussite de la requête et non plus par `watch`), parce qu'Inertia ne relance pas un `watch` quand deux réponses successives sont identiques. Relire un texte déjà lu remet donc le tableau à zéro.
- Lot A3 : `Image::fromUpload()` et `Document::fromUpload()` de `laravel/ai` copient le nom du fichier du navigateur, et la passerelle OpenRouter l'envoie pour un PDF. `InvoiceAnalyzer` construit donc les pièces jointes sans nom (`Image::fromBase64()`, `Document::fromBase64()`) : ne pas le « simplifier ».
- Lot A3 : le filtre automatique des IBAN, TVA, e-mails et téléphones ne peut pas s'appliquer à une image ou à un PDF : seul l'avertissement à l'écran protège les données personnelles.
- Lot A3, lignes cochées par défaut (2026-12-22, choix d'Anyssa) : les lignes lues sur un fichier sont maintenant toutes cochées, comme celles d'un texte collé ; avant, elles étaient décochées pour obliger à comparer chaque ligne avec le document. Risque : un prix mal lu sur une photo est enregistré si on ne regarde pas (cas vu en essai : une remise de -0,23 lue comme un prix de 0,23). L'avertissement au-dessus du tableau dit de comparer chaque ligne. Regardé dans le navigateur sur une base jetable : « 2 lignes cochées sur 2 », et une ligne décochée devient grisée.
- Lot A3, PDF « barré » (2026-12-22) : un rectangle noir dessiné sur un PDF ne supprime pas le texte dessous. La passerelle lit le texte du fichier, et l'IA a renvoyé la ligne cachée (constaté par Anyssa avec un vrai PDF ; reproduit avec un PDF inventé : le texte sous la barre ressort à l'extraction, et disparaît quand la page est transformée en image). Parades : envoyer une capture ou une image de la page, ou aplatir le PDF. L'avertissement du mode fichier dit « Retirez » au lieu de « Masquez », sans entrer dans les détails ; une phrase plus précise sur les PDF reste possible (à décider).

## Journal du ticket

- 2026-12-15 : créé ; branche créée depuis `main` (8f71978). Plan validé par Anyssa : lots A1 à A3, un sous-agent par lot.
- 2026-12-15 : lot A1 fait (agent, validateur, analyseur, 80 tests) et revérifié ; Pint, Larastan et Pest passent (340 tests, 9 ignorés). Lot A2 fait (3 routes, page, enregistrement, lien « Factures » dans le menu, 52 tests) et revérifié : Pint, Larastan, Pest (392 tests, 383 réussis, 9 ignorés), `npm run check` passent. Le sous-agent a regardé la page à 375 px avec un modèle simulé : aucun vrai appel au modèle, aucune vraie facture lue. Lot A3 (PDF et photo) à faire.
- 2026-12-15 : lot A3 fait par un sous-agent (envoi JPG, PNG ou PDF, mode fichier du validateur, lignes décochées, aperçu à côté) et revérifié par l'agent principal : Pint, Larastan, Pest (478 tests, 469 réussis, 9 ignorés, 2645 assertions), `npm run check` et `npm run types:check` passent. Aucun vrai appel au modèle avec une image ou un PDF : la lecture réelle par GPT-6 Luna et son coût ne sont pas mesurés.
- 2026-12-22 : limite d'envoi locale montée à 6 Mo (php.ini de Herd, hors dépôt) ; point serveur à demander à Marko noté dans les questions ouvertes. Lot A4 (liste des prix, menu à deux entrées, renommages) fait par un sous-agent et revérifié, non commité.
- 2026-12-22 : les envois de fichier échouaient sur `composer run dev` (dossier temporaire PHP introuvable, voir « Lot A3, piège local sous Windows »). Reproduit avec un petit serveur de test sans `TEMP` (erreur 6 de PHP, même avertissement), corrigé par `upload_tmp_dir` dans le `php.ini` de Herd (même essai : erreur 0, fichier de 20 Ko reçu). Pas encore vérifié avec le vrai `composer run dev` ni avec le vrai PDF ou les vraies photos. Un essai réel d'une photo masquée (1,6 Mo) sur une copie de test a coûté environ 0,002 $ (11 624 jetons en entrée) : je croyais ce modèle simulé, il ne l'était pas.
- 2026-12-22 : premier vrai appel avec un PDF (script `try-invoice.php`, hors dépôt). PDF fabriqué à partir de la copie masquée de la photo 2 (une page, 1,4 Mo, redressée) : succès, 13 lignes lues, les 13 prix identiques à ceux lus sur la photo, un nom faux sur 13 (voir plus bas) ; 7 840 jetons en entrée (contre 11 624 pour la photo), 927 en sortie, environ 0,0014 $, 19,9 s en tout. Un nom diffère de la lecture de la photo : le PDF donne « Soupe | Portion », la photo « Soupe | Potiron ». Anyssa confirme que c'est « Potiron » : la lecture du PDF s'est trompée sur ce nom (les prix, eux, sont justes). Un vrai PDF de facture (texte, pas une image) n'est pas testé. Risque local : la durée (environ 20 s) est proche de `max_execution_time = 30` du `php.ini` de Herd ; une lecture plus lente couperait la requête.
- 2026-12-22 : `max_execution_time` monté de 30 à 120 s dans le `php.ini` de Herd (hors dépôt, sauvegarde faite). Coupure provoquée sur une copie de test (limite de 5 s, un vrai appel d'environ 0,002 $) : voir « Lot A3, durée d'une lecture ». Critères du lot A4 ajoutés.
- 2026-12-22 : lignes cochées par défaut en mode fichier et « Masquez » remplacé par « Retirez » dans l'avertissement du mode fichier (`Analyze.vue`). Copie aplatie du PDF de test d'Anyssa fabriquée à côté de l'original, hors dépôt, pour supprimer le texte caché sous ses barres noires ; l'original n'est pas modifié.
- 2026-12-22 : choix d'une liste unique, mise à jour par nom ; constats sur les doublons et le rapprochement des noms notés dans les questions ouvertes.
- 2026-12-22 : étiquette « mise à jour, ancien prix » sur les lignes de l'écran « Ajouter des prix » (idée d'Anyssa) : la page reçoit la liste de prix de l'utilisateur et compare le nom en direct. Pas d'avertissement « facture plus ancienne que le prix actuel » : une facture plus ancienne écrase encore un prix plus récent (à décider).
