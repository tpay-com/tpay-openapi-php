<?php

require __DIR__.'/vendor/tpay-com/coding-standards/bootstrap.php';

$config = Tpay\CodingStandards\PhpCsFixerConfigFactory::createWithLegacyRules();
$config->setFinder(
    PhpCsFixer\Finder::create()
        ->ignoreDotFiles(false)
        ->in(__DIR__.'/..')
);

// The Stringable interface exists since PHP 8.0, while the library supports PHP 7.1.
$config->setRules(['PhpCsFixerCustomFixers/stringable_interface' => false] + $config->getRules());

return $config;
