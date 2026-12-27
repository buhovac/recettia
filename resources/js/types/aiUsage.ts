/** Costs are decimal strings in USD, formatted only when displayed. */
export type AiUsagePeriod = '7d' | '30d' | 'all';

export type AiUsageTotals = {
    cost_usd: string;
    calls: number;
    success_rate: number;
    avg_cost_per_success_usd: string;
    avg_duration_ms: number;
    tokens_in: number;
    tokens_out: number;
};

export type AiUsageBudget = {
    /** Zero means the budget guard is disabled. */
    cap_usd: string;
    spent_usd: string;
    remaining_usd: string;
};

export type AiUsageDay = {
    /** UTC day, as YYYY-MM-DD. */
    date: string;
    calls: number;
    cost_usd: string;
};

export type AiUsageOutcome = {
    outcome: string;
    label: string;
    calls: number;
    cost_usd: string;
};

export type AiUsageModel = {
    model: string;
    calls: number;
    cost_usd: string;
    tokens_in: number;
    tokens_out: number;
};

export type AiUsageFeature = {
    feature: string;
    label: string;
    calls: number;
    cost_usd: string;
    /** Null when no call has a reported cost. */
    avg_cost_usd: string | null;
};

export type AiUsageUser = {
    name: string;
    email: string | null;
    calls: number;
    cost_usd: string;
    /** Current UTC month. Null for deleted users, null limit for admins. */
    quota: { used: number; limit: number | null } | null;
};

export type AiUsageCall = {
    id: number;
    created_at: string | null;
    user: string;
    model: string;
    outcome: string;
    outcome_label: string;
    tokens_in: number;
    tokens_out: number;
    cost_usd: string | null;
    duration_ms: number;
    error: string | null;
    /** Answered by the simulated provider: free, outside quota and budget. */
    is_fake: boolean;
};

export type AiUsageSimulated = {
    calls: number;
    by_outcome: { outcome: string; label: string; calls: number }[];
};
