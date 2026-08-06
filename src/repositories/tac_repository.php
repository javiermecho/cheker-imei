<?php

declare(strict_types=1);

function findDeviceByTac(PDO $pdo, string $tac): ?array
{
    $sql = 'SELECT tac, brand, model, variant
            FROM device_tac_catalog
            WHERE tac = :tac
            LIMIT 1';

    $statement = $pdo->prepare($sql);
    $statement->bindValue(':tac', $tac, PDO::PARAM_STR);
    $statement->execute();

    $device = $statement->fetch();

    return $device ?: null;
}

function getAllBrands(PDO $pdo): array
{
    $sql = 'SELECT DISTINCT brand FROM device_tac_catalog ORDER BY brand ASC';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function getModelsByBrand(PDO $pdo, string $brand): array
{
    $sql = 'SELECT DISTINCT model FROM device_tac_catalog WHERE brand = :brand ORDER BY model ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['brand' => $brand]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function getVariantsByModel(PDO $pdo, string $brand, string $model): array
{
    $sql = 'SELECT DISTINCT variant, tac FROM device_tac_catalog WHERE brand = :brand AND model = :model ORDER BY variant ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['brand' => $brand, 'model' => $model]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function findDeviceByFullMatch(PDO $pdo, string $brand, string $model, string $variant): ?array
{
    $sql = 'SELECT tac, brand, model, variant FROM device_tac_catalog 
            WHERE brand = :brand AND model = :model AND variant = :variant LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['brand' => $brand, 'model' => $model, 'variant' => $variant]);
    $device = $stmt->fetch();
    return $device ?: null;
}

function searchDevices(PDO $pdo, string $query, int $limit = 50): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $terms = array_values(array_filter(explode(' ', $query)));
    if (count($terms) === 0) {
        return [];
    }

    // ============================================================
    //  HELPER: normalizar string a lowercase (multibyte-safe O fallback
    //  ASCII si la extensión mbstring no está cargada en el hosting).
    //  Así evitamos TypeError/Fatal que rompa el JSON del typeahead.
    // ============================================================
    $lower = function (string $s): string {
        static $useMb = null;
        if ($useMb === null) {
            $useMb = extension_loaded('mbstring');
        }
        return $useMb ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    };

    // ============================================================
    //  SISTEMA DE SCORING POR RELEVANCIA (IRROMPIBLE PHP+PCRE)
    //  Estrategia:
    //    1) WHERE LIKE genérico (compatible 100% MySQL/MariaDB)
    //    2) Scoring EN PHP (NO en SQL) con 5 niveles + bonus extra
    //       para "prefijo de token alfanumérico" (ej: A11 → A115M)
    // ============================================================

    // Paso 1 · WHERE LIKE genérico
    $whereClauses = [];
    $whereParams = [];
    foreach ($terms as $i => $term) {
        $likeTerm = '%' . $term . '%';
        $pB = ':sb_brand_' . $i;
        $pM = ':sb_model_' . $i;
        $pV = ':sb_variant_' . $i;
        $whereClauses[] = "(brand LIKE $pB OR model LIKE $pM OR variant LIKE $pV)";
        $whereParams[$pB] = $likeTerm;
        $whereParams[$pM] = $likeTerm;
        $whereParams[$pV] = $likeTerm;
    }

    $fetchLimit = max($limit * 5, 120);
    $sqlCandidates = 'SELECT tac, brand, model, variant
                      FROM device_tac_catalog
                      WHERE ' . implode(' AND ', $whereClauses) . '
                      ORDER BY brand ASC, model ASC, variant ASC
                      LIMIT :lim';

    try {
        $stmt = $pdo->prepare($sqlCandidates);
        foreach ($whereParams as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $fetchLimit, PDO::PARAM_INT);
        $stmt->execute();
        $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }

    if (!$candidates) {
        return [];
    }

    // Paso 2 · Pre-normalizar términos de búsqueda
    $normalizedTerms = [];
    foreach ($terms as $t) {
        $normalizedTerms[] = [
            'raw'   => $t,
            'lower' => $lower($t),
            'len'   => strlen($t),
        ];
    }

    $scoreRow = function (array $row) use ($normalizedTerms, $lower): int {
        $brand   = (string)($row['brand']   ?? '');
        $model   = (string)($row['model']   ?? '');
        $variant = (string)($row['variant'] ?? '');
        $brandL   = $lower($brand);
        $modelL   = $lower($model);
        $variantL = $lower($variant);
        // "Super-string" lowercased para bonus por orden natural (query en el mismo orden)
        $fullL = trim("$brandL $modelL $variantL");

        $score = 0;

        foreach ($normalizedTerms as $nt) {
            $tL = $nt['lower'];
            $t  = $nt['raw'];

            // 1 · Match EXACTO (case-insensitive) → MÁXIMA PRIORIDAD
            if (strcasecmp($brand, $t) === 0)   $score += 100;
            if (strcasecmp($model, $t) === 0)   $score += 140;
            if (strcasecmp($variant, $t) === 0) $score += 90;

            // 2 · Match PALABRA COMPLETA (separadores Unicode / guion / barra / punto / guionbajo)
            //    Separadores permitidos: NO letra, NO dígito, y además -, /, ., _, (, ), [, ]
            $wbPattern = '/(?:^|[\s\-\/\.\(\)\[\]_\,\;\:\=\|\\\\])'
                         . preg_quote($tL, '/')
                         . '(?:$|[\s\-\/\.\(\)\[\]_\,\;\:\=\|\\\\])/iu';
            if (@preg_match($wbPattern, " $brandL ")   === 1) $score += 55;
            if (@preg_match($wbPattern, " $modelL ")   === 1) $score += 80;
            if (@preg_match($wbPattern, " $variantL ") === 1) $score += 45;

            // 3 · Match TOKEN-STARTS-WITH (término EMPIEZA un token después de separador)
            $swPattern = '/(?:^|[\s\-\/\.\(\)\[\]_\,\;\:\=\|\\\\])'
                         . preg_quote($tL, '/')
                         . '/iu';
            if (@preg_match($swPattern, " $brandL ")   === 1) $score += 32;
            if (@preg_match($swPattern, " $modelL ")   === 1) $score += 44;
            if (@preg_match($swPattern, " $variantL ") === 1) $score += 22;

            // 4 · ALPHANUMERIC PREFIX (solución a "samsung a11" vs "A115M")
            //     Si el término empieza con letra(s) + número(s) (patrón Samsung A11)
            //     y aparece como PREFIJO DIRECTO de un token alfanumérico en ANY columna → bonus fuerte.
            //     Ej: "a11" + "A115M" (después de espacio) → sí; "A2216" + "16" → NO (porque 16
            //     no empieza con letra, es puramente numérico).
            if (preg_match('/^[a-z]+\d+[a-z0-9]*$/i', $t)) {
                $prefixPattern = '/(?:^|[\s\-\/\.\(\)\[\]_\,\;\:\=\|\\\\])'
                                 . preg_quote($tL, '/')
                                 . '[a-z0-9]*/iu';
                if (@preg_match($prefixPattern, " $brandL ")   === 1) $score += 60;
                if (@preg_match($prefixPattern, " $modelL ")   === 1) $score += 95;
                if (@preg_match($prefixPattern, " $variantL ") === 1) $score += 55;
            }

            // 5 · Substring simple (último, peso bajo — el buscador original)
            if (strpos($brandL, $tL) !== false)   $score += 10;
            if (strpos($modelL, $tL) !== false)   $score += 14;
            if (strpos($variantL, $tL) !== false) $score += 6;
        }

        // =========================================================
        //  BONUS GLOBALES (por frase completa, no por token)
        // =========================================================
        $qPhrase = implode(' ', array_column($normalizedTerms, 'lower'));
        if ($qPhrase !== '') {
            // Query "samsung a11" aparece consecutivamente en el full texto → +120
            $phrasePattern = '/' . preg_quote($qPhrase, '/') . '/iu';
            if (@preg_match($phrasePattern, $fullL) === 1) {
                $score += 120;
            }
            // Bonus si todos los tokens están en la columna model (el campo principal)
            $allInModel = true;
            foreach ($normalizedTerms as $nt) {
                if (strpos($modelL, $nt['lower']) === false) { $allInModel = false; break; }
            }
            if ($allInModel) $score += 50;
        }

        return $score;
    };

    // Puntuar y ordenar
    $scored = [];
    foreach ($candidates as $c) {
        $scored[] = [
            'row'   => $c,
            'score' => $scoreRow($c),
        ];
    }

    usort($scored, function ($a, $b) {
        $d = $b['score'] <=> $a['score'];
        if ($d !== 0) return $d;
        $d = strcasecmp($a['row']['brand'], $b['row']['brand']);
        if ($d !== 0) return $d;
        $d = strcasecmp($a['row']['model'], $b['row']['model']);
        if ($d !== 0) return $d;
        return strcasecmp($a['row']['variant'], $b['row']['variant']);
    });

    $scored = array_slice($scored, 0, $limit);

    $out = [];
    foreach ($scored as $s) {
        $out[] = [
            'tac'     => $s['row']['tac'],
            'brand'   => $s['row']['brand'],
            'model'   => $s['row']['model'],
            'variant' => $s['row']['variant'],
        ];
    }
    return $out;
}
