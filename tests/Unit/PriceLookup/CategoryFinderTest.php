<?php

use App\Services\PriceLookup\CategoryFinder;
use App\Services\PriceLookup\ProductCandidate;

/*
 * Pure code: no network, no model. The "beurre doux" tags are the shape seen in a
 * real Open Food Facts search; the products and their mix are made up.
 */

/**
 * One product per category list, with obviously false codes.
 *
 * @param  list<list<string>>  $lists
 * @return list<ProductCandidate>
 */
function cfCandidates(array $lists): array
{
    $candidates = [];

    foreach ($lists as $index => $categories) {
        $candidates[] = new ProductCandidate(sprintf('00000000%05d', $index + 1), 'Produit '.($index + 1), categories: $categories);
    }

    return $candidates;
}

/**
 * Ten results of a "beurre doux" search: 9 are butters, 1 is not. Only 3 carry
 * "en:creams" and only 4 carry "en:unsalted-butters".
 *
 * @return list<list<string>>
 */
function cfButterLists(): array
{
    $withCreams = ['en:dairies', 'en:spreads', 'en:fats', 'en:creams', 'en:spreadable-fats', 'en:animal-fats', 'en:dairy-spreads', 'en:milkfat', 'en:butters', 'en:unsalted-butters'];
    $plain = ['en:dairies', 'en:spreads', 'en:fats', 'en:spreadable-fats', 'en:animal-fats', 'en:dairy-spreads', 'en:milkfat', 'en:butters'];
    $unsalted = [...$plain, 'en:unsalted-butters'];
    // Same family, but not a butter.
    $notButter = ['en:dairies', 'en:spreads', 'en:fats', 'en:spreadable-fats', 'en:animal-fats', 'en:dairy-spreads', 'en:milkfat', 'en:ghee'];

    return [$withCreams, $plain, $withCreams, $plain, $unsalted, $plain, $notButter, $withCreams, $plain, $plain];
}

test('beurre doux: the butter category first, then the tags on every product, the deepest first', function () {
    $finder = new CategoryFinder;
    $candidates = cfCandidates(cfButterLists());

    // en:butters is on 9 products out of 10, the next ones on all 10, so it is first.
    // The creams (3 of 10) and unsalted butters (4 of 10) tags are on fewer than half.
    expect($finder->fromCandidates($candidates))->toBe(['en:butters', 'en:milkfat', 'en:dairy-spreads'])
        ->and($finder->fromCandidates($candidates, 20))->toBe([
            'en:butters', 'en:milkfat', 'en:dairy-spreads', 'en:animal-fats', 'en:spreadable-fats', 'en:fats', 'en:spreads', 'en:dairies',
        ]);
});

test('beurre doux: a tag on half of the products or more is kept, even a more specific one', function () {
    $lists = cfButterLists();
    // 5 of 10 products now carry "en:unsalted-butters": exactly half.
    $lists[1][] = 'en:unsalted-butters';

    expect((new CategoryFinder)->fromCandidates(cfCandidates($lists), 2))->toBe(['en:unsalted-butters', 'en:butters']);
});

test('no category at all gives nothing', function () {
    $finder = new CategoryFinder;

    expect($finder->fromCandidates([]))->toBe([])
        ->and($finder->fromCandidates(cfCandidates([[], [], []])))->toBe([]);
});

test('a single product with categories is not enough', function () {
    $finder = new CategoryFinder;

    expect($finder->fromCandidates(cfCandidates([['en:dairies', 'en:butters']])))->toBe([])
        ->and($finder->fromCandidates(cfCandidates([['en:dairies', 'en:butters'], [], []])))->toBe([]);
});

test('a tag on fewer than half of the products is left out, one on exactly half is kept', function () {
    $candidates = cfCandidates([
        ['en:all', 'en:half', 'en:rare'],
        ['en:all', 'en:half'],
        ['en:all'],
        ['en:all'],
    ]);

    // 4 products: en:rare is on 1 (25 %), en:half on 2 (50 %), en:all on 4.
    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:half', 'en:all']);
});

test('with an odd number of products, a tag on a bit less than half is left out', function () {
    $candidates = cfCandidates([['en:all', 'en:two'], ['en:all', 'en:two'], ['en:all'], ['en:all'], ['en:all']]);

    // 5 products: 2 is 40 %.
    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:all']);

    $candidates = cfCandidates([['en:all', 'en:three'], ['en:all', 'en:three'], ['en:all', 'en:three'], ['en:all'], ['en:all']]);

    // 3 of 5 is 60 %.
    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:three', 'en:all']);
});

test('on equal counts the deeper tag comes first, even when the text would say otherwise', function () {
    $candidates = cfCandidates([['en:a', 'en:b'], ['en:a', 'en:b']]);

    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:b', 'en:a']);
});

test('the depth is the mean position over the products that carry the tag', function () {
    // Positions: en:m 0 and 2 (mean 1), en:n 1 and 0 (mean 0.5), en:o 2 and 1 (mean 1.5).
    $candidates = cfCandidates([['en:m', 'en:n', 'en:o'], ['en:n', 'en:o', 'en:m']]);

    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:o', 'en:m', 'en:n']);
});

test('on equal counts and equal depth the text decides, whatever the order of the products', function () {
    $lists = [['en:b', 'en:a'], ['en:a', 'en:b']];
    $finder = new CategoryFinder;

    expect($finder->fromCandidates(cfCandidates($lists)))->toBe(['en:a', 'en:b'])
        ->and($finder->fromCandidates(cfCandidates(array_reverse($lists))))->toBe(['en:a', 'en:b']);
});

test('the number of tags is capped, and always at least one', function (int $maxTags, int $expected) {
    $candidates = cfCandidates(array_fill(0, 4, ['en:one', 'en:two', 'en:three', 'en:four', 'en:five']));

    $tags = (new CategoryFinder)->fromCandidates($candidates, $maxTags);

    expect($tags)->toHaveCount($expected)
        // The deepest come first.
        ->and($tags[0])->toBe('en:five');
})->with([
    'three' => [3, 3],
    'two' => [2, 2],
    'one' => [1, 1],
    'zero is raised to one' => [0, 1],
    'a negative number is raised to one' => [-5, 1],
    'more than there are' => [50, 5],
]);

test('by default three tags are returned', function () {
    $candidates = cfCandidates(array_fill(0, 3, ['en:one', 'en:two', 'en:three', 'en:four', 'en:five']));

    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:five', 'en:four', 'en:three']);
});

test('the answer does not depend on the order of the products', function () {
    $finder = new CategoryFinder;
    $candidates = cfCandidates(cfButterLists());
    $expected = $finder->fromCandidates($candidates, 20);

    $evensThenOdds = array_merge(
        array_filter($candidates, fn (ProductCandidate $candidate): bool => (int) $candidate->code % 2 === 0),
        array_filter($candidates, fn (ProductCandidate $candidate): bool => (int) $candidate->code % 2 === 1),
    );

    expect($expected)->not->toBe([])
        ->and($finder->fromCandidates(array_reverse($candidates), 20))->toBe($expected)
        ->and($finder->fromCandidates([...array_slice($candidates, 3), ...array_slice($candidates, 0, 3)], 20))->toBe($expected)
        ->and($finder->fromCandidates($evensThenOdds, 20))->toBe($expected);
});

test('products without categories do not count in the total', function () {
    $candidates = cfCandidates([['en:a', 'en:b'], ['en:a'], [], [], []]);

    // 2 products have categories: en:b is on 1 of them, exactly half. Counted over
    // all 5 products it would be 20 % and everything would be dropped.
    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:b', 'en:a']);
});

test('a tag repeated inside one product counts once for that product', function () {
    $candidates = cfCandidates([['en:a', 'en:a', 'en:b'], ['en:b']]);

    // en:a is on 1 product, en:b on 2: en:a is the rarer one. Counted per
    // occurrence, en:a would be on 2 and come after en:b (depth 0.5 against 1).
    expect((new CategoryFinder)->fromCandidates($candidates))->toBe(['en:a', 'en:b']);
});
