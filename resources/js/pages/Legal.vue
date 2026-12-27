<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { home, pricing } from '@/routes';

const props = defineProps<{
    aiProvider: string;
    aiModel: string;
    /** Same source as /tarifs (TierPricing). */
    tiers: { label: string; quota: number }[];
    /** SESSION_LIFETIME, as the server applies it. */
    sessionMinutes: number;
}>();

const sessionLength = computed(() =>
    props.sessionMinutes % 60 === 0
        ? `${props.sessionMinutes / 60} heure${props.sessionMinutes > 60 ? 's' : ''}`
        : `${props.sessionMinutes} minutes`,
);

const quotas = computed(() =>
    props.tiers
        .map((tier) => `${tier.quota} avec l'offre ${tier.label}`)
        .join(', '),
);

// Replace with the group's real address before going to production.
const CONTACT_EMAIL = 'marko.buhovac@ifosup.wavre.be';
</script>

<template>
    <Head title="Mentions légales, confidentialité et transparence IA">
        <meta
            head-key="description"
            name="description"
            content="Qui publie recettIA, quelles données l'application traite et comment elle utilise l'intelligence artificielle."
        />
    </Head>

    <div class="legal" lang="fr">
        <a class="skip" href="#main">Aller au contenu</a>

        <header class="wrap nav">
            <Link :href="home()" class="brand">recettIA</Link>
            <Link :href="home()" class="back">Retour à l'accueil</Link>
        </header>

        <main id="main" tabindex="-1" class="wrap">
            <h1>Mentions légales, confidentialité et transparence IA</h1>
            <p class="updated">
                Dernière mise à jour&nbsp;:
                <time datetime="2026-12-27">27 décembre 2026</time>
            </p>
            <p>
                Cette page dit qui publie recettIA, quelles données
                l'application traite et comment elle utilise l'intelligence
                artificielle. Elle décrit l'application telle qu'elle fonctionne
                aujourd'hui.
            </p>

            <nav class="toc" aria-label="Sommaire">
                <h2 class="toc-title">Sommaire</h2>
                <ol>
                    <li><a href="#mentions-legales">Mentions légales</a></li>
                    <li><a href="#confidentialite">Confidentialité</a></li>
                    <li><a href="#transparence-ia">Transparence IA</a></li>
                </ol>
            </nav>

            <section id="mentions-legales" aria-labelledby="h-mentions">
                <h2 id="h-mentions">Mentions légales</h2>

                <h3>Qui publie recettIA</h3>
                <p>
                    recettIA est un projet gratuit et non commercial, réalisé
                    par des étudiants de l'IFOSUP (Wavre) dans le cadre du cours
                    5IDEV.
                </p>
                <p>
                    Les restaurants, les recettes et les données montrées dans
                    les démonstrations sont fictifs.
                </p>
                <p>
                    Aucune entreprise ne le publie&nbsp;: il n'a donc ni numéro
                    d'entreprise ni numéro de TVA.
                </p>
                <p>
                    Auteurs&nbsp;: Marko Buhovac, Anyssa Ouahib et Jean-Marie
                    BEYA MULUMBA.
                </p>
                <p>
                    Contact&nbsp;:
                    <a :href="`mailto:${CONTACT_EMAIL}`">{{ CONTACT_EMAIL }}</a>
                </p>

                <h3>Hébergement</h3>
                <p>
                    L'application est hébergée chez Hetzner Online GmbH
                    (Allemagne), sur un serveur situé à Falkenstein.
                </p>

                <h3>Gratuité et durée</h3>
                <p>
                    recettIA ne vend rien et ne demande aucun paiement. La page
                    <Link :href="pricing()">Offres</Link> montre deux offres et
                    des prix indicatifs, sans commande possible&nbsp;: c'est un
                    exercice de calcul. L'application peut être mise hors ligne
                    après l'évaluation du projet.
                </p>
            </section>

            <section id="confidentialite" aria-labelledby="h-confidentialite">
                <h2 id="h-confidentialite">Confidentialité</h2>
                <p>
                    Les auteurs du projet sont responsables des données traitées
                    par recettIA. Pour toute question, écrivez à l'adresse de
                    contact ci-dessus.
                </p>

                <h3>Cookies et stockage dans le navigateur</h3>
                <p>
                    recettIA n'utilise aucun cookie de mesure d'audience ni de
                    publicité. Les pages ne chargent ni police, ni script, ni
                    image depuis un autre site.
                </p>
                <div class="table-wrap">
                    <table>
                        <caption>
                            Cookies et stockage utilisés par recettIA
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Nom</th>
                                <th scope="col">À quoi il sert</th>
                                <th scope="col">Durée</th>
                                <th scope="col">Nécessaire&nbsp;?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row">
                                    <code>recettia-session</code>
                                </th>
                                <td>
                                    Garde votre session pendant que vous
                                    naviguez.
                                </td>
                                <td>{{ sessionLength }} sans activité</td>
                                <td>Oui, strictement nécessaire</td>
                            </tr>
                            <tr>
                                <th scope="row"><code>XSRF-TOKEN</code></th>
                                <td>
                                    Protège les formulaires contre les envois
                                    faits à votre insu.
                                </td>
                                <td>{{ sessionLength }} sans activité</td>
                                <td>Oui, strictement nécessaire</td>
                            </tr>
                            <tr>
                                <th scope="row"><code>remember_web_…</code></th>
                                <td>
                                    Vous garde connecté si vous cochez «&nbsp;Se
                                    souvenir de moi&nbsp;».
                                </td>
                                <td>
                                    400&nbsp;jours, ou jusqu'à la déconnexion
                                </td>
                                <td>Seulement si vous le demandez</td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <code>appearance</code> (cookie et stockage
                                    local)
                                </th>
                                <td>
                                    Retient le thème clair, sombre ou système
                                    que vous avez choisi.
                                </td>
                                <td>
                                    1&nbsp;an pour le cookie&nbsp;; le stockage
                                    local reste jusqu'à ce que vous l'effaciez
                                </td>
                                <td>
                                    Créé seulement quand vous choisissez un
                                    thème
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><code>sidebar_state</code></th>
                                <td>
                                    Retient si le menu latéral est ouvert ou
                                    fermé.
                                </td>
                                <td>7&nbsp;jours</td>
                                <td>
                                    Créé seulement quand vous ouvrez ou fermez
                                    le menu
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p>
                    La page publique d'un menu, celle qui s'ouvre quand vous
                    scannez un QR code, ne dépose aucun cookie et ne charge
                    aucun script&nbsp;: elle ne figure donc pas dans ce tableau.
                </p>
                <p>
                    Ces cookies servent seulement à faire fonctionner le service
                    ou à retenir un réglage que vous avez choisi. C'est pourquoi
                    recettIA n'affiche pas de bandeau de consentement.
                </p>

                <h3>Données traitées</h3>
                <div class="table-wrap">
                    <table>
                        <caption>
                            Traitements de données personnelles
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Finalité</th>
                                <th scope="col">Données</th>
                                <th scope="col">Base légale</th>
                                <th scope="col">Durée de conservation</th>
                                <th scope="col">Destinataires</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row">Votre compte</th>
                                <td>
                                    Nom, adresse e-mail, mot de passe (stocké
                                    sous forme hachée). Si vous les
                                    activez&nbsp;: double authentification et
                                    clés d'accès (passkeys). Votre offre (Free
                                    ou Pro), votre limite d'appels et, le cas
                                    échéant, votre rôle d'administrateur.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Jusqu'à la suppression du compte. Quand un
                                    administrateur change une offre sur la page
                                    des utilisateurs, le journal du serveur
                                    garde la date, son identifiant, le vôtre,
                                    l'ancienne et la nouvelle offre, sans nom ni
                                    e-mail. Cette ligne est effacée avec les
                                    journaux, pas avec le compte.
                                </td>
                                <td>
                                    Les auteurs&nbsp;; les administrateurs, qui
                                    voient le nom, l'adresse e-mail, le rôle,
                                    l'offre et le nombre d'appels à l'IA de
                                    chaque utilisateur&nbsp;; l'hébergeur
                                    Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    Analyse d'une recette par l'IA
                                </th>
                                <td>
                                    Le texte de recette que vous collez, et le
                                    résultat de l'analyse. Si vous cliquez sur
                                    «&nbsp;Enregistrer comme brouillon&nbsp;»,
                                    le texte et le résultat (nom du plat,
                                    ingrédients, quantités, allergènes) sont
                                    enregistrés dans votre compte.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Après une analyse réussie, le texte et le
                                    résultat restent dans votre session, stockée
                                    dans notre base de données, pour que vous
                                    puissiez les enregistrer. Ils en sont
                                    effacés quand vous enregistrez le brouillon,
                                    ou à l'expiration de la session ({{
                                        sessionLength
                                    }}
                                    sans activité) par un nettoyage automatique.
                                    Un texte refusé (trop court ou trop long)
                                    suit le même chemin et est effacé dès la
                                    page suivante. Un brouillon enregistré, avec
                                    le texte de la recette, est conservé jusqu'à
                                    la suppression de votre compte.
                                </td>
                                <td>
                                    OpenRouter, Inc. (États-Unis) et le
                                    fournisseur du modèle d'IA&nbsp;;
                                    l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    Lecture d'une facture fournisseur par l'IA
                                </th>
                                <td>
                                    Le texte que vous collez, ou le fichier
                                    entier (PDF, JPG ou PNG). recettIA ne masque
                                    rien&nbsp;: les noms, adresses et numéros de
                                    compte (IBAN) qui s'y trouvent partent
                                    aussi. Retirez-les avant l'envoi. L'IA
                                    renvoie le fournisseur, la date et les
                                    lignes avec leurs prix.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Le fichier n'est jamais enregistré par
                                    recettIA&nbsp;: il reste dans l'espace
                                    temporaire du serveur le temps de la
                                    demande. Les lignes lues passent par votre
                                    session, pour la page suivante seulement. Un
                                    texte refusé (trop court ou trop long) suit
                                    le même chemin.
                                </td>
                                <td>
                                    OpenRouter, Inc. (États-Unis) et le
                                    fournisseur du modèle d'IA&nbsp;;
                                    l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Votre liste de prix</th>
                                <td>
                                    Pour chaque produit que vous
                                    enregistrez&nbsp;: nom, taille du paquet,
                                    prix, fournisseur, date et origine du prix.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Jusqu'à la suppression de votre compte.
                                    Aucun écran ne permet encore de supprimer un
                                    seul prix&nbsp;: écrivez-nous.
                                </td>
                                <td>
                                    Vous seul dans l'application&nbsp;; les
                                    auteurs, qui gèrent la base de
                                    données&nbsp;; l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Fiche et marge d'un plat</th>
                                <td>
                                    La marge cible que vous choisissez et les
                                    prix que vous reliez aux ingrédients. Le
                                    coût et le prix de vente conseillé sont
                                    calculés à l'affichage, pas enregistrés.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Jusqu'à ce que vous retiriez la marge ou le
                                    lien, ou jusqu'à la suppression de votre
                                    compte
                                </td>
                                <td>
                                    Vous seul dans l'application&nbsp;; les
                                    auteurs, qui gèrent la base de
                                    données&nbsp;; l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Menus publics (QR code)</th>
                                <td>
                                    Nom du menu, semaine, sections, noms des
                                    plats validés et leurs allergènes. Jamais le
                                    texte de la recette, les quantités ni les
                                    prix. Le visiteur qui scanne le QR code n'a
                                    rien à remplir et ne reçoit aucun cookie.
                                    Comme pour toute page, le serveur web note
                                    sa visite (dernière ligne du tableau).
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Visible par toute personne qui a le lien
                                    tant que vous laissez le menu public.
                                    Supprimé avec le menu ou avec votre compte.
                                </td>
                                <td>
                                    Toute personne qui a le lien ou le QR
                                    code&nbsp;; l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Journal des appels à l'IA</th>
                                <td>
                                    Date, compte, fonction (recette ou facture),
                                    fournisseur d'IA, modèle, nombre de jetons,
                                    coût, durée, résultat (succès ou type
                                    d'erreur), code d'erreur technique. Jamais
                                    le texte de la recette ou de la facture, ni
                                    le fichier ou son nom.
                                </td>
                                <td>
                                    Intérêt légitime&nbsp;: contrôler les coûts,
                                    appliquer les quotas, prévenir les abus. Il
                                    sert aussi à compter les appels de chaque
                                    utilisateur sur les pages d'administration.
                                </td>
                                <td>
                                    Aucune suppression automatique. Si vous
                                    supprimez votre compte, la ligne reste, mais
                                    sans lien vers vous.
                                </td>
                                <td>
                                    Les auteurs&nbsp;; les
                                    administrateurs&nbsp;; l'hébergeur Hetzner
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Sessions de connexion</th>
                                <td>
                                    Compte, adresse IP, navigateur utilisé,
                                    dernière activité.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Inutilisables après {{ sessionLength }} sans
                                    activité, puis effacées par un nettoyage
                                    automatique
                                </td>
                                <td>Les auteurs&nbsp;; l'hébergeur Hetzner</td>
                            </tr>
                            <tr>
                                <th scope="row">Journaux du serveur web</th>
                                <td>
                                    Pour chaque page demandée, avec ou sans
                                    compte&nbsp;: adresse IP, date, adresse de
                                    la page et navigateur utilisé.
                                </td>
                                <td>
                                    Intérêt légitime&nbsp;: sécurité du site et
                                    recherche des pannes
                                </td>
                                <td>
                                    14&nbsp;jours, puis effacés par la rotation
                                    des journaux
                                </td>
                                <td>Les auteurs&nbsp;; l'hébergeur Hetzner</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p>
                    L'application tient aussi un journal technique de ses
                    erreurs. Pour une analyse ou une requête à la base de
                    données qui échoue, il garde le type et le code de l'erreur,
                    l'endroit du code et, pour une analyse, le numéro du compte.
                    Il ne garde jamais le texte d'une recette ou d'une facture.
                </p>

                <h3>Aucun e-mail envoyé</h3>
                <p>
                    recettIA n'envoie aucun e-mail&nbsp;: ni confirmation, ni
                    publicité, ni lien pour un mot de passe perdu. Si vous avez
                    perdu votre mot de passe, écrivez à
                    <a :href="`mailto:${CONTACT_EMAIL}`">{{ CONTACT_EMAIL }}</a
                    >. Un auteur le change à la main&nbsp;: rien n'est
                    automatique.
                </p>

                <h3>Transfert hors de l'Union européenne</h3>
                <p>
                    OpenRouter, Inc. est une société établie aux États-Unis.
                    Quand vous lancez une analyse, le texte de votre recette, le
                    texte de votre facture ou le fichier entier de la facture
                    (PDF ou photo) quitte donc l'Union européenne.
                </p>
                <p>
                    Ce transfert suit la
                    <a
                        href="https://openrouter.ai/privacy"
                        rel="noopener noreferrer"
                        >politique de confidentialité d'OpenRouter</a
                    >, qui cite des clauses contractuelles types, et son accord
                    de traitement des données. Nous n'avons pas négocié d'accord
                    séparé avec OpenRouter.
                </p>

                <h3>Vos droits</h3>
                <p>
                    Vous pouvez accéder à vos données, les corriger, les faire
                    effacer et les recevoir dans un format réutilisable
                    (portabilité).
                </p>
                <ul>
                    <li>
                        Corriger votre nom ou votre adresse e-mail&nbsp;:
                        Paramètres, puis Profil.
                    </li>
                    <li>
                        Effacer votre compte&nbsp;: Paramètres, Profil, bouton
                        «&nbsp;Supprimer le compte&nbsp;». Votre compte, vos
                        plats, votre liste de prix, vos menus et vos clés
                        d'accès sont supprimés tout de suite. Les lignes du
                        journal des appels à l'IA restent, sans lien vers vous.
                    </li>
                    <li>
                        Si vous étiez connecté sur d'autres appareils, ces
                        sessions ne sont pas effacées en même temps que le
                        compte. Elles ne donnent plus accès à rien et expirent
                        seules, au plus tard {{ sessionMinutes }}&nbsp;minutes
                        après leur dernière activité&nbsp;; un nettoyage
                        automatique les efface ensuite.
                    </li>
                    <li>
                        Pour tout le reste, écrivez à
                        <a :href="`mailto:${CONTACT_EMAIL}`">{{
                            CONTACT_EMAIL
                        }}</a
                        >. Nous répondons dans un délai d'un mois.
                    </li>
                </ul>
                <p>
                    Vous pouvez aussi porter plainte auprès de l'Autorité de
                    protection des données (APD)&nbsp;:
                    <a
                        href="https://www.autoriteprotectiondonnees.be"
                        rel="noopener noreferrer"
                        >www.autoriteprotectiondonnees.be</a
                    >.
                </p>
            </section>

            <section id="transparence-ia" aria-labelledby="h-ia">
                <h2 id="h-ia">Transparence IA</h2>

                <h3>Le modèle utilisé</h3>
                <p>
                    Quand vous cliquez sur «&nbsp;Analyser&nbsp;» (recette) ou
                    sur «&nbsp;Lire la facture&nbsp;», recettIA envoie votre
                    texte, ou le fichier de la facture, à un modèle d'IA par
                    OpenRouter, au moyen du kit de développement
                    <code>laravel/ai</code>.
                </p>
                <p>
                    Un administrateur peut activer un mode démonstration
                    («&nbsp;Simulé&nbsp;») pour toute l'application. Dans ce
                    mode, rien n'est envoyé à un fournisseur d'IA&nbsp;: le
                    résultat est un exemple fixe, signalé par la mention
                    «&nbsp;Mode démonstration&nbsp;».
                </p>
                <p>
                    Modèle actuellement utilisé&nbsp;:
                    <code>{{ aiModel }}</code> (passerelle&nbsp;:
                    <code>{{ aiProvider }}</code
                    >).
                </p>

                <h3>Une analyse, pas une conversation</h3>
                <p>
                    Vous ne discutez pas avec l'IA. Pour une recette, elle
                    renvoie une liste d'ingrédients, de quantités et
                    d'allergènes. Pour une facture, elle renvoie le fournisseur,
                    la date et les lignes d'achat avec leurs prix. Le serveur
                    vérifie le format de cette réponse avant de l'afficher.
                </p>
                <p>
                    Sur les deux écrans, le résultat porte la mention
                    «&nbsp;Généré par IA&nbsp;».
                </p>

                <h3>L'IA peut se tromper</h3>
                <p>
                    Les résultats peuvent être faux ou incomplets.
                    <strong>Vérifiez toujours les allergènes vous-même</strong>
                    avant de les communiquer à vos clients, et
                    <strong>vérifiez toujours les prix</strong> avant de les
                    enregistrer. recettIA ne remplace pas votre vérification.
                </p>

                <h3>Le menu QR n'utilise pas l'IA</h3>
                <p>
                    La page qu'ouvrent vos clients en scannant le QR code lit
                    seulement notre base de données. Elle n'appelle jamais le
                    modèle d'IA et ne montre que des plats dont vous avez
                    confirmé les allergènes.
                </p>

                <h3>Des limites d'usage</h3>
                <p>
                    Le nombre d'appels à l'IA par mois dépend de l'offre du
                    compte&nbsp;: {{ quotas }}. Les recettes et les factures
                    comptent dans le même quota. Un administrateur peut fixer
                    une autre limite pour un compte&nbsp;; les administrateurs
                    n'ont pas de quota.
                </p>
                <p>
                    Une analyse qui échoue ne compte pas. Une réponse sans aucun
                    ingrédient ou sans aucune ligne d'achat compte. Un budget
                    global plafonne aussi le coût de l'IA pour tout le projet.
                    Quand une limite est atteinte, recettIA n'appelle plus le
                    modèle.
                </p>
                <p>
                    Rien n'est vendu et aucun paiement n'existe&nbsp;: seul un
                    administrateur change l'offre d'un compte, à la main. Le
                    détail est sur la page
                    <Link :href="pricing()">Offres</Link>.
                </p>
            </section>
        </main>

        <footer class="wrap footer">
            <p>
                recettIA · Marko Buhovac, Anyssa Ouahib, Jean-Marie BEYA MULUMBA
                · cours 5IDEV, Ifosup Wavre
            </p>
        </footer>
    </div>
</template>

<style scoped>
/* Same palette as the landing page, with a dark variant. */
.legal {
    --ink: #192c25;
    --green: #184b39;
    --paper: #f8f7f1;
    --surface: #ffffff;
    --muted: #4a584f;
    --line: #d9dfd5;
    --focus: #a45617;

    min-height: 100vh;
    background: var(--paper);
    color: var(--ink);
    color-scheme: light;
    font:
        16px/1.6 system-ui,
        -apple-system,
        sans-serif;
}

:global(html.dark .legal) {
    --ink: #eef2ea;
    --green: #d9ef9d;
    --paper: #13201b;
    --surface: #1b2b24;
    --muted: #c3cfc6;
    --line: #34473e;
    --focus: #f0a868;

    color-scheme: dark;
}

.legal :deep(:focus-visible) {
    outline: 3px solid var(--focus);
    outline-offset: 3px;
}

#main:focus-visible {
    outline: none;
}

.wrap {
    max-width: 820px;
    margin-inline: auto;
    padding-inline: 24px;
}

.skip {
    position: absolute;
    top: -100px;
    left: 12px;
    z-index: 9;
    padding: 10px;
    background: var(--surface);
}

.skip:focus {
    top: 10px;
}

.nav {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-block: 24px;
}

.brand {
    font-size: 25px;
    font-weight: 850;
    letter-spacing: -1.3px;
}

.back,
a {
    color: var(--green);
    text-decoration: underline;
    text-underline-offset: 4px;
}

.brand {
    color: var(--ink);
    text-decoration: none;
}

h1,
h2 {
    font-family: Georgia, serif;
    font-weight: 400;
    line-height: 1.1;
    letter-spacing: -0.03em;
}

h1 {
    margin-top: 16px;
    font-size: clamp(2rem, 6vw, 3.2rem);
    overflow-wrap: anywhere;
}

h2 {
    margin-bottom: 12px;
    font-size: clamp(1.7rem, 4vw, 2.3rem);
}

h3 {
    margin-top: 28px;
    margin-bottom: 8px;
    font-size: 1.15rem;
    font-weight: 700;
}

p,
ul {
    max-width: 68ch;
    margin-bottom: 12px;
}

ul {
    padding-left: 20px;
    list-style: disc;
}

li {
    margin-bottom: 6px;
}

.updated {
    margin-block: 8px 20px;
    color: var(--muted);
    font-size: 14px;
}

.toc {
    margin-block: 24px 8px;
    padding: 18px 22px;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: var(--surface);
}

.toc-title {
    margin-bottom: 8px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.toc ol {
    padding-left: 20px;
    list-style: decimal;
}

section {
    padding-top: 48px;
    scroll-margin-top: 16px;
}

code {
    font-size: 0.9em;
    overflow-wrap: anywhere;
}

.table-wrap {
    margin-block: 12px 16px;
    overflow-x: auto;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: var(--surface);
}

table {
    width: 100%;
    min-width: 560px;
    border-collapse: collapse;
    font-size: 14px;
}

caption {
    padding: 10px 12px 0;
    color: var(--muted);
    font-size: 13px;
    text-align: left;
}

th,
td {
    padding: 10px 12px;
    border-top: 1px solid var(--line);
    text-align: left;
    vertical-align: top;
}

thead th {
    border-top: none;
    font-weight: 700;
}

tbody th {
    font-weight: 600;
}

.footer {
    margin-top: 64px;
    padding-block: 25px;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 13px;
}

@media (max-width: 480px) {
    .wrap {
        padding-inline: 16px;
    }
}

@media (prefers-reduced-motion: no-preference) {
    :global(html:has(.legal)) {
        scroll-behavior: smooth;
    }
}
</style>
