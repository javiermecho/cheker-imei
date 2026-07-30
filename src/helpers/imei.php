<?php

declare(strict_types=1);

function sanitizeImeiInput(string $input): string
{
    // Eliminar TODO lo que no sea número
    $clean = preg_replace('/[^0-9]/', '', $input);
    return $clean ?? '';
}

function imeiContainsOnlyDigits(string $imei): bool
{
    return $imei !== '' && ctype_digit($imei);
}

function imeiHasValidLength(string $imei): bool
{
    return strlen($imei) === 15;
}

function isValidImei(string $imei): bool
{
    if (!imeiContainsOnlyDigits($imei) || !imeiHasValidLength($imei)) {
        return false;
    }

    $sum = 0;
    $digits = str_split($imei);
    $length = count($digits);

    for ($index = 0; $index < $length; $index++) {
        $digit = (int) $digits[$index];

        if ($index % 2 === 1) {
            $digit *= 2;
            if ($digit > 9) {
                $digit -= 9;
            }
        }

        $sum += $digit;
    }

    return $sum % 10 === 0;
}

function extractTac(string $imei): string
{
    return substr($imei, 0, 8);
}

function maskImei(string $imei): string
{
    $length = strlen($imei);

    if ($length <= 8) {
        return $imei;
    }

    return substr($imei, 0, 4) . str_repeat('*', $length - 8) . substr($imei, -4);
}

function escape(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
