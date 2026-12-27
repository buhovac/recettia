<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ComingSoon from '@/components/landing/ComingSoon.vue';
import LandingActions from '@/components/landing/LandingActions.vue';
import RecipeDemo from '@/components/landing/RecipeDemo.vue';
import LegalFooter from '@/components/LegalFooter.vue';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, pricing } from '@/routes';

defineProps<{
    canRegister: boolean;
    demoAllergens: string[];
}>();

const page = usePage();

// The shared user is null for guests.
const isAuthenticated = computed(() => Boolean(page.props.auth.user));
</script>

<template>
    <Head title="Ingrédients et allergènes de vos recettes">
        <meta
            head-key="description"
            name="description"
            content="Collez une recette&nbsp;: recettIA en extrait les ingrédients et repère les 14 allergènes réglementaires. Pour les chefs, les restaurateurs et les traiteurs."
        />
    </Head>

    <!-- The app locale is still English, so the language is set here. -->
    <div class="landing" lang="fr">
        <a class="skip" href="#main">Aller au contenu</a>

        <header class="wrap nav">
            <Link :href="home()" class="brand">
                <span class="mark" aria-hidden="true">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                    >
                        <path
                            d="M4 15h16M6 15a6 6 0 0 1 12 0M12 6v3M3 19h18"
                            stroke-linecap="round"
                        />
                    </svg>
                </span>
                recettIA
            </Link>
            <nav class="links" aria-label="Navigation principale">
                <a class="anchor" href="#how">Comment ça marche</a>
                <a class="anchor" href="#demo">Démo</a>
                <Link class="anchor" :href="pricing()">Offres</Link>
                <Button
                    as-child
                    class="h-auto bg-(--green) px-3 py-2.5 font-bold text-white hover:bg-[#28654d] sm:px-5 sm:py-3.5"
                >
                    <Link :href="isAuthenticated ? dashboard() : login()">
                        {{
                            isAuthenticated ? 'Tableau de bord' : 'Se connecter'
                        }}
                    </Link>
                </Button>
            </nav>
        </header>

        <main id="main" tabindex="-1">
            <section class="wrap hero">
                <div class="min-w-0">
                    <p class="eyebrow">
                        <span class="dot" aria-hidden="true"></span>
                        Pour les restaurateurs et les cuisines professionnelles
                    </p>
                    <h1>Bonne cuisine.<br /><em>Coûts maîtrisés.</em></h1>
                    <p class="lead">
                        Collez une recette en texte libre&nbsp;: recettIA en
                        extrait les ingrédients et recherche les 14 allergènes
                        réglementaires. Vous vérifiez chaque résultat. Le calcul
                        du coût matière est <strong>à venir</strong>.
                    </p>
                    <LandingActions
                        :is-authenticated="isAuthenticated"
                        :can-register="canRegister"
                    />
                    <p class="mt-4 text-sm">
                        Conçu pour les chefs, les restaurateurs et les
                        traiteurs.
                    </p>
                </div>

                <div class="min-w-0">
                    <div class="photo">
                        <img
                            src="/images/landing/hero.webp"
                            alt="Un chef souriant, accoudé au plan de travail d’une cuisine professionnelle"
                            width="880"
                            height="941"
                            loading="eager"
                            fetchpriority="high"
                        />
                        <div class="photo-note">
                            <div>
                                <p class="text-sm">Estimation illustrative</p>
                                <b class="block">Coût matière par portion</b>
                                <ComingSoon />
                            </div>
                            <strong>3,20&nbsp;€</strong>
                        </div>
                    </div>
                    <p class="mt-2 text-xs">Image générée par IA</p>
                </div>
            </section>

            <div class="strip">
                <ul class="wrap">
                    <li>Recette en texte libre</li>
                    <li>Extraction IA des ingrédients</li>
                    <li>14 allergènes de l’UE</li>
                    <li class="planned">Coût par portion (à venir)</li>
                </ul>
            </div>

            <section id="how" class="wrap section">
                <div class="intro">
                    <div>
                        <p class="eyebrow">De la recette à la carte</p>
                        <h2>Trois étapes. Moins d’approximations.</h2>
                    </div>
                    <p>
                        Les deux premières étapes sont disponibles. Ce qui reste
                        à construire porte la mention «&nbsp;À venir&nbsp;».
                    </p>
                </div>
                <div class="steps">
                    <article class="step">
                        <span class="num" aria-hidden="true">01</span>
                        <h3>Collez votre recette</h3>
                        <p>
                            Collez le texte libre de votre recette, avec le
                            nombre de portions.
                        </p>
                        <div class="planned-block">
                            <ComingSoon />
                            <p>
                                Photo de recette&nbsp;: l’IA en extraira les
                                ingrédients, avec les mêmes vérifications
                                ensuite.
                            </p>
                        </div>
                    </article>
                    <article class="step">
                        <span class="num" aria-hidden="true">02</span>
                        <h3>L’IA extrait, le serveur vérifie</h3>
                        <p>
                            L’IA renvoie les ingrédients, les quantités, les
                            unités et les allergènes en JSON strict.
                            L’application valide cette réponse, puis vous
                            relisez le résultat.
                        </p>
                    </article>
                    <article class="step">
                        <span class="num" aria-hidden="true">03</span>
                        <h3>Allergènes, coûts et carte QR</h3>
                        <p>
                            Les allergènes sont déjà repérés à l’étape 02. La
                            suite est en préparation.
                        </p>
                        <div class="planned-block">
                            <ComingSoon />
                            <ul>
                                <li>Import de vos tarifs fournisseurs</li>
                                <li>Coût et marge par portion</li>
                                <li>Fiche technique</li>
                                <li>
                                    Menu QR filtrable par allergène, sans nouvel
                                    appel à l’IA
                                </li>
                            </ul>
                        </div>
                    </article>
                </div>
            </section>

            <section id="demo" class="demo section">
                <div class="wrap demo-grid">
                    <div class="min-w-0">
                        <p class="eyebrow">Aperçu interactif</p>
                        <h2>
                            Connaissez vos chiffres.<br />Maîtrisez votre carte.
                        </h2>
                        <p class="mb-6">
                            Changez le nombre de portions pour voir évoluer les
                            quantités et le coût. C’est un aperçu avec des
                            données fictives&nbsp;: l’adaptation des portions et
                            le calcul des coûts sont
                            <strong>à venir</strong> dans l’application.
                        </p>
                        <Button
                            as-child
                            class="h-auto bg-(--lime) px-6 py-4 text-base font-bold text-(--ink) hover:bg-[#e8f7bf]"
                        >
                            <a href="#try">Essayer recettIA</a>
                        </Button>
                    </div>
                    <RecipeDemo class="demo-panel" :allergens="demoAllergens" />
                </div>
            </section>

            <section class="wrap section">
                <p class="eyebrow">Pensé pour la cuisine</p>
                <h2>
                    Des recettes plus claires.<br />Des choix mieux informés.
                </h2>
                <div class="benefits">
                    <article>
                        <h3>Protégez vos marges</h3>
                        <ComingSoon />
                        <p>
                            Vous verrez le coût matière et la marge par portion
                            avant de fixer vos prix.
                        </p>
                    </article>
                    <article>
                        <h3>Informez vos clients</h3>
                        <ComingSoon />
                        <p>
                            Vos clients pourront filtrer votre menu QR par
                            allergène.
                        </p>
                    </article>
                    <article>
                        <h3>Moins de saisie</h3>
                        <p>
                            L’IA extrait les ingrédients et les quantités de
                            votre texte. Il vous reste à relire le résultat.
                        </p>
                    </article>
                </div>
            </section>

            <section id="try" class="wrap section try-section">
                <div class="cta">
                    <div class="min-w-0">
                        <h2>Essayez recettIA</h2>
                        <p class="mt-5">
                            Collez une recette et relisez les ingrédients et les
                            allergènes proposés.
                        </p>
                    </div>
                    <div class="flex min-w-0 flex-col justify-center gap-6">
                        <LandingActions
                            :is-authenticated="isAuthenticated"
                            :can-register="canRegister"
                        />
                        <p class="ai-notice">
                            Les résultats de recettIA sont générés par une
                            intelligence artificielle et peuvent comporter des
                            erreurs. Vérifiez-les avant toute utilisation.
                        </p>
                    </div>
                </div>
            </section>
        </main>

        <footer>
            <div class="wrap">
                <div>
                    <p class="brand">recettIA</p>
                    <p>Analyse de recettes assistée par IA</p>
                </div>
                <div>
                    <p>Marko Buhovac, Anyssa Ouahib, Jean-Marie BEYA MULUMBA</p>
                    <p>
                        Projet réalisé dans le cadre du cours 5IDEV, Ifosup
                        Wavre
                    </p>
                    <LegalFooter class="mt-1 text-[13px]" />
                </div>
            </div>
        </footer>
    </div>
</template>

<style>
/* Only while the landing page is displayed. */
@media (prefers-reduced-motion: no-preference) {
    html:has(.landing) {
        scroll-behavior: smooth;
    }
}
</style>

<style scoped>
/* Landing palette: these properties never leave this page. */
.landing {
    --ink: #192c25;
    --green: #184b39;
    --lime: #d9ef9d;
    --paper: #f8f7f1;
    --muted: #526158;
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

.landing :deep(:focus-visible) {
    outline: 3px solid var(--focus);
    outline-offset: 5px;
}

/* Orange is too dark on green (1.86:1). The white panel keeps it. */
.demo {
    --focus: var(--lime);
}

.demo-panel {
    --focus: #a45617;
}

#main:focus-visible {
    outline: none;
}

h1,
h2 {
    font-family: Georgia, serif;
    font-weight: 400;
    line-height: 1.05;
    letter-spacing: -0.045em;
}

h1 {
    /* Capped so that each French line fits its column. */
    font-size: clamp(3.2rem, 6.1vw, 4.8rem);
}

h1 em {
    color: var(--green);
}

h2 {
    font-size: clamp(2.3rem, 4vw, 4rem);
}

h3 {
    font-weight: 700;
    line-height: 1.3;
}

p {
    color: var(--muted);
}

.wrap {
    max-width: 1240px;
    margin-inline: auto;
    padding-inline: 32px;
}

.skip {
    position: absolute;
    top: -100px;
    left: 12px;
    z-index: 9;
    padding: 10px;
    background: white;
}

.skip:focus {
    top: 10px;
}

.nav {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-block: 24px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--ink);
    font-size: 25px;
    font-weight: 850;
    letter-spacing: -1.3px;
}

.mark {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: var(--green);
    color: var(--lime);
}

.mark svg {
    width: 23px;
}

.links {
    display: flex;
    align-items: center;
    gap: 30px;
}

.anchor {
    font-size: 14px;
    font-weight: 600;
}

.eyebrow {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 22px;
    color: var(--ink);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.dot {
    flex-shrink: 0;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #6b9635;
}

.hero {
    display: grid;
    grid-template-columns: 0.95fr 1.05fr;
    gap: 45px;
    align-items: center;
    padding-top: 30px;
    padding-bottom: 66px;
}

.lead {
    max-width: 510px;
    margin: 24px 0 30px;
    font-size: 19px;
}

.photo {
    position: relative;
    min-width: 0;
}

.photo img {
    display: block;
    width: 100%;
    height: 530px;
    border-radius: 18px;
    object-fit: cover;
    object-position: center 20%;
}

.photo-note {
    position: absolute;
    right: 20px;
    bottom: 20px;
    left: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 20px;
    border-radius: 12px;
    background: white;
    box-shadow: 0 12px 30px #0002;
}

.photo-note > strong {
    color: var(--green);
    font-size: 26px;
    white-space: nowrap;
}

.strip {
    border-block: 1px solid var(--line);
    background: #e9eddf;
}

.strip ul {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 16px;
    padding-block: 24px;
    font-size: 14px;
    font-weight: 700;
}

.strip li::before {
    content: '✓' / '';
    margin-right: 10px;
    color: var(--green);
}

/* No check mark on what does not exist yet. */
.strip .planned::before {
    content: '○' / '';
}

.section {
    padding-block: 90px;
}

.intro {
    display: flex;
    align-items: end;
    justify-content: space-between;
    gap: 30px;
    margin-bottom: 40px;
}

.intro > p {
    max-width: 420px;
}

.steps {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
}

.step {
    min-width: 0;
    padding: 28px;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: white;
}

.num {
    display: block;
    margin-bottom: 30px;
    color: var(--green);
    font:
        italic 32px Georgia,
        serif;
}

.step h3 {
    margin-bottom: 12px;
    font-size: 22px;
}

.planned-block {
    margin-top: 18px;
    padding-top: 18px;
    border-top: 1px solid var(--line);
    color: var(--muted);
}

.planned-block > p,
.planned-block > ul {
    margin-top: 8px;
}

.planned-block ul {
    padding-left: 20px;
    list-style: disc;
}

.demo {
    background: var(--green);
    color: white;
}

.demo p {
    color: #d2e2d8;
}

.demo .eyebrow {
    color: var(--lime);
}

.demo h2 {
    margin-bottom: 20px;
}

.demo-grid {
    display: grid;
    grid-template-columns: 0.8fr 1.2fr;
    gap: 64px;
    align-items: center;
}

.benefits {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 32px;
    margin-top: 35px;
}

.benefits article {
    padding-top: 20px;
    border-top: 2px solid var(--green);
}

.benefits h3 {
    margin-bottom: 10px;
    font-size: 21px;
}

.benefits p {
    margin-top: 10px;
}

.try-section {
    padding-top: 0;
}

.cta {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 50px;
    padding: 50px;
    border-radius: 20px;
    background: #e5edcf;
}

.ai-notice {
    padding-left: 14px;
    border-left: 3px solid var(--green);
    color: var(--ink);
    font-size: 15px;
}

footer {
    padding-block: 25px;
    border-top: 1px solid var(--line);
}

footer .wrap {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

footer p:not(.brand) {
    font-size: 13px;
}

@media (max-width: 900px) {
    .hero,
    .demo-grid,
    .cta {
        grid-template-columns: minmax(0, 1fr);
        gap: 30px;
    }

    .hero {
        padding-top: 12px;
    }

    .photo img {
        height: 420px;
    }

    .intro {
        display: block;
    }

    .intro > p {
        margin-top: 15px;
    }

    .steps,
    .benefits {
        grid-template-columns: minmax(0, 1fr);
    }

    .section {
        padding-block: 58px;
    }

    .try-section {
        padding-top: 0;
    }

    .cta {
        padding: 30px;
    }

    .anchor {
        display: none;
    }
}

@media (max-width: 480px) {
    .wrap {
        padding-inline: 18px;
    }

    .nav {
        gap: 8px;
        padding-block: 15px;
    }

    .brand {
        gap: 7px;
        font-size: 21px;
    }

    h1 {
        font-size: 3.2rem;
    }

    .photo img {
        height: 320px;
    }

    .photo-note {
        right: 10px;
        bottom: 10px;
        left: 10px;
        padding: 12px;
    }

    .strip ul {
        display: grid;
    }

    .cta {
        padding: 22px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .landing :deep(*) {
        transition: none !important;
    }
}
</style>
