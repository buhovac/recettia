# Vérification responsive, clavier et contraste : étape 7 (AN-004)

Date : 2026-12-07. Branche `feature/french-ui-and-roles`. App lancée en local (`composer dev`, PostgreSQL dans Docker), regardée dans le navigateur intégré de Claude Code.

## Méthode

- **Débordement** : chaque page est chargée à 320, 375, 768 et 1280 px de large. Un script compare la largeur du document à celle de la fenêtre : un écart positif veut dire qu'on peut faire défiler la page sur le côté.
- **Contraste** : pour chaque texte visible, un script calcule le rapport entre la couleur du texte et celle de son fond (formule WCAG). Seuil : 4,5 pour le texte normal, 3 pour le grand texte (24 px, ou 18,66 px en gras).
- **Thèmes** : clair et sombre, en simulant le réglage « Système » du navigateur.
- **Clavier** : touche Tab seulement, en notant l'élément qui reçoit le focus et en regardant si l'indicateur de focus est visible.
- **Comptes** : un compte de test local (restaurateur), passé ensuite admin avec `php artisan user:make-admin` pour la page des coûts IA.

## Résultats

| Page                    | 320 | 375 | 768 | 1280 | Contraste clair | Contraste sombre |
| ----------------------- | --- | --- | --- | ---- | --------------- | ---------------- |
| Accueil `/`             | ok  | ok  | ok  | ok   | ok              | ok               |
| Connexion `/login`      | ok  | ok  | ok  | ok   | ok              | ok               |
| Inscription `/register` | ok  | ok  | ok  | ok   | ok              | ok               |
| Mot de passe oublié     | ok  | ok  | ok  | ok   | ok              | ok               |
| Tableau de bord         | ok  | ok  | ok  | ok   | ok              | ok               |
| Analyser une recette    | ok  | ok  | ok  | ok   | ok              | ok               |
| Paramètres : profil     | ok  | ok  | ok  | ok   | corrigé         | corrigé          |
| Paramètres : sécurité   | ok  | ok  | ok  | ok   | ok              | ok               |
| Paramètres : apparence  | ok  | ok  | ok  | ok   | corrigé         | ok               |
| Coûts IA (admin)        | ok  | ok  | ok  | ok   | ok              | ok               |

« ok » : aucun débordement horizontal, ou aucun texte sous le seuil de contraste.

## Ce qui a été corrigé

- **Rouge des actions destructives** (`--destructive` dans `resources/css/app.css`, clair et sombre) : le bouton « Supprimer le compte » était à 3,76 en clair et 3,80 en sombre. Le rouge passe de `hsl(0 84% 60%)` à `hsl(0 72% 51%)`.
- **Avertissement de suppression du compte** (`DeleteUser.vue`) : 4,36. Texte en `red-700` au lieu de `red-600`.
- **Onglets inactifs Clair / Sombre** (`AppearanceTabs.vue`) : 4,35. Texte en `neutral-600` au lieu de `neutral-500`.

Après correction, aucun texte n'est sous le seuil sur les pages ci-dessus.

## Clavier

- Page « Analyser une recette » : l'ordre suit l'écran (logo, menu, compte, bouton du menu, champ de la recette, bouton « Analyser »), puis revient au début. Pas de piège.
- L'indicateur de focus est visible sur les boutons (anneau de 3 px) et sur les liens du menu latéral.
- Page de connexion : e-mail, mot de passe, « Se souvenir de moi », dans l'ordre. Un mauvais mot de passe affiche « Ces identifiants ne correspondent à aucun compte. ».

## Non vérifié

- Un vrai téléphone : les largeurs sont simulées dans le navigateur.
- Un vrai lecteur d'écran.
- Les captures pour le rapport final : le navigateur intégré enregistre ses captures à la taille réduite de son panneau. À refaire au moment du rapport, quand les écrans des étapes 1, 4 et 5 existeront.
- Les pages de double authentification et des clés d'accès en fonctionnement (activer la 2FA, ajouter une clé) : seule leur page de réglages a été regardée.
