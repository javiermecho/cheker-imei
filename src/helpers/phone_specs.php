<?php

declare(strict_types=1);

function normalizePhoneName(?string $value): string
{
    if ($value === null) {
        return '';
    }
    $value = (string) $value;
    if ($value === '') {
        return '';
    }
    $utf8 = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $utf8);
    if ($ascii !== false) {
        $value = $ascii;
    }
    $value = str_replace('+', ' PLUS ', (string) $value);
    $value = preg_replace('/[^A-Za-z0-9 ]+/', ' ', (string) $value);
    $value = preg_replace('/\s+/', ' ', (string) $value);
    return strtoupper(trim((string) $value));
}

function loadPhoneSpecsDataset(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $csvPath = __DIR__ . '/../../mobiles_data.csv';
    if (!file_exists($csvPath)) {
        return $cache = [];
    }
    $rows = [];
    $handle = fopen($csvPath, 'r');
    if (!$handle) {
        return $cache = [];
    }
    $header = fgetcsv($handle);
    if (!$header) {
        fclose($handle);
        return $cache = [];
    }
    $columns = array_flip(array_map('trim', $header));
    $idx = [
        'name' => $columns['name'] ?? null,
        'release_date' => $columns['release_date'] ?? null,
        'processor' => $columns['processor'] ?? null,
        'ram_storage' => $columns['ram_storage'] ?? null,
        'rear_camera' => $columns['rear_camera'] ?? null,
        'front_camera' => $columns['front_camera'] ?? null,
        'battery' => $columns['battery'] ?? null,
        'display' => $columns['display'] ?? null,
        'image_url' => $columns['image_url'] ?? null,
        'price' => $columns['price'] ?? null,
        'spec_score' => $columns['spec_score'] ?? null,
        'user_rating' => $columns['user_rating'] ?? null,
        'expert_rating' => $columns['expert_rating'] ?? null,
        'antutu_score' => $columns['antutu_score'] ?? null,
        'awards' => $columns['awards'] ?? null,
        'url' => $columns['url'] ?? null,
        'store' => $columns['store'] ?? null,
    ];
    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) < 3) {
            continue;
        }
        $name = $idx['name'] !== null ? ($row[$idx['name']] ?? '') : '';
        if ($name === '') {
            continue;
        }
        $rows[] = [
            'name' => (string) $name,
            'name_norm' => normalizePhoneName((string) $name),
            'release_date' => $idx['release_date'] !== null ? ($row[$idx['release_date']] ?? '') : '',
            'processor' => $idx['processor'] !== null ? ($row[$idx['processor']] ?? '') : '',
            'ram_storage' => $idx['ram_storage'] !== null ? ($row[$idx['ram_storage']] ?? '') : '',
            'rear_camera' => $idx['rear_camera'] !== null ? ($row[$idx['rear_camera']] ?? '') : '',
            'front_camera' => $idx['front_camera'] !== null ? ($row[$idx['front_camera']] ?? '') : '',
            'battery' => $idx['battery'] !== null ? ($row[$idx['battery']] ?? '') : '',
            'display' => $idx['display'] !== null ? ($row[$idx['display']] ?? '') : '',
            'image_url' => $idx['image_url'] !== null ? ($row[$idx['image_url']] ?? '') : '',
            'price' => $idx['price'] !== null ? ($row[$idx['price']] ?? '') : '',
            'spec_score' => $idx['spec_score'] !== null ? ($row[$idx['spec_score']] ?? '') : '',
            'user_rating' => $idx['user_rating'] !== null ? ($row[$idx['user_rating']] ?? '') : '',
            'expert_rating' => $idx['expert_rating'] !== null ? ($row[$idx['expert_rating']] ?? '') : '',
            'antutu_score' => $idx['antutu_score'] !== null ? ($row[$idx['antutu_score']] ?? '') : '',
            'awards' => $idx['awards'] !== null ? ($row[$idx['awards']] ?? '') : '',
            'url' => $idx['url'] !== null ? ($row[$idx['url']] ?? '') : '',
            'store' => $idx['store'] !== null ? ($row[$idx['store']] ?? '') : '',
        ];
    }
    fclose($handle);
    $cache = $rows;
    return $cache;
}

function isStorageVariant(string $nameNorm): bool
{
    return preg_match('/\b(\d+)\s*(GB|TB)\b/', $nameNorm) === 1;
}

function getBrandAliases(): array
{
    return [
        'MOTOROLA'   => ['MOTO', 'MOTOROLA'],
        'MOTO'       => ['MOTO', 'MOTOROLA'],
        'XIAOMI'     => ['XIAOMI', 'REDMI', 'POCO'],
        'REDMI'      => ['XIAOMI', 'REDMI', 'POCO'],
        'POCO'       => ['XIAOMI', 'REDMI', 'POCO'],
        'SAMSUNG'    => ['SAMSUNG', 'SAM'],
        'GOOGLE'     => ['GOOGLE', 'PIXEL'],
        'PIXEL'      => ['GOOGLE', 'PIXEL'],
        'ONEPLUS'    => ['ONEPLUS', 'ONE PLUS'],
        'HUAWEI'     => ['HUAWEI', 'HONOR'],
        'HONOR'      => ['HUAWEI', 'HONOR'],
        'REALME'     => ['REALME', 'REAL ME'],
        'OPPO'       => ['OPPO'],
        'VIVO'       => ['VIVO'],
        'IQOO'       => ['IQOO', 'VIVO'],
        'APPLE'      => ['APPLE', 'IPHONE'],
        'NOTHING'    => ['NOTHING'],
        'TCL'        => ['TCL'],
        'NOKIA'      => ['NOKIA'],
        'SONY'       => ['SONY', 'XPERIA'],
        'XPERIA'     => ['SONY', 'XPERIA'],
        'ASUS'       => ['ASUS', 'ZENFONE', 'ROG'],
        'ROG'        => ['ASUS', 'ROG'],
        'ZENFONE'    => ['ASUS', 'ZENFONE'],
        'LENOVO'     => ['LENOVO', 'MOTO', 'MOTOROLA', 'LEGION'],
        'LG'         => ['LG'],
        'MEIZU'      => ['MEIZU'],
        'ZTE'        => ['ZTE', 'NUBIA'],
        'NUBIA'      => ['ZTE', 'NUBIA'],
        'BLACKVIEW'  => ['BLACKVIEW'],
        'ULEFONE'    => ['ULEFONE'],
        'DOOGEE'     => ['DOOGEE'],
        'INFINIX'    => ['INFINIX'],
        'TECNO'      => ['TECNO'],
        'ITEL'       => ['ITEL'],
        'LAVA'       => ['LAVA'],
        'MICROMAX'   => ['MICROMAX'],
        'NUBIA'      => ['NUBIA', 'ZTE'],
    ];
}

function normalizeBrandForMatch(string $brandNorm): array
{
    $aliases = getBrandAliases();
    if (isset($aliases[$brandNorm])) {
        return $aliases[$brandNorm];
    }
    return [$brandNorm];
}

function findPhoneSpecs(?string $brand, ?string $model): ?array
{
    $dataset = loadPhoneSpecsDataset();
    if (!$dataset) {
        return null;
    }
    $brand = (string)$brand;
    $model = (string)$model;
    if ($brand === '' && $model === '') {
        return null;
    }

    $brandNorm    = normalizePhoneName($brand);
    $modelNormRaw = normalizePhoneName($model);

    $modelNorm = $modelNormRaw;
    if ($brandNorm !== '' && str_starts_with($modelNormRaw, $brandNorm . ' ')) {
        $modelNorm = substr($modelNormRaw, strlen($brandNorm) + 1);
    } elseif ($brandNorm !== '' && str_starts_with($modelNormRaw, $brandNorm)) {
        $modelNorm = trim(substr($modelNormRaw, strlen($brandNorm)));
    }

    $brandAliases = normalizeBrandForMatch($brandNorm);
    $rawTarget    = trim($brand . ' ' . ltrim($model));
    $targetNorm   = normalizePhoneName($rawTarget);

    $tokensRaw = preg_split('/\s+/', trim($modelNorm));
    if (!is_array($tokensRaw)) {
        $tokensRaw = [];
    }
    $modelTokens = array_values(array_filter($tokensRaw, static function (string $t): bool {
        return $t !== '';
    }));

    // =============== TOKENS DE CATEGORÍA (OBLIGATORIOS SI EXISTEN) ==========
    // iPad vs iPhone son categorías completamente distintas.
    // Un iPad NUNCA puede matchear un iPhone. Es la capa MÁS FUERTE de anti-falso-positivo.
    $categoryTokens = [
        'IPAD','IPHONE','MAC','MACBOOK','WATCH','APPLE WATCH','GALAXY',
        'REDMI','POCO','MOTO','MOTOROLA','PIXEL','NEXUS','XIAOMI',
        'NOTE','TAB','TABLET','HUAWEI','HONOR','REALME','ONEPLUS','OPPO',
        'VIVO','LG','NOKIA','SONY','ERICSSON','BLACKBERRY',
    ];
    $queryCategories = [];
    $hayQueryCategoria = false;
    foreach ($modelTokens as $t) {
        if (in_array($t, $categoryTokens, true)) {
            $queryCategories[] = $t;
            $hayQueryCategoria = true;
        }
    }
    if ($brandNorm !== '' && in_array($brandNorm, $categoryTokens, true)) {
        $queryCategories[] = $brandNorm;
        $hayQueryCategoria = true;
    }
    $queryCategories = array_values(array_unique($queryCategories));

    // =============== TOKENS GENÉRICOS (no importan para distinctive) ==========
    $genericTokens = [
        'MOBILE','PHONE','5G','4G','PLUS','LITE','PRIME','CORE','ULTRA',
        'SAMSUNG','APPLE','GOOGLE','MOTO','XIAOMI','REDMI','POCO',
    ];

    $importantTokens   = [];
    $distinctiveTokens = [];

    foreach ($modelTokens as $t) {
        if ($t === '') {
            continue;
        }
        $len = strlen($t);
        $isAlnumDistinctive = (bool)preg_match('/^[A-Z]{0,4}\d+[A-Z0-9]*$/i', $t);
        $isSufijoConocido   = in_array($t, [
            'PRO','MAX','PLUS','MINI','FE','ULTRA','POWER','EDGE',
            'NOTE','FOLD','FLIP','XCOVER','SE',
        ], true);
        $isCategoryToken   = in_array($t, $categoryTokens, true);
        $isGeneric = in_array($t, $genericTokens, true);

        if ($len <= 1 && !$isCategoryToken) {
            continue;
        }

        // Los tokens de CATEGORÍA (iPad / iPhone) son DISTINTIVOS OBLIGATORIOS
        if ($isCategoryToken) {
            $importantTokens[]   = $t;
            $distinctiveTokens[] = $t;
            continue;
        }
        if ($isGeneric) {
            continue;
        }

        if ($isAlnumDistinctive) {
            $importantTokens[]   = $t;
            $distinctiveTokens[] = $t;
        } elseif ($isSufijoConocido) {
            $importantTokens[] = $t;
        }
    }

    $importantTokens   = array_values(array_unique($importantTokens));
    $distinctiveTokens = array_values(array_unique($distinctiveTokens));

    $containsAnyAlias = static function (string $nameNorm, array $aliases): bool {
        foreach ($aliases as $alias) {
            if ($alias === '') {
                continue;
            }
            if (str_contains($nameNorm, $alias)) {
                return true;
            }
            if (str_starts_with($nameNorm, $alias . ' ')) {
                return true;
            }
        }
        return false;
    };

    $stripToCoreName = static function (string $nameNorm): string {
        $s = (string)preg_replace('/\([^\)]*\)/', ' ', $nameNorm);
        $s = (string)preg_replace('/\b[A-Z]{2,}-[A-Z0-9]{3,}\b/', ' ', $s);
        $s = (string)preg_replace('/\s+/', ' ', $s);
        return trim($s);
    };

    $scoreMatch = static function (array $row) use (
        $targetNorm,
        $modelNorm,
        $brandNorm,
        $brandAliases,
        $containsAnyAlias,
        $modelTokens,
        $importantTokens,
        $distinctiveTokens,
        $stripToCoreName,
        $categoryTokens,
        $queryCategories,
        $hayQueryCategoria
    ): int {
        $nameNorm     = $row['name_norm'];
        $coreNameNorm = $stripToCoreName($nameNorm);
        $score        = 0;

        // ============= BRAND =====================
        $hasBrand = false;
        if ($brandNorm !== '') {
            if (str_contains($nameNorm, $brandNorm)) {
                $hasBrand = true;
            } else {
                $hasBrand = $containsAnyAlias($nameNorm, $brandAliases);
            }
        }
        if ($brandNorm !== '' && !$hasBrand) {
            $score -= 12;
        } else {
            $score += 14;
        }

        // ============= CATEGORÍA OBLIGATORIA (iPad vs iPhone) =====================
        // Capa LETAL anti falso positivo: iPad NUNCA → iPhone.
        if ($hayQueryCategoria) {
            foreach ($queryCategories as $cat) {
                $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($cat, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
                $paddedName = ' ' . $nameNorm . ' ';
                $paddedCore = ' ' . $coreNameNorm . ' ';
                $hN = @preg_match($pattern, $paddedName);
                $hC = @preg_match($pattern, $paddedCore);
                if ($hN === 1 || $hC === 1) {
                    $score += 60;
                } else {
                    $score -= 160;   // MASSIVE PENALTY: categoría distinta.
                }
            }
        } else {
            // Query no dice categoría, pero la fila CSV SÍ → bonus débil a la categoría
            // pero NUNCA penalizo (no había nada en el query).
            foreach ($categoryTokens as $cat) {
                if (in_array($cat, $modelTokens, true)) {
                    continue;
                }
                $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($cat, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
                $hN = @preg_match($pattern, ' ' . $nameNorm . ' ');
                if ($hN === 1) {
                    $score -= 2;
                }
            }
        }

        // ============= ALL MODEL TOKENS =========================================
        $allModelContain = true;
        foreach ($modelTokens as $t) {
            if ($t === '') {
                continue;
            }
            if (!str_contains($nameNorm, $t) && !str_contains($coreNameNorm, $t)) {
                $allModelContain = false;
            }
        }

        $impMatches = 0;
        foreach ($importantTokens as $t) {
            if ($t === '') {
                continue;
            }
            if (str_contains($nameNorm, $t) || str_contains($coreNameNorm, $t)) {
                $impMatches++;
            }
        }
        $impTotal = max(1, count($importantTokens));

        // ============= DISTINCTIVE TOKENS (A11, S24, IPAD, IPHONE, 2, 16, etc.) ===
        $distinctiveAbsentPenalty = 0;
        foreach ($distinctiveTokens as $tok) {
            $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($tok, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
            $paddedName     = ' ' . $nameNorm . ' ';
            $paddedCoreName = ' ' . $coreNameNorm . ' ';
            $hitName = @preg_match($pattern, $paddedName);
            $hitCore = @preg_match($pattern, $paddedCoreName);
            $hit = ($hitName === 1 || $hitCore === 1);
            if ($hit) {
                $score += 25;
            } else {
                $distinctiveAbsentPenalty += 45;
            }
        }
        if ($distinctiveAbsentPenalty > 0) {
            $score -= $distinctiveAbsentPenalty;
        }

        // ============= SUFIJOS ===================================================
        foreach (['PRO MAX','PRO','MAX','PLUS','MINI','FE','ULTRA','POWER','5G','4G','EDGE','NOTE','FOLD','FLIP'] as $sfx) {
            if (!str_contains($modelNorm, $sfx) && !str_contains($nameNorm, $sfx)) {
                continue;
            }
            $hayHas   = str_contains($nameNorm, $sfx);
            $modelHas = str_contains($modelNorm, $sfx);
            if (!$hayHas && $modelHas) {
                $score -= 6;
            } elseif ($hayHas && !$modelHas) {
                $score -= 3;
            } else {
                $score += 3;
            }
        }

        // ============= MODELO SOFT ================================================
        if ($modelNorm !== '') {
            if ($allModelContain) {
                $score += 28;
            } elseif ($importantTokens !== []) {
                $ratio = $impMatches / $impTotal;
                $score += (int)round(22 * $ratio);
            }
            if (str_contains($nameNorm, $modelNorm) || str_contains($coreNameNorm, $modelNorm)) {
                $score += 10;
            }
            if (str_starts_with($coreNameNorm . ' ', $modelNorm . ' ') ||
                str_starts_with($coreNameNorm, $modelNorm)) {
                $score += 12;
            }
        }

        if ($targetNorm !== '' && (str_contains($nameNorm, $targetNorm) || str_contains($coreNameNorm, $targetNorm))) {
            $score += 20;
        }

        $baseModel = $brandNorm !== '' ? ($brandNorm . ' ' . $modelNorm) : $modelNorm;
        if ($baseModel !== '') {
            if (str_starts_with($coreNameNorm . ' ', $baseModel . ' ')) {
                $score += 16;
            } elseif (str_starts_with($nameNorm . ' ', $baseModel . ' ')) {
                $score += 14;
            } elseif (str_starts_with($coreNameNorm, $baseModel)) {
                $score += 12;
            } elseif (str_starts_with($nameNorm, $baseModel)) {
                $score += 8;
            }
        }

        $compareTarget = $targetNorm !== '' ? $targetNorm : $baseModel;
        if ($compareTarget !== '') {
            $lenDiff = abs(strlen($coreNameNorm) - strlen($compareTarget));
            $score -= min(8, intdiv($lenDiff, 5));
        }

        if (!isStorageVariant($nameNorm)) {
            $score += 3;
        }

        return max(-9999, $score);
    };

    $best = null;
    $bestScore = -9999;
    foreach ($dataset as $row) {
        $s = $scoreMatch($row);
        if ($s > $bestScore) {
            $bestScore = $s;
            $best = $row;
        }
    }

    $minScore = 12;
    if (count($distinctiveTokens) > 0 || $hayQueryCategoria) {
        $hayAlgunDistintivo = false;
        if ($best !== null) {
            foreach ($distinctiveTokens as $tok) {
                $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($tok, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
                $paddedName     = ' ' . $best['name_norm'] . ' ';
                $paddedCoreName = ' ' . $stripToCoreName($best['name_norm']) . ' ';
                $hitName = @preg_match($pattern, $paddedName);
                $hitCore = @preg_match($pattern, $paddedCoreName);
                if ($hitName === 1 || $hitCore === 1) {
                    $hayAlgunDistintivo = true;
                    break;
                }
            }
        }
        $minScore = $hayAlgunDistintivo ? 10 : 36;
    }

    if ($best === null || $bestScore < $minScore) {
        return null;
    }

    if (count($distinctiveTokens) > 0) {
        foreach ($distinctiveTokens as $tok) {
            $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($tok, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
            if ($best === null) {
                return null;
            }
            $paddedName     = ' ' . $best['name_norm'] . ' ';
            $paddedCoreName = ' ' . $stripToCoreName($best['name_norm']) . ' ';
            $hitName = @preg_match($pattern, $paddedName);
            $hitCore = @preg_match($pattern, $paddedCoreName);
            if ($hitName !== 1 && $hitCore !== 1) {
                return null;
            }
        }
    }

    if ($hayQueryCategoria) {
        foreach ($queryCategories as $cat) {
            $pattern = '/(?:^|[\s\(\)\-\/\.\,])' . preg_quote($cat, '/') . '(?:$|[\s\(\)\-\/\.\,])/iu';
            if ($best === null) {
                return null;
            }
            $paddedName = ' ' . $best['name_norm'] . ' ';
            $paddedCore = ' ' . $stripToCoreName($best['name_norm']) . ' ';
            $hN = @preg_match($pattern, $paddedName);
            $hC = @preg_match($pattern, $paddedCore);
            if ($hN !== 1 && $hC !== 1) {
                return null;
            }
        }
    }

    return $best;
}

function detectProcessorBrand(?string $processor): ?array
{
    if ($processor === null || trim($processor) === '') {
        return null;
    }
    $norm = normalizePhoneName($processor);
    $patterns = [
        ['label' => 'Apple',        'icon'  => '🍎', 'color' => 'apple',    'match' => ['APPLE A', 'BIONIC']],
        ['label' => 'Qualcomm',     'icon'  => '🔷', 'color' => 'snap',     'match' => ['QUALCOMM SNAPDRAGON', 'SNAPDRAGON']],
        ['label' => 'MediaTek',     'icon'  => '🟣', 'color' => 'mtk',      'match' => ['MEDIATEK', 'MT D', 'MT H', 'MT K', 'DIMENSITY', 'HELIO', 'MT6']],
        ['label' => 'Samsung Exynos', 'icon' => '🧊', 'color' => 'exynos',   'match' => ['EXYNOS']],
        ['label' => 'Google Tensor', 'icon'  => '🟢', 'color' => 'tensor',   'match' => ['GOOGLE TENSOR', 'TENSOR G']],
        ['label' => 'Huawei Kirin', 'icon'  => '🔴', 'color' => 'kirin',    'match' => ['KIRIN', 'HUAWEI KIRIN']],
        ['label' => 'Unisoc',       'icon'  => '🟡', 'color' => 'unisoc',   'match' => ['UNISOC', 'TIGER', 'SPREADTRUM']],
    ];
    foreach ($patterns as $p) {
        foreach ($p['match'] as $m) {
            if (str_contains($norm, $m)) {
                return [
                    'label' => $p['label'] . ' · ' . trim((string) $processor),
                    'icon'  => $p['icon'],
                    'color' => $p['color'],
                ];
            }
        }
    }
    return [
        'label' => trim((string) $processor),
        'icon'  => '⚙️',
        'color' => 'generic',
    ];
}

function detectDisplayType(?string $display): ?array
{
    if ($display === null || trim($display) === '') {
        return null;
    }
    $norm = normalizePhoneName($display);
    $patterns = [
        ['label' => 'Dynamic AMOLED 2X', 'icon' => '🟠', 'color' => 'amoledx', 'match' => ['DYNAMIC AMOLED 2X']],
        ['label' => 'Dynamic AMOLED',    'icon' => '🟠', 'color' => 'amoledd', 'match' => ['DYNAMIC AMOLED']],
        ['label' => 'LTPO AMOLED',       'icon' => '🟠', 'color' => 'ltpo',    'match' => ['LTPO AMOLED', 'AMOLED LTPO']],
        ['label' => 'Super AMOLED',      'icon' => '🟠', 'color' => 'supera',  'match' => ['SUPER AMOLED']],
        ['label' => 'AMOLED',            'icon' => '🟠', 'color' => 'amoled',  'match' => ['AMOLED']],
        ['label' => 'OLED',              'icon' => '🟣', 'color' => 'oled',    'match' => ['OLED']],
        ['label' => 'IPS LCD',           'icon' => '🔵', 'color' => 'ips',     'match' => ['IPS LCD', 'IPS']],
        ['label' => 'LCD',               'icon' => '🔵', 'color' => 'lcd',     'match' => ['LCD']],
        ['label' => 'Incell',            'icon' => '🩵', 'color' => 'incell',  'match' => ['INCELL']],
        ['label' => 'TFT',               'icon' => '⚪', 'color' => 'tft',     'match' => ['TFT']],
        ['label' => 'Retina XDR',        'icon' => '⭐', 'color' => 'retina',  'match' => ['RETINA XDR', 'SUPER RETINA XDR', 'SUPER RETINA']],
    ];
    foreach ($patterns as $p) {
        foreach ($p['match'] as $m) {
            if (str_contains($norm, $m)) {
                return [
                    'label' => $p['label'] . ' · ' . trim((string) $display),
                    'icon'  => $p['icon'],
                    'color' => $p['color'],
                ];
            }
        }
    }
    return [
        'label' => trim((string) $display),
        'icon'  => '🖥️',
        'color' => 'generic',
    ];
}
