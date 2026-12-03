<?php

/**
 * PHPUnit bootstrap file for the AI Provider for Anthropic package.
 *
 * @since 1.0.5
 *
 * @package WordPress\AnthropicAiProvider
 */

declare(strict_types=1);

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
$sdkAutoload = getenv('PHP_AI_CLIENT_AUTOLOAD');
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
} elseif (is_string($sdkAutoload) && $sdkAutoload !== '' && file_exists($sdkAutoload)) {
    require_once $sdkAutoload;
}

// The package autoloader only runs inside WordPress, so stand in for it here.
if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

require_once dirname(__DIR__) . '/src/autoload.php';
