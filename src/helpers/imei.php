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

function analyzeImei(string $imei, ?string $brand = null, ?string $model = null): array
{
    $clean = sanitizeImeiInput($imei);
    $isValid = imeiHasValidLength($clean) && isValidImei($clean);

    $tac6 = '';
    $fac2 = '';
    $snr6 = '';
    $sp1  = '';
    $tac8 = '';

    if (imeiHasValidLength($clean)) {
        $tac6 = substr($clean, 0, 6);
        $fac2 = substr($clean, 6, 2);
        $snr6 = substr($clean, 8, 6);
        $sp1  = substr($clean, 14, 1);
        $tac8 = substr($clean, 0, 8);
    }

    if ($brand !== null && trim($brand) !== '') {
        $phoneType = trim($brand) . ($model !== null && trim($model) !== '' ? ' ' . trim($model) : '');
    } else {
        $phoneType = 'Unknown';
    }

    return [
        'clean'       => $clean,
        'is_valid'    => $isValid,
        'phone_type'  => $phoneType,
        'tac6'        => $tac6,
        'fac2'        => $fac2,
        'snr6'        => $snr6,
        'sp1'         => $sp1,
        'tac8'        => $tac8,
    ];
}
