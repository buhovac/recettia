const LOCALE = 'fr-BE';

const usd = new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'USD',
    currencyDisplay: 'narrowSymbol',
    minimumFractionDigits: 2,
    maximumFractionDigits: 4,
});

// One model call costs a fraction of a cent: four decimals would hide it.
const unitUsd = new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'USD',
    currencyDisplay: 'narrowSymbol',
    minimumFractionDigits: 2,
    maximumFractionDigits: 7,
});

const eur = new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 3,
});

const decimal = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 2 });

const integer = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 });

const percent = new Intl.NumberFormat(LOCALE, {
    style: 'percent',
    maximumFractionDigits: 1,
});

const seconds = new Intl.NumberFormat(LOCALE, {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

// Dates follow the browser locale. Days are UTC days, so they must not shift.
const day = new Intl.DateTimeFormat(undefined, {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

const dateTime = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'short',
    timeStyle: 'short',
});

export const formatUsd = (value: string | number): string =>
    usd.format(Number(value));

export const formatUnitUsd = (value: string | number): string =>
    unitUsd.format(Number(value));

export const formatEur = (value: string | number): string =>
    eur.format(Number(value));

export const formatDecimal = (value: string | number): string =>
    decimal.format(Number(value));

export const formatInteger = (value: number): string => integer.format(value);

export const formatPercent = (ratio: number): string => percent.format(ratio);

export const formatSeconds = (milliseconds: number): string =>
    `${seconds.format(milliseconds / 1000)} s`;

export const formatDay = (date: string): string =>
    day.format(new Date(`${date}T00:00:00Z`));

export const formatDateTime = (value: string | null): string =>
    value === null ? '—' : dateTime.format(new Date(value));
