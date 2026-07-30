<?php

declare(strict_types=1);

function getSearchHistory(): array
{
    return $_SESSION['search_history'] ?? [];
}

function addSearchHistory(array $entry, int $limit = 5): void
{
    $history = getSearchHistory();
    array_unshift($history, $entry);
    $_SESSION['search_history'] = array_slice($history, 0, $limit);
}
