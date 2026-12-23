<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { home } from '@/routes';

defineProps<{
    aiProvider: string;
    aiModel: string;
}>();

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
                <time datetime="2026-12-14">14 décembre 2026</time>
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
                <p>L'application est hébergée chez Hetzner.</p>

                <h3>Gratuité et durée</h3>
                <p>
                    recettIA ne vend rien et ne demande aucun paiement.
                    L'application peut être mise hors ligne après l'évaluation
                    du projet.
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
                                <td>2&nbsp;heures sans activité</td>
                                <td>Oui, strictement nécessaire</td>
                            </tr>
                            <tr>
                                <th scope="row"><code>XSRF-TOKEN</code></th>
                                <td>
                                    Protège les formulaires contre les envois
                                    faits à votre insu.
                                </td>
                                <td>2&nbsp;heures sans activité</td>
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
                                    clés d'accès (passkeys). Lien de
                                    réinitialisation du mot de passe, valable
                                    60&nbsp;minutes.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>Jusqu'à la suppression du compte</td>
                                <td>Les auteurs&nbsp;; l'hébergeur Hetzner</td>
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
                                    ou à l'expiration de la session
                                    (2&nbsp;heures sans activité) par un
                                    nettoyage automatique. Un texte refusé (trop
                                    court ou trop long) suit le même chemin et
                                    est effacé dès la page suivante. Un
                                    brouillon enregistré, avec le texte de la
                                    recette, est conservé jusqu'à la suppression
                                    de votre compte.
                                </td>
                                <td>
                                    OpenRouter, Inc. (États-Unis) et le
                                    fournisseur du modèle d'IA
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Menus publics (QR code)</th>
                                <td>
                                    Nom du menu, semaine, sections, noms des
                                    plats validés et leurs allergènes. Jamais le
                                    texte de la recette, les quantités ni les
                                    prix. Le visiteur qui scanne le QR code ne
                                    donne aucune donnée et ne reçoit aucun
                                    cookie.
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
                                    Date, compte, modèle, nombre de jetons,
                                    coût, durée, résultat (succès ou type
                                    d'erreur), message d'erreur technique.
                                    Jamais le texte de la recette.
                                </td>
                                <td>
                                    Intérêt légitime&nbsp;: contrôler les coûts,
                                    appliquer les quotas, prévenir les abus
                                </td>
                                <td>
                                    Aucune suppression automatique. Si vous
                                    supprimez votre compte, la ligne reste, mais
                                    sans lien vers vous.
                                </td>
                                <td>Les auteurs, dont les administrateurs</td>
                            </tr>
                            <tr>
                                <th scope="row">Sessions de connexion</th>
                                <td>
                                    Compte, adresse IP, navigateur utilisé,
                                    dernière activité.
                                </td>
                                <td>Exécution du contrat</td>
                                <td>
                                    Effacées par un nettoyage automatique après
                                    2&nbsp;heures sans activité
                                </td>
                                <td>Les auteurs&nbsp;; l'hébergeur Hetzner</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h3>Transfert hors de l'Union européenne</h3>
                <p>
                    OpenRouter, Inc. est une société établie aux États-Unis.
                    Quand vous lancez une analyse, le texte de votre recette
                    quitte donc l'Union européenne.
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
                        «&nbsp;Supprimer le compte&nbsp;». Votre compte et les
                        données qui y sont rattachées sont supprimés. Les lignes
                        du journal des appels à l'IA restent, sans lien vers
                        vous.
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
                    Quand vous cliquez sur «&nbsp;Analyser&nbsp;», recettIA
                    envoie votre texte à un modèle d'IA par OpenRouter, au moyen
                    du kit de développement <code>laravel/ai</code>.
                </p>
                <p>
                    Modèle actuellement utilisé&nbsp;:
                    <code>{{ aiModel }}</code> (passerelle&nbsp;:
                    <code>{{ aiProvider }}</code
                    >).
                </p>

                <h3>Une analyse, pas une conversation</h3>
                <p>
                    Vous ne discutez pas avec l'IA. Elle reçoit votre texte une
                    seule fois et renvoie une liste d'ingrédients, de quantités
                    et d'allergènes. Le serveur vérifie le format de cette
                    réponse avant de l'afficher.
                </p>
                <p>Le résultat porte la mention «&nbsp;Généré par IA&nbsp;».</p>

                <h3>L'IA peut se tromper</h3>
                <p>
                    Les résultats peuvent être faux ou incomplets.
                    <strong>Vérifiez toujours les allergènes vous-même</strong>
                    avant de les communiquer à vos clients. recettIA ne remplace
                    pas votre vérification.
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
                    Chaque compte a un quota mensuel d'analyses, et un budget
                    global plafonne le coût de l'IA pour tout le projet. Quand
                    une limite est atteinte, recettIA n'appelle plus le modèle.
                    Une analyse qui échoue ne compte pas dans votre quota.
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

:global(html.dark) .legal {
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
