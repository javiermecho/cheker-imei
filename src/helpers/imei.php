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

function calculateLuhnCheckDigit(string $first14): string
{
    $clean = preg_replace('/[^0-9]/', '', $first14) ?? '';
    if (strlen($clean) < 14) {
        return '';
    }
    $clean = substr($clean, 0, 14);

    $sum = 0;
    $digits = str_split($clean);
    $length = 14;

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

    $mod = $sum % 10;
    $check = $mod === 0 ? 0 : (10 - $mod);
    return (string) $check;
}

function generateVariantImei(string $baseImei, string $mode = 'random'): ?string
{
    $clean = sanitizeImeiInput($baseImei);
    $len = strlen($clean);
    if ($len < 8) {
        return null;
    }

    $tac8 = substr($clean, 0, 8);
    $tac6 = substr($tac8, 0, 6);

    switch ($mode) {
        case 'next':
            if ($len >= 14) {
                $currentSnr = (int) substr($clean, 8, 6);
                $newSnrInt = ($currentSnr + 1) % 1000000;
                $snr6 = str_pad((string) $newSnrInt, 6, '0', STR_PAD_LEFT);
            } else {
                $snr6 = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            }
            $tac8Effective = $tac8;
            break;

        case 'prev':
            if ($len >= 14) {
                $currentSnr = (int) substr($clean, 8, 6);
                $newSnrInt = ($currentSnr - 1 + 1000000) % 1000000;
                $snr6 = str_pad((string) $newSnrInt, 6, '0', STR_PAD_LEFT);
            } else {
                $snr6 = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            }
            $tac8Effective = $tac8;
            break;

        case 'full-random':
            $randFac2 = str_pad((string) random_int(0, 99), 2, '0', STR_PAD_LEFT);
            $tac8Effective = $tac6 . $randFac2;
            $snr6 = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            break;

        case 'random':
        default:
            $tac8Effective = $tac8;
            $snr6 = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            break;
    }

    $first14 = $tac8Effective . $snr6;
    $sp1 = calculateLuhnCheckDigit($first14);
    if ($sp1 === '' || strlen($first14) !== 14) {
        return null;
    }
    $newImei = $first14 . $sp1;
    return (strlen($newImei) === 15 && isValidImei($newImei)) ? $newImei : null;
}

function generateRandomValidImeiFromTac(string $tac8): ?string
{
    $clean = preg_replace('/[^0-9]/', '', $tac8) ?? '';
    if (strlen($clean) < 8) {
        return null;
    }
    return generateVariantImei($clean, 'full-random');
}
