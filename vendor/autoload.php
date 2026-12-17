<?php
// Autoloader PSR-4 manual para el namespace Modules\DebugNotices (evita necesidad de composer install).

spl_autoload_register(function ($class) {
    $prefix = 'Modules\\DebugNotices\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
