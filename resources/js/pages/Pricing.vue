<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LegalFooter from '@/components/LegalFooter.vue';
import { Button } from '@/components/ui/button';
import {
    formatDecimal,
    formatEur,
    formatInteger,
    formatUnitUsd,
} from '@/lib/format';
import { dashboard, home, register } from '@/routes';
import type {
    PricingCalculation,
    PricingTier,
    PricingUnitCost,
} from '@/types/pricing';

const props = defineProps<{
    canRegister: boolean;
    quotaMessage: string;
    tiers: PricingTier[];
    unit_costs: PricingUnitCost[];
    calculation: PricingCalculation;
}>();

const page = usePage();

// The shared user is null for guests.
const isAuthenticated = computed(() => Boolean(page.props.auth.user));

const pro = computed(() => props.tiers.find((tier) => tier.value === 'pro'));

// Both tiers open the same features: only the number of AI calls changes.
const features = [
    'Analyse de recettes et repérage des 14 allergènes',
    'Lecture de factures fournisseurs (texte, photo ou PDF)',
    'Liste de prix, coût matière et fiche du plat',
    'Menus publics avec QR code, sans appel à l’IA',
];
</script>

<template>
    <Head title="Offres et prix indicatifs">
        <meta
            head-key="description"
            name="description"
            content="Les deux offres de recettIA, Free et Pro, et le calcul de leur prix indicatif à partir des coûts mesurés de l'IA. Projet pédagogique, sans vente."
        />
    </Head>

    <div class="pricing" lang="fr">
        <a class="skip" href="#main">Aller au contenu</a>

        <header class="wrap nav">
            <Link :href="home()" class="brand">recettIA</Link>
            <Link :href="home()" class="back">Retour à l'accueil</Link>
        </header>

        <main id="main" tabindex="-1" class="wrap">
            <h1>Offres et prix indicatifs</h1>

            <p class="notice" role="note">
                recettIA est un projet pédagogique : aucune vente, aucun
                paiement. Ces offres illustrent le calcul de prix à partir des
                coûts mesurés.
            </p>

            <section aria-labelledby="h-tiers">
                <h2 id="h-tiers">Deux offres</h2>
                <p>
                    Les deux offres ouvrent les mêmes fonctions. Seul le nombre
                    d'appels à l'IA par mois change.
                </p>

                <div class="cards">
                    <article
                        v-for="tier in tiers"
                        :key="tier.value"
                        class="card"
                        :aria-labelledby="`tier-${tier.value}`"
                    >
                        <h3 :id="`tier-${tier.value}`">{{ tier.label }}</h3>
                        <p class="price">
                            <strong>{{ formatEur(tier.price_eur) }}</strong>
                            par mois
                            <span class="hint">prix indicatif</span>
                        </p>
                        <p class="quota">
                            {{ formatInteger(tier.quota) }} appels à l'IA par
                            mois
                        </p>
                        <ul>
                            <li v-for="feature in features" :key="feature">
                                {{ feature }}
                            </li>
                        </ul>
                    </article>
                </div>

                <div class="actions">
                    <Button
                        v-if="isAuthenticated"
                        as-child
                        class="action h-auto px-6 py-4 text-base font-bold"
                    >
                        <Link :href="dashboard()"
                            >Retour au tableau de bord</Link
                        >
                    </Button>
                    <Button
                        v-else-if="canRegister"
                        as-child
                        class="action h-auto px-6 py-4 text-base font-bold"
                    >
                        <Link :href="register()">Créer un compte</Link>
                    </Button>
                </div>
            </section>

            <section aria-labelledby="h-quota">
                <h2 id="h-quota">Quand le quota est atteint</h2>
                <p>
                    Une analyse de recette et une lecture de facture comptent
                    chacune pour un appel, dans le même quota. Un appel qui
                    échoue ne compte pas. Quand le quota du mois est utilisé,
                    l'IA n'est plus appelée et ce message s'affiche&nbsp;:
                </p>
                <blockquote>{{ quotaMessage }}</blockquote>
                <p>
                    Vos recettes, vos prix, vos fiches et vos menus QR restent
                    accessibles. Seul un administrateur change l'offre d'un
                    compte, à la main.
                </p>
            </section>

            <section aria-labelledby="h-calculation">
                <h2 id="h-calculation">D'où vient ce prix</h2>

                <div
                    class="table-wrap"
                    role="region"
                    aria-label="Coût mesuré d'un appel à l'IA"
                    tabindex="0"
                >
                    <table>
                        <caption>
                            Coût mesuré d'un appel à l'IA (mesures uniques, à
                            actualiser)
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Appel</th>
                                <th scope="col">Coût</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="cost in unit_costs" :key="cost.label">
                                <th scope="row">{{ cost.label }}</th>
                                <td>{{ formatUnitUsd(cost.cost_usd) }}</td>
                            </tr>
                            <tr>
                                <th scope="row">Moyenne simple</th>
                                <td>
                                    {{
                                        formatUnitUsd(
                                            calculation.average_unit_cost_usd,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="table-wrap"
                    role="region"
                    aria-label="Coût de l'IA par utilisateur et par mois"
                    tabindex="0"
                >
                    <table>
                        <caption>
                            Coût de l'IA par utilisateur et par mois, quota
                            entièrement utilisé
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Offre</th>
                                <th scope="col">Cas typique</th>
                                <th scope="col">Pire cas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="tier in tiers" :key="tier.value">
                                <th scope="row">{{ tier.label }}</th>
                                <td>
                                    {{ formatUnitUsd(tier.typical_cost_usd) }}
                                </td>
                                <td>
                                    {{ formatUnitUsd(tier.worst_cost_usd) }}
                                    ({{ formatEur(tier.worst_cost_eur) }})
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p>
                    Le cas typique prend le coût moyen, le pire cas prend le
                    coût mesuré le plus élevé. Pour l'offre Free, ce coût est à
                    la charge du projet.
                </p>

                <template v-if="pro">
                    <h3>Le prix de l'offre Pro, étape par étape</h3>
                    <ol class="steps">
                        <li>
                            IA, pire cas&nbsp;:
                            {{ formatInteger(pro.quota) }} ×
                            {{
                                formatUnitUsd(calculation.highest_unit_cost_usd)
                            }}
                            × {{ formatDecimal(calculation.usd_to_eur) }} € par
                            dollar =
                            {{ formatEur(pro.worst_cost_eur) }}
                        </li>
                        <li>
                            Part des frais fixes (serveur et domaine)&nbsp;:
                            {{ formatEur(calculation.fixed_monthly_eur) }} ÷
                            {{ calculation.paying_users }} utilisateurs Pro =
                            {{ formatEur(calculation.fixed_share_eur) }}
                        </li>
                        <li>
                            Coût par utilisateur&nbsp;:
                            {{ formatEur(calculation.cost_eur) }}
                        </li>
                        <li>
                            Avec une marge visée de
                            {{ calculation.margin_pct }}&nbsp;%&nbsp;:
                            {{ formatEur(calculation.cost_eur) }} ÷ (1 −
                            {{ formatDecimal(calculation.margin_pct / 100) }}) =
                            {{ formatEur(calculation.exact_price_eur) }}
                        </li>
                        <li>
                            Arrondi aux
                            {{ formatEur(calculation.rounding_eur) }} les plus
                            proches&nbsp;:
                            <strong>{{
                                formatEur(calculation.price_eur)
                            }}</strong
                            >, soit une marge réelle de
                            {{
                                formatDecimal(calculation.real_margin_pct)
                            }}&nbsp;%
                        </li>
                    </ol>
                    <p>
                        Le taux de change, les frais fixes, le nombre
                        d'utilisateurs Pro et la marge sont des hypothèses du
                        projet.
                    </p>
                </template>
            </section>
        </main>

        <footer class="wrap footer">
            <p>
                recettIA · Marko Buhovac, Anyssa Ouahib, Jean-Marie BEYA MULUMBA
                · cours 5IDEV, Ifosup Wavre
            </p>
            <LegalFooter />
        </footer>
    </div>
</template>

<style scoped>
/* Same palette as the landing and legal pages, with a dark variant. */
.pricing {
    --ink: #192c25;
    --green: #184b39;
    --on-green: #ffffff;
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

:global(html.dark .pricing) {
    --ink: #eef2ea;
    --green: #d9ef9d;
    --on-green: #13201b;
    --paper: #13201b;
    --surface: #1b2b24;
    --muted: #c3cfc6;
    --line: #34473e;
    --focus: #f0a868;

    color-scheme: dark;
}

.pricing :deep(:focus-visible) {
    outline: 3px solid var(--focus);
    outline-offset: 3px;
}

#main:focus-visible {
    outline: none;
}

.wrap {
    max-width: 960px;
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

.back {
    color: var(--green);
    text-decoration: underline;
    text-underline-offset: 4px;
}

h1,
h2 {
    font-family: Georgia, serif;
    font-weight: 400;
    line-height: 1.1;
    letter-spacing: -0.03em;
}

h1 {
    margin-block: 16px 24px;
    font-size: clamp(2rem, 6vw, 3.2rem);
}

h2 {
    margin-bottom: 12px;
    font-size: clamp(1.7rem, 4vw, 2.3rem);
}

h3 {
    font-size: 1.25rem;
    font-weight: 700;
}

section {
    padding-top: 44px;
}

section > p {
    max-width: 68ch;
    margin-bottom: 12px;
}

.notice,
blockquote {
    max-width: 68ch;
    padding: 14px 18px;
    border-left: 4px solid var(--green);
    background: var(--surface);
}

.notice {
    font-weight: 600;
}

blockquote {
    margin-block: 12px 16px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-top: 24px;
}

.card {
    padding: 26px;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: var(--surface);
}

.price {
    margin-top: 10px;
}

.price strong {
    color: var(--green);
    font-size: 2rem;
}

.hint {
    display: block;
    color: var(--muted);
    font-size: 14px;
}

.quota {
    margin-block: 14px;
    font-weight: 700;
}

.card ul,
.steps {
    padding-left: 20px;
}

.card ul {
    list-style: disc;
}

.steps {
    max-width: 68ch;
    margin-block: 12px 16px;
    list-style: decimal;
}

li {
    margin-bottom: 6px;
}

.actions {
    margin-top: 24px;
}

.action {
    background: var(--green);
    color: var(--on-green);
}

.action:hover {
    background: var(--green);
    text-decoration: underline;
    text-underline-offset: 4px;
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
    border-collapse: collapse;
    font-size: 14px;
}

caption {
    padding: 10px 12px;
    color: var(--muted);
    font-size: 13px;
    text-align: left;
}

th,
td {
    padding: 10px 12px;
    border-top: 1px solid var(--line);
    text-align: left;
}

thead th {
    font-weight: 700;
}

tbody th {
    font-weight: 400;
}

.footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 12px 24px;
    margin-top: 56px;
    padding-block: 25px;
    border-top: 1px solid var(--line);
    font-size: 13px;
}

@media (max-width: 640px) {
    .wrap {
        padding-inline: 18px;
    }

    .cards {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
