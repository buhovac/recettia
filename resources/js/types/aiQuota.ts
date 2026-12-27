/** Limit and remaining are null when unlimited (admins). */
export type AiQuotaSummary = {
    unlimited: boolean;
    limit: number | null;
    used: number;
    remaining: number | null;
    /** ISO date, first day of next month at 00:00 UTC. */
    resets_at: string;
    /** Same date in French, formatted in UTC by the server. */
    resets_on: string;
    tier: { value: string; label: string };
};
