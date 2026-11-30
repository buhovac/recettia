<script setup lang="ts">
import { computed, ref } from 'vue';
import ComingSoon from '@/components/landing/ComingSoon.vue';

defineProps<{
    allergens: string[];
}>();

const MIN_SERVINGS = 1;
const MAX_SERVINGS = 100;
const BASE_SERVINGS = 4;

// Fictional example for 4 servings. Costs are in euro cents.
const ingredients = [
    { name: 'Riz arborio', quantity: 320, unit: 'g', cost: 128 },
    { name: 'Crevettes décortiquées', quantity: 400, unit: 'g', cost: 760 },
    { name: 'Gousses d’ail', quantity: 2, unit: 'pièce(s)', cost: 20 },
    { name: 'Beurre', quantity: 60, unit: 'g', cost: 72 },
    { name: 'Céleri', quantity: 200, unit: 'g', cost: 100 },
    { name: 'Parmesan', quantity: 80, unit: 'g', cost: 200 },
];

const baseCost = ingredients.reduce((sum, { cost }) => sum + cost, 0);

const servings = ref(BASE_SERVINGS);
const factor = computed(() => servings.value / BASE_SERVINGS);

const changeServings = (step: number) => {
    servings.value = Math.min(
        MAX_SERVINGS,
        Math.max(MIN_SERVINGS, servings.value + step),
    );
};

const euros = new Intl.NumberFormat('fr-BE', {
    style: 'currency',
    currency: 'EUR',
});
const decimal = new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 2 });

const formatCents = (cents: number): string => euros.format(cents / 100);
</script>

<template>
    <div class="panel">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-2.5">
            <div>
                <h3 class="text-lg font-bold">Risotto aux crevettes</h3>
                <p class="note">Exemple fictif</p>
            </div>
            <span class="tag">DONNÉES DE DÉMO</span>
        </div>

        <div class="portion">
            <b id="servings-label">Portions</b>
            <div class="counter" role="group" aria-labelledby="servings-label">
                <button
                    type="button"
                    aria-label="Diminuer le nombre de portions"
                    :disabled="servings <= MIN_SERVINGS"
                    @click="changeServings(-1)"
                >
                    −
                </button>
                <output aria-live="polite">{{ servings }}</output>
                <button
                    type="button"
                    aria-label="Augmenter le nombre de portions"
                    :disabled="servings >= MAX_SERVINGS"
                    @click="changeServings(1)"
                >
                    +
                </button>
            </div>
        </div>

        <table>
            <caption class="sr-only">
                Ingrédients, quantités et coûts fictifs du risotto aux crevettes
            </caption>
            <thead>
                <tr>
                    <th scope="col">Ingrédient</th>
                    <th scope="col">Quantité</th>
                    <th scope="col">Coût <ComingSoon /></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in ingredients" :key="item.name">
                    <td>{{ item.name }}</td>
                    <td>
                        {{ decimal.format(item.quantity * factor) }}
                        {{ item.unit }}
                    </td>
                    <td>{{ formatCents(item.cost * factor) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="totals" aria-live="polite" aria-atomic="true">
            <div class="total">
                <span class="total-label">
                    Coût total de la recette <ComingSoon />
                </span>
                <strong>{{ formatCents(baseCost * factor) }}</strong>
            </div>
            <div class="total">
                <span class="total-label">Par portion <ComingSoon /></span>
                <strong>{{ formatCents(baseCost / BASE_SERVINGS) }}</strong>
            </div>
        </div>

        <h4 class="mb-2 font-bold">Allergènes détectés (exemple)</h4>
        <ul class="mb-5 flex flex-wrap gap-2">
            <li v-for="allergen in allergens" :key="allergen" class="tag">
                {{ allergen }}
            </li>
        </ul>

        <p class="note">
            Exemple illustratif. Les coûts excluent la main-d’œuvre, l’énergie,
            les pertes et les autres charges. Les allergènes proposés par l’IA
            doivent toujours être vérifiés par le restaurateur.
        </p>
    </div>
</template>

<style scoped>
.panel {
    min-width: 0;
    padding: 28px;
    border-radius: 18px;
    background: white;
    color: var(--ink);
    box-shadow: 0 20px 70px #0002;
}

.note {
    color: var(--muted);
    font-size: 13px;
}

.tag {
    padding: 5px 10px;
    border-radius: 5px;
    background: #eaf1e4;
    color: #28513b;
    font-size: 12px;
    font-weight: 800;
}

.portion {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 15px 0;
    border-block: 1px solid var(--line);
}

.counter {
    display: flex;
    align-items: center;
    gap: 13px;
}

.counter button {
    width: 38px;
    height: 38px;
    border: 1px solid var(--muted);
    border-radius: 7px;
    background: var(--paper);
    font-size: 20px;
    cursor: pointer;
}

.counter button:disabled {
    opacity: 0.4;
    cursor: default;
}

.counter output {
    min-width: 25px;
    font-weight: bold;
    text-align: center;
}

table {
    width: 100%;
    margin: 12px 0;
    border-collapse: collapse;
    font-size: 14px;
}

th,
td {
    padding: 11px 8px 11px 0;
    border-bottom: 1px solid var(--line);
    text-align: left;
    vertical-align: top;
}

th {
    color: var(--muted);
    font-size: 12px;
    font-weight: 700;
}

th:last-child,
td:last-child {
    padding-right: 0;
    text-align: right;
}

.totals {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin: 20px 0;
}

.total {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 6px;
    padding: 15px;
    border-radius: 10px;
    background: #edf3e4;
}

.total-label {
    color: var(--muted);
    font-size: 13px;
}

.total strong {
    font-size: 29px;
    letter-spacing: -1px;
}

@media (max-width: 480px) {
    .panel {
        padding: 18px;
    }

    .total {
        padding: 12px;
    }

    .total strong {
        font-size: 24px;
    }
}
</style>
