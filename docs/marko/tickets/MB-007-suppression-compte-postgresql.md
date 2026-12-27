---
id: MB-007
titre: Suppression du compte sur PostgreSQL (O7)
statut: en cours
branche: fix/account-deletion-postgres
créé: 2026-12-27
mis-à-jour: 2026-12-27
---

## Contexte

En production (PostgreSQL), supprimer un compte échouait dès qu'une ligne de recette était liée à un prix : `recipe_items.ingredient_id` n'a pas de règle de suppression (BR09) et PostgreSQL la vérifie avant que la cascade des plats n'efface les lignes. Le contrôleur déconnectait avant de supprimer : le chef voyait une erreur, était déconnecté et gardait son compte. Les tests tournaient seulement sur SQLite, qui accepte cette suppression.

## Critères d'acceptation

- [x] `DeleteUserAccount` supprime les plats, le jeton de réinitialisation puis le compte, dans une seule transaction (tests).
- [x] La déconnexion vient après la suppression ; en cas d'échec, rien n'est supprimé, le chef reste connecté et voit un message en français (tests).
- [x] BR09 reste vrai : PostgreSQL refuse de supprimer un ingrédient utilisé (test du groupe `postgres`).
- [x] Le test PostgreSQL échoue sur l'ancien code et passe sur le nouveau (conteneur jetable).
- [ ] Le job « Tests on PostgreSQL 16 » passe sur GitHub.
- [ ] Essayé dans un navigateur avec un compte jetable.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-12-27 : créé après l'audit. Code, tests, job CI et documentation écrits. Toute la suite passe en local sur SQLite et sur PostgreSQL 16.
