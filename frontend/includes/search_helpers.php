<?php

function search_normalize_text(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    if ($text === '') {
        return '';
    }

    $text = str_replace(
        ['&', '@', '+', '/', '\\', '-', '_', ',', '.', '(', ')', '[', ']', '{', '}', ':', ';', '"', "'", '?', '!', '#'],
        ' ',
        $text
    );
    $text = preg_replace('/[^\p{L}\p{N}\p{M}\s]/u', ' ', $text);
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim($text);
}

function search_contains_tamil(string $text): bool
{
    return preg_match('/\p{Tamil}/u', $text) === 1;
}

function search_tamil_to_latin(string $text): string
{
    static $independentVowels = [
        'அ' => 'a', 'ஆ' => 'aa', 'இ' => 'i', 'ஈ' => 'ii', 'உ' => 'u', 'ஊ' => 'uu',
        'எ' => 'e', 'ஏ' => 'ee', 'ஐ' => 'ai', 'ஒ' => 'o', 'ஓ' => 'oo', 'ஔ' => 'au',
    ];
    static $consonants = [
        'க' => 'k', 'ங' => 'ng', 'ச' => 'ch', 'ஜ' => 'j', 'ஞ' => 'nj', 'ட' => 't',
        'ண' => 'n', 'த' => 'th', 'ந' => 'n', 'ப' => 'p', 'ம' => 'm', 'ய' => 'y',
        'ர' => 'r', 'ல' => 'l', 'வ' => 'v', 'ழ' => 'zh', 'ள' => 'l', 'ற' => 'r',
        'ன' => 'n', 'ஷ' => 'sh', 'ஸ' => 's', 'ஹ' => 'h', 'ஶ' => 'sh',
    ];
    static $vowelSigns = [
        'ா' => 'aa', 'ி' => 'i', 'ீ' => 'ii', 'ு' => 'u', 'ூ' => 'uu',
        'ெ' => 'e', 'ே' => 'ee', 'ை' => 'ai', 'ொ' => 'o', 'ோ' => 'oo', 'ௌ' => 'au',
    ];

    $text = search_normalize_text($text);
    if ($text === '' || !search_contains_tamil($text)) {
        return $text;
    }

    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $result = [];
    $count = count($chars);

    for ($i = 0; $i < $count; $i++) {
        $char = $chars[$i];

        if (isset($independentVowels[$char])) {
            $result[] = $independentVowels[$char];
            continue;
        }

        if (isset($consonants[$char])) {
            $base = $consonants[$char];
            $next = $chars[$i + 1] ?? '';

            if ($next === '்') {
                $result[] = $base;
                $i++;
                continue;
            }

            if (isset($vowelSigns[$next])) {
                $result[] = $base . $vowelSigns[$next];
                $i++;
                continue;
            }

            $result[] = $base . 'a';
            continue;
        }

        if (preg_match('/\s/u', $char)) {
            $result[] = ' ';
            continue;
        }

        if (preg_match('/[\p{Latin}\p{N}]/u', $char)) {
            $result[] = $char;
        }
    }

    return search_normalize_text(implode('', $result));
}

function search_make_phonetic_key(string $text): string
{
    $text = search_contains_tamil($text) ? search_tamil_to_latin($text) : search_normalize_text($text);
    if ($text === '') {
        return '';
    }

    $patterns = [
        '/ngk/u' => 'ng',
        '/nk/u' => 'ng',
        '/zh/u' => 'l',
        '/aa|ah|aah/u' => 'a',
        '/ee|ea|ei|ey|ii|iy/u' => 'i',
        '/oo|ou|uu|ow/u' => 'u',
        '/ai|ae|ay/u' => 'e',
        '/au|aw/u' => 'o',
        '/ph/u' => 'f',
        '/gh/u' => 'g',
        '/kh/u' => 'k',
        '/ck/u' => 'k',
        '/qu/u' => 'ku',
        '/x/u' => 'ks',
        '/sh/u' => 's',
        '/ch/u' => 'c',
        '/s/u' => 'c',
        '/dh/u' => 'd',
        '/th/u' => 't',
        '/d/u' => 't',
        '/bh/u' => 'b',
        '/b/u' => 'p',
        '/gh/u' => 'g',
        '/g/u' => 'k',
        '/wh/u' => 'v',
        '/w/u' => 'v',
        '/y/u' => 'i',
        '/z/u' => 's',
        '/j/u' => 'c',
        '/q/u' => 'k',
        '/f/u' => 'p',
    ];

    foreach ($patterns as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text);
    }

    $text = preg_replace('/(.)\1+/u', '$1', $text);
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim($text);
}

function search_make_consonant_key(string $text): string
{
    $key = search_make_phonetic_key($text);
    if ($key === '') {
        return '';
    }

    $key = preg_replace('/[aeiou\s]/u', '', $key);

    return $key ?: search_make_phonetic_key($text);
}

function search_make_root_key(string $text): string
{
    $key = search_make_phonetic_key($text);
    if ($key === '') {
        return '';
    }

    $parts = array_filter(explode(' ', $key), static fn($part) => $part !== '');
    $roots = [];

    foreach ($parts as $part) {
        $part = preg_replace('/(?:ai|ae|ay|am|um|om|em|im|u|i|e|a)+$/u', '', $part);
        $part = preg_replace('/(.)\1+/u', '$1', $part);
        $part = trim($part);

        if ($part !== '') {
            $roots[] = $part;
        }
    }

    return trim(implode(' ', $roots));
}

function search_split_terms(string $text): array
{
    $text = search_normalize_text($text);
    if ($text === '') {
        return [];
    }

    return array_values(array_filter(explode(' ', $text), static fn($term) => $term !== ''));
}

function search_unique_values(array $values): array
{
    $values = array_values(array_filter(array_map(static fn($value) => trim((string) $value), $values), static fn($value) => $value !== ''));

    return array_values(array_unique($values));
}

function search_expand_terms(array $terms): array
{
    $expanded = [];

    foreach ($terms as $term) {
        $term = trim((string) $term);
        if ($term === '') {
            continue;
        }

        $expanded[] = $term;
        $termLength = mb_strlen($term, 'UTF-8');

        // Keep short words strict so queries like "malli" do not drift into
        // unrelated "malai" / "mahal" style matches.
        if ($termLength >= 6 && preg_match('/(ai|ei|ey)$/u', $term)) {
            $expanded[] = preg_replace('/(ai|ei|ey)$/u', 'i', $term);
            $expanded[] = preg_replace('/(ai|ei|ey)$/u', 'e', $term);
        }

        if ($termLength >= 6 && preg_match('/e$/u', $term)) {
            $expanded[] = preg_replace('/e$/u', 'i', $term);
        }

        if ($termLength >= 6 && preg_match('/i$/u', $term)) {
            $expanded[] = preg_replace('/i$/u', 'e', $term);
        }

        $singleN = preg_replace('/n{2,}/u', 'n', $term);
        if ($singleN !== $term) {
            $expanded[] = $singleN;
        }
    }

    return search_unique_values($expanded);
}

function search_get_term_aliases(string $term): array
{
    static $aliases = [
        'ennai' => ['enai', 'ennei', 'oil', 'edible oil', 'cooking oil', 'எண்ணெய்'],
        'enai' => ['ennai', 'ennei', 'oil', 'எண்ணெய்'],
        'ennei' => ['ennai', 'enai', 'oil', 'எண்ணெய்'],
        'nallennai' => ['nalla ennai', 'gingelly oil', 'sesame oil', 'நல்லெண்ணெய்'],
        'nalla ennai' => ['nallennai', 'gingelly oil', 'sesame oil', 'நல்லெண்ணெய்'],
        'oil' => ['ennai', 'enai', 'ennei', 'எண்ணெய்'],
        'sombu' => ['sombhu', 'sombu', 'soambu', 'sompu', 'aniseed', 'fennel', 'சோம்பு'],
        'sombhu' => ['sombu', 'soambu', 'sompu', 'aniseed', 'fennel', 'சோம்பு'],
        'soambu' => ['sombu', 'sombhu', 'sompu', 'aniseed', 'fennel', 'சோம்பு'],
        'sompu' => ['sombu', 'sombhu', 'soambu', 'aniseed', 'fennel', 'சோம்பு'],
        'aniseed' => ['sombu', 'sombhu', 'soambu', 'sompu', 'fennel', 'சோம்பு'],
        'fennel' => ['sombu', 'sombhu', 'soambu', 'sompu', 'aniseed', 'சோம்பு'],
        'சோம்பு' => ['sombu', 'sombhu', 'soambu', 'sompu', 'aniseed', 'fennel'],
        'எண்ணெய்' => ['ennai', 'enai', 'ennei', 'oil', 'edible oil', 'cooking oil'],
        'நல்லெண்ணெய்' => ['nallennai', 'nalla ennai', 'gingelly oil', 'sesame oil'],
    ];

    $normalized = search_normalize_text($term);

    return $aliases[$normalized] ?? [];
}

function search_shared_prefix_length(string $left, string $right): int
{
    $max = min(strlen($left), strlen($right));

    for ($i = 0; $i < $max; $i++) {
        if ($left[$i] !== $right[$i]) {
            return $i;
        }
    }

    return $max;
}

function search_has_strong_term_alignment(string $left, string $right): bool
{
    $left = search_contains_tamil($left) ? search_tamil_to_latin($left) : search_normalize_text($left);
    $right = search_contains_tamil($right) ? search_tamil_to_latin($right) : search_normalize_text($right);

    if ($left === '' || $right === '') {
        return false;
    }

    if ($left === $right || str_contains($left, $right) || str_contains($right, $left)) {
        return true;
    }

    $sharedPrefix = search_shared_prefix_length($left, $right);
    $minLength = min(strlen($left), strlen($right));

    if ($minLength <= 5) {
        return $sharedPrefix >= max(1, $minLength - 1);
    }

    return $sharedPrefix >= 3;
}

function search_terms_have_strong_alignment(array $queryTerms, array $fieldTerms): bool
{
    foreach ($queryTerms as $queryTerm) {
        $queryTerm = trim((string) $queryTerm);
        if ($queryTerm === '') {
            continue;
        }

        foreach ($fieldTerms as $fieldTerm) {
            $fieldTerm = trim((string) $fieldTerm);
            if ($fieldTerm === '') {
                continue;
            }

            if (search_has_strong_term_alignment($queryTerm, $fieldTerm)) {
                return true;
            }
        }
    }

    return false;
}

function search_is_short_query(array $query): bool
{
    $normalized = (string) ($query['normalized'] ?? '');
    $terms = $query['terms'] ?? [];

    if ($normalized === '' || count($terms) !== 1) {
        return false;
    }

    return mb_strlen($normalized, 'UTF-8') <= 3 || strlen((string) ($query['phonetic'] ?? '')) <= 3;
}

function search_has_short_term_hit(array $query, array $field): bool
{
    foreach (($query['terms'] ?? []) as $queryTerm) {
        $queryTerm = trim((string) $queryTerm);
        if ($queryTerm === '') {
            continue;
        }

        $queryKey = search_make_phonetic_key($queryTerm);
        $queryLength = mb_strlen($queryTerm, 'UTF-8');
        $queryKeyLength = strlen($queryKey);

        foreach (($field['terms'] ?? []) as $fieldTerm) {
            $fieldTerm = trim((string) $fieldTerm);
            if ($fieldTerm === '') {
                continue;
            }

            $fieldKey = search_make_phonetic_key($fieldTerm);
            $fieldLength = mb_strlen($fieldTerm, 'UTF-8');
            $fieldKeyLength = strlen($fieldKey);

            if ($fieldTerm === $queryTerm) {
                return true;
            }

            if ($queryKey !== '' && $fieldKey === $queryKey) {
                return true;
            }

            if (
                $queryLength >= 3 &&
                $fieldLength <= ($queryLength + 1) &&
                str_starts_with($fieldTerm, $queryTerm) &&
                search_has_strong_term_alignment($queryTerm, $fieldTerm)
            ) {
                return true;
            }

            if (
                $queryKey !== '' &&
                $queryKeyLength >= 2 &&
                $fieldKeyLength <= ($queryKeyLength + 1) &&
                str_starts_with($fieldKey, $queryKey) &&
                search_has_strong_term_alignment($queryTerm, $fieldTerm)
            ) {
                return true;
            }
        }
    }

    return false;
}

function search_prepare_query_variants(string $query): array
{
    $normalized = search_normalize_text($query);
    $latin = search_contains_tamil($normalized) ? search_tamil_to_latin($normalized) : $normalized;
    $phonetic = search_make_phonetic_key($latin);
    $consonant = search_make_consonant_key($latin);
    $baseTerms = search_expand_terms(array_merge(
        search_split_terms($normalized),
        search_split_terms($latin)
    ));
    $aliasTerms = [];

    foreach ($baseTerms as $term) {
        $aliasTerms = array_merge($aliasTerms, search_get_term_aliases($term));
    }

    $terms = search_expand_terms(array_merge($baseTerms, $aliasTerms));

    return [
        'raw' => $query,
        'normalized' => $normalized,
        'latin' => $latin,
        'phonetic' => $phonetic,
        'consonant' => $consonant,
        'root' => search_make_root_key($latin),
        'terms' => $terms,
        'roots' => search_unique_values(array_map('search_make_root_key', $terms)),
    ];
}

function search_prepare_field_variants(string $value): array
{
    $normalized = search_normalize_text($value);
    $latin = search_contains_tamil($normalized) ? search_tamil_to_latin($normalized) : $normalized;
    $phonetic = search_make_phonetic_key($latin);
    $consonant = search_make_consonant_key($latin);
    $terms = search_expand_terms(array_merge(
        search_split_terms($normalized),
        search_split_terms($latin)
    ));

    return [
        'normalized' => $normalized,
        'latin' => $latin,
        'phonetic' => $phonetic,
        'consonant' => $consonant,
        'root' => search_make_root_key($latin),
        'terms' => $terms,
        'roots' => search_unique_values(array_map('search_make_root_key', $terms)),
    ];
}

function search_term_score(string $queryTerm, array $field): float
{
    if ($queryTerm === '') {
        return 0.0;
    }

    $queryKey = search_make_phonetic_key($queryTerm);
    $queryCons = search_make_consonant_key($queryTerm);
    $queryRoot = search_make_root_key($queryTerm);
    $queryLength = mb_strlen($queryTerm, 'UTF-8');
    $best = 0.0;

    foreach ($field['terms'] as $term) {
        $termLength = mb_strlen($term, 'UTF-8');
        if ($termLength < 2) {
            continue;
        }

        if ($term === $queryTerm) {
            return 54.0;
        }

        if (min($queryLength, $termLength) >= 4 && (str_contains($term, $queryTerm) || str_contains($queryTerm, $term))) {
            $best = max($best, 34.0);
        }

        $termKey = search_make_phonetic_key($term);
        $termCons = search_make_consonant_key($term);
        $termRoot = search_make_root_key($term);
        $hasStrongAlignment = search_has_strong_term_alignment($queryTerm, $term);

        if ($queryKey !== '' && $termKey === $queryKey && $hasStrongAlignment) {
            $best = max($best, 50.0);
        } elseif (
            $queryRoot !== '' &&
            $termRoot !== '' &&
            strlen($queryRoot) >= 4 &&
            strlen($termRoot) >= 4 &&
            (
                $termRoot === $queryRoot ||
                str_contains($termRoot, $queryRoot) ||
                str_contains($queryRoot, $termRoot)
            )
        ) {
            $best = max($best, $termRoot === $queryRoot ? 46.0 : 38.0);
        } elseif ($queryCons !== '' && $termCons === $queryCons && strlen($queryCons) >= 4) {
            $best = max($best, 36.0);
        } else {
            if ($queryKey === '' || $termKey === '' || $queryKey[0] !== $termKey[0]) {
                continue;
            }

            if (!$hasStrongAlignment) {
                continue;
            }

            $sharedConsonantPrefix = search_shared_prefix_length($queryCons, $termCons);
            $requiredConsonantPrefix = min(3, min(strlen($queryCons), strlen($termCons)));
            if ($requiredConsonantPrefix > 0 && $sharedConsonantPrefix < $requiredConsonantPrefix) {
                continue;
            }

            $distance = levenshtein($queryKey, $termKey);
            $maxLength = max(strlen($queryKey), strlen($termKey));

            if ($distance === 1 && $maxLength >= 5) {
                $best = max($best, 36.0);
            } elseif ($distance === 2 && $maxLength >= 7) {
                $best = max($best, 28.0);
            }

            similar_text($queryKey, $termKey, $similarity);
            if ($similarity >= 84.0) {
                $best = max($best, 30.0 + ($similarity - 84.0));
            }
        }
    }

    return max($best, 0.0);
}

function search_field_score(array $query, array $field, float $weight = 1.0): float
{
    if ($field['normalized'] === '') {
        return 0.0;
    }

    $score = 0.0;
    $queryValues = search_unique_values([$query['normalized'], $query['latin']]);
    $fieldValues = search_unique_values([$field['normalized'], $field['latin']]);
    $hasStrongTermAlignment = search_terms_have_strong_alignment($query['terms'], $field['terms']);
    $isShortQuery = search_is_short_query($query);
    $hasShortTermHit = $isShortQuery && search_has_short_term_hit($query, $field);

    foreach ($queryValues as $queryValue) {
        if ($queryValue === '') {
            continue;
        }

        foreach ($fieldValues as $fieldValue) {
            if ($fieldValue === '') {
                continue;
            }

            if ($fieldValue === $queryValue) {
                $score = max($score, 260.0);
                continue;
            }

            if (str_starts_with($fieldValue, $queryValue)) {
                $score = max($score, 210.0 - min(30.0, (float) strpos($fieldValue, $queryValue)));
            } elseif (str_contains($fieldValue, $queryValue)) {
                $score = max($score, 170.0 - min(30.0, (float) strpos($fieldValue, $queryValue)));
            }
        }
    }

    if ($hasShortTermHit) {
        $score = max($score, 155.0);
    }

    if ($query['phonetic'] !== '' && $field['phonetic'] !== '') {
        if ($field['phonetic'] === $query['phonetic']) {
            $score = max($score, 180.0);
        } elseif (!$isShortQuery && str_starts_with($field['phonetic'], $query['phonetic'])) {
            $score = max($score, 145.0);
        } elseif (!$isShortQuery && str_contains($field['phonetic'], $query['phonetic'])) {
            $score = max($score, 120.0);
        }

        $sharedConsonantPrefix = search_shared_prefix_length($query['consonant'], $field['consonant']);
        $requiredConsonantPrefix = min(3, min(strlen($query['consonant']), strlen($field['consonant'])));

        if (
            !$isShortQuery &&
            $hasStrongTermAlignment &&
            $query['phonetic'][0] === $field['phonetic'][0] &&
            ($requiredConsonantPrefix === 0 || $sharedConsonantPrefix >= $requiredConsonantPrefix)
        ) {
            $distance = levenshtein($query['phonetic'], $field['phonetic']);
            $maxDistance = max(1, (int) floor(max(strlen($query['phonetic']), strlen($field['phonetic'])) / 4));
            if ($distance <= $maxDistance) {
                $score = max($score, 105.0 - ($distance * 12.0));
            }
        }

        similar_text($query['phonetic'], $field['phonetic'], $similarity);
        if (
            !$isShortQuery &&
            $hasStrongTermAlignment &&
            $similarity >= 82.0 &&
            ($requiredConsonantPrefix === 0 || $sharedConsonantPrefix >= $requiredConsonantPrefix)
        ) {
            $score = max($score, 70.0 + ($similarity - 82.0) * 1.5);
        }
    }

    if ($query['consonant'] !== '' && $field['consonant'] !== '') {
        if ($hasStrongTermAlignment && $field['consonant'] === $query['consonant']) {
            $score = max($score, 130.0);
        }
    }

    if (!empty($query['roots']) && !empty($field['roots'])) {
        foreach ($query['roots'] as $queryRoot) {
            if ($queryRoot === '' || strlen($queryRoot) < 4) {
                continue;
            }

            foreach ($field['roots'] as $fieldRoot) {
                if ($fieldRoot === '' || strlen($fieldRoot) < 4) {
                    continue;
                }

                if ($fieldRoot === $queryRoot) {
                    $score = max($score, 150.0);
                } elseif (str_contains($fieldRoot, $queryRoot) || str_contains($queryRoot, $fieldRoot)) {
                    $score = max($score, 122.0);
                }
            }
        }
    }

    foreach ($query['terms'] as $term) {
        $score += search_term_score($term, $field);
    }

    if ($score <= 0.0) {
        return 0.0;
    }

    return $score * $weight;
}

function search_prepare_catalog_row(array $row): array
{
    $searchableText = trim(implode(' ', array_filter([
        $row['display_name'] ?? '',
        $row['tamil_name'] ?? '',
        $row['tags'] ?? '',
        $row['category'] ?? '',
        $row['sub_category'] ?? '',
    ])));

    return $row + [
        '_search' => [
            'display' => search_prepare_field_variants((string) ($row['display_name'] ?? '')),
            'tamil' => search_prepare_field_variants((string) ($row['tamil_name'] ?? '')),
            'meta' => search_prepare_field_variants($searchableText),
        ],
    ];
}

function search_score_catalog_row(array $query, array $row): float
{
    if ($query['normalized'] === '') {
        return 0.0;
    }

    $displayScore = search_field_score($query, $row['_search']['display'], 1.15);
    $tamilScore = search_field_score($query, $row['_search']['tamil'], 1.12);
    $metaScore = search_field_score($query, $row['_search']['meta'], 0.35);
    $primaryScore = max($displayScore, $tamilScore);
    $score = $primaryScore;

    if ($primaryScore > 0.0) {
        $score += $metaScore;
    } else {
        $score += $metaScore * 0.20;
    }

    if ($displayScore > 0.0 && $tamilScore > 0.0) {
        $score += 30.0;
    }

    return $score;
}

function search_get_active_master_ids(PDO $pdo): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $activeMasterIds = [];

    try {
        $tables = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);

        foreach ($tables as $row) {
            $variantsTable = $row[0];
            $productsTable = preg_replace('/_variants$/', '_products', $variantsTable);

            $checkTable = $pdo->query("SHOW TABLES LIKE '$productsTable'");
            if ($checkTable->rowCount() === 0) {
                continue;
            }

            $productCols = $pdo->query("SHOW COLUMNS FROM `$productsTable`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('product_master_id', $productCols, true)) {
                continue;
            }

            $ids = $pdo->query("
                SELECT DISTINCT product_master_id
                FROM `$productsTable`
                WHERE product_master_id IS NOT NULL
            ")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($ids as $pmid) {
                $activeMasterIds[(int) $pmid] = true;
            }
        }
    } catch (Throwable $e) {
        $activeMasterIds = [];
    }

    $cache = array_keys($activeMasterIds);

    return $cache;
}

function search_get_catalog(PDO $pdo, bool $activeOnly = false): array
{
    static $cache = [];

    $cacheKey = $activeOnly ? 'active' : 'all';
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $sql = "
        SELECT id, display_name, tamil_name, image_path, tags, category, sub_category, description
        FROM product_master
    ";
    $params = [];

    if ($activeOnly) {
        $activeIds = search_get_active_master_ids($pdo);
        if (empty($activeIds)) {
            $cache[$cacheKey] = [];
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($activeIds), '?'));
        $sql .= " WHERE id IN ($placeholders)";
        $params = $activeIds;
    }

    $sql .= ' ORDER BY display_name ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $cache[$cacheKey] = array_map('search_prepare_catalog_row', $stmt->fetchAll(PDO::FETCH_ASSOC));

    return $cache[$cacheKey];
}

function search_find_products(PDO $pdo, string $query, array $options = []): array
{
    $queryData = search_prepare_query_variants($query);
    if ($queryData['normalized'] === '') {
        return [];
    }

    $catalog = search_get_catalog($pdo, !empty($options['active_only']));
    $threshold = $options['threshold'] ?? (mb_strlen($queryData['normalized'], 'UTF-8') <= 2 ? 125.0 : 85.0);
    $results = [];

    foreach ($catalog as $row) {
        $score = search_score_catalog_row($queryData, $row);
        if ($score < $threshold) {
            continue;
        }

        $row['_score'] = $score;
        $results[] = $row;
    }

    usort($results, static function (array $left, array $right): int {
        $scoreCompare = ($right['_score'] <=> $left['_score']);
        if ($scoreCompare !== 0) {
            return $scoreCompare;
        }

        return strcasecmp((string) ($left['display_name'] ?? ''), (string) ($right['display_name'] ?? ''));
    });

    if (!empty($options['limit'])) {
        $results = array_slice($results, 0, (int) $options['limit']);
    }

    return array_map(static function (array $row): array {
        unset($row['_search']);
        return $row;
    }, $results);
}