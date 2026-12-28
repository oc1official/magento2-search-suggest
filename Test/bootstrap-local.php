<?php
declare(strict_types=1);

// Bootstrap for running the tests without a Magento installation.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Furman\\SearchSuggest\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

foreach (glob(__DIR__ . '/Stubs/*.php') ?: [] as $stub) {
    require_once $stub;
}
