---
id: JM-003
titre: Menu QR public des allergènes (étape 5, issue #17)
statut: en cours
branche: feature/qr-menu
créé: 2026-12-14
mis-à-jour: 2026-12-14
---

## Contexte

Étape 5 : le client scanne un QR code et voit les plats du menu avec leurs allergènes, sans compte, sans cookie et sans appel à l'IA. Le chef gère ses menus et leurs sections. Seuls les plats dont il a confirmé les allergènes peuvent y entrer (BR03). L'issue #17 demande d'ajouter la page à la transparence IA et à l'inventaire des cookies de `/legal`.

## Critères d'acceptation

- [x] Le chef confirme les allergènes d'un brouillon, qui devient « validée ».
- [x] Le chef crée, renomme, publie et supprime un menu ; il ajoute et retire des sections et des recettes validées.
- [x] Un brouillon ou le plat d'un autre chef est refusé ; le menu d'un autre chef donne 403, une section d'un autre menu 404.
- [x] `GET /m/{qr_token}` : 404 si le menu est privé ou inconnu ; seulement les plats validés.
- [x] La page publique ne pose aucun cookie (test et essai réel : aucun `Set-Cookie`), ne charge aucun script, n'appelle jamais l'IA (test).
- [x] Filtre par allergène (`?sans[]=gluten`) ; les noms de plats sont échappés.
- [x] QR code SVG affiché et téléchargeable, dessiné sur le serveur.
- [x] `/legal` : cookies, tableau des traitements et transparence IA mis à jour.
- [x] Tests, Pint, PHPStan, vue-tsc et lint passent ; tests verts aussi sur PostgreSQL.
- [ ] Pages Vue des menus essayées dans le navigateur avec un compte connecté.
- [ ] PR ouverte après la PR des brouillons et relue.

## Journal du ticket

- 2026-12-14 : créé, codé avec Claude, 21 tests ; page publique essayée sur mobile (0 cookie, 0 script) ; commit local, en attente de l'accord de Jean-Marie pour pousser.
