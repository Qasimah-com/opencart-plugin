<?php

declare(strict_types=1);

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('The Qasimha library is not built: system/library/qasimha/vendor is missing');
}
require_once $autoload;
