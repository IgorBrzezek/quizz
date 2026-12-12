<?php
declare(strict_types=1);

/**
 * panel/logout.php - wylogowanie z panelu administracyjnego.
 */

require_once __DIR__ . '/auth.php';
quiz_admin_logout();
header('Location: login.php?loggedout=1');
exit;
