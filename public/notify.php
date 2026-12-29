<?php
declare(strict_types=1);

/**
 * notify.php - Webhook forwarder alias for SUD notifications
 * Routes directly to games.php notify handler
 */

$_SERVER['SUD_ENDPOINT'] = 'notify';
require_once __DIR__ . '/games.php';
