<?php
// This file is copied from config/symfony/php/.php-cs-fixer.dist.php in https://github.com/itk-dev/devops_itkdev-docker.
// Feel free to edit the file, but consider making a pull request if you find a general issue with the file.

// https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/blob/master/doc/config.rst

$finder = new PhpCsFixer\Finder();
// Check all files …
$finder->in(__DIR__);
// … that are not ignored by VCS
$finder->ignoreVCSIgnored(true);

$config = new PhpCsFixer\Config();
$config->setFinder($finder);
// The rule "native_function_invocation" is risky, because it can change which function a name gives in a namespace.
$config->setRiskyAllowed(true);

$config->setRules([
  '@Symfony' => true,
  // Global functions have no leading backslash, also the functions that PHP optimizes. One form for all.
  'native_function_invocation' => ['include' => [], 'strict' => true],
]);

return $config;
