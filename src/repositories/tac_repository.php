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
    $sql = 'SELECT DISTINCT brand
            FROM device_tac_catalog
            WHERE brand IS NOT NULL AND brand <> ""
            ORDER BY brand ASC';

    $statement = $pdo->query($sql);
    return $statement->fetchAll(PDO::FETCH_COLUMN, 0);
}

function getModelsByBrand(PDO $pdo, string $brand): array
{
    $sql = 'SELECT DISTINCT model
            FROM device_tac_catalog
            WHERE brand = :brand AND model IS NOT NULL AND model <> ""
            ORDER BY model ASC';

    $statement = $pdo->prepare($sql);
    $statement->bindValue(':brand', $brand, PDO::PARAM_STR);
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_COLUMN, 0);
}

function findDevicesByBrandAndModel(PDO $pdo, string $brand, string $model): array
{
    $sql = 'SELECT tac, brand, model, variant
            FROM device_tac_catalog
            WHERE brand = :brand AND model = :model
            ORDER BY variant ASC, tac ASC';

    $statement = $pdo->prepare($sql);
    $statement->bindValue(':brand', $brand, PDO::PARAM_STR);
    $statement->bindValue(':model', $model, PDO::PARAM_STR);
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
