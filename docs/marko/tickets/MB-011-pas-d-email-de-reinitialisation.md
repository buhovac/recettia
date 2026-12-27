---
id: MB-011
titre: Désactiver la réinitialisation du mot de passe par e-mail
statut: en cours
branche: feat/legal-update
créé: 2026-12-27
mis-à-jour: 2026-12-27
---

## Contexte

En production, `MAIL_MAILER=log` et `LOG_LEVEL=warning` : aucun e-mail ne part et le lien de réinitialisation n'arrive jamais. Décision de Marko : désactiver cette fonction au lieu d'ajouter un service d'envoi. La table `password_reset_tokens` reste.

## Critères d'acceptation

- [x] `/forgot-password` et `/reset-password` répondent 404, aucun lien sur `/login` (tests).
- [x] Aucun autre envoi d'e-mail dans le code (test).
- [x] `/legal` et la fiche : aucun e-mail, mot de passe changé à la main, journaux du serveur web gardés 14 jours.
- [x] Le changement d'offre est écrit au niveau `warning`, donc gardé en production (test).
- [ ] En production : `LOG_CHANNEL=daily`, `LOG_DAILY_DAYS=14`.
- [ ] La PR est relue et fusionnée.

## Journal du ticket

- 2026-12-27 : créé. Code, tests et documentation écrits.
