<?php
declare(strict_types=1);

/**
 * Główna definicja wersji serwisu quizu (Single Source of Truth).
 * Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
 */
if (!defined('QUIZZ_APP_VERSION')) {
    define('QUIZZ_APP_VERSION', '0.0.12');
}

if (!function_exists('quizz_app_version')) {
    function quizz_app_version(): string
    {
        return QUIZZ_APP_VERSION;
    }
}
