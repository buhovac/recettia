<?php

namespace App\Services\PriceLookup;

/**
 * Finds the Open Food Facts categories an ingredient belongs to, from the
 * products a search returned for it (for example "en:butters" for "beurre doux").
 *
 * Why this way: a tag shared by most of the results is probably what the
 * ingredient is. Among those tags, the rarer ones are the more precise: every
 * butter is in "en:dairies", but only butters are in "en:butters". So the tags
 * are ordered from the rarest to the most common (then deeper in the list, which
 * is more specific, then by text so the answer never depends on luck), and the
 * caller tries them one after the other. A tag that is a little off is not a
 * problem: the model still judges the relevance of every product it is shown.
 *
 * Pure code: no state, no network, no model.
 */
final class CategoryFinder
{
    /**
     * @param  list<ProductCandidate>  $candidates
     * @return list<string> Tags to try, from the most specific to the most general.
     */
    public function fromCandidates(array $candidates, int $maxTags = 3): array
    {
        $lists = array_values(array_filter(
            array_map(fn (ProductCandidate $candidate): array => $candidate->categories, $candidates),
            fn (array $tags): bool => $tags !== [],
        ));

        $total = count($lists);

        // One product alone says nothing about the others: no category is trusted.
        if ($total < 2) {
            return [];
        }

        $kept = array_filter(
            $this->statsFor($lists),
            // A tag must be on at least half of the products: count / total >= 0.5, without floats.
            fn (array $stat): bool => $total <= $stat['count'] * 2,
        );

        usort($kept, $this->bySpecificity(...));

        return array_column(array_slice($kept, 0, max(1, $maxTags)), 'tag');
    }

    /**
     * For each tag: on how many products it appears, and the sum of its positions
     * in their lists (0 is the first element). A tag is counted once per product.
     *
     * @param  list<list<string>>  $lists
     * @return array<string, array{tag: string, count: int, positions: int}>
     */
    private function statsFor(array $lists): array
    {
        $stats = [];

        foreach ($lists as $tags) {
            $seen = [];

            foreach ($tags as $position => $tag) {
                if (isset($seen[$tag])) {
                    continue;
                }

                $seen[$tag] = true;
                $stats[$tag] ??= ['tag' => $tag, 'count' => 0, 'positions' => 0];
                $stats[$tag]['count']++;
                $stats[$tag]['positions'] += $position;
            }
        }

        return $stats;
    }

    /**
     * Fewer products first; then deeper in the lists first (the mean position is
     * compared through the sum, since the counts are equal at that point); then
     * the tag text.
     *
     * @param  array{tag: string, count: int, positions: int}  $a
     * @param  array{tag: string, count: int, positions: int}  $b
     */
    private function bySpecificity(array $a, array $b): int
    {
        return $a['count'] <=> $b['count']
            ?: $b['positions'] <=> $a['positions']
            ?: strcmp($a['tag'], $b['tag']);
    }
}
