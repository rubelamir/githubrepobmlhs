<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/error-pages.php';

// Wrapper pages (404.php, 500.php ...) preset $errorCode. A direct visit without
// a valid ?code= is a 404, never a fake 200.
$errorCode = isset($errorCode) ? (int) $errorCode : errorPageNormalizeCode($_GET['code'] ?? '');
errorPageRender($errorCode);
