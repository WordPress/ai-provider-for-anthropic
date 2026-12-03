# AI Provider for Anthropic

![AI Provider for Anthropic](https://github.com/WordPress/ai-provider-for-anthropic/blob/trunk/.wordpress-org/banner-1544x500.png)

![Required PHP Version](https://img.shields.io/wordpress/plugin/required-php/ai-provider-for-anthropic?label=Requires%20PHP) ![Required WordPress Version](https://img.shields.io/wordpress/plugin/wp-version/ai-provider-for-anthropic?label=Requires%20WordPress) ![WordPress Tested Up To](https://img.shields.io/wordpress/plugin/tested/ai-provider-for-anthropic?label=WordPress) [![GPL-2.0-or-later License](https://img.shields.io/github/license/wordpress/ai-provider-for-anthropic.svg?label=License)](https://github.com/WordPress/ai-provider-for-anthropic/blob/trunk/LICENSE)

![WordPress.org Rating](https://img.shields.io/wordpress/plugin/rating/ai-provider-for-anthropic?label=WP.org%20Rating) ![WordPress Plugin Downloads](https://img.shields.io/wordpress/plugin/dt/ai-provider-for-anthropic?label=WP.org%20Downloads) ![WordPress Plugin Active Installs](https://img.shields.io/wordpress/plugin/installs/ai-provider-for-anthropic?label=WP.org%20Active%20Installs) [![WordPress Playground Demo](https://img.shields.io/wordpress/plugin/v/ai-provider-for-anthropic?logo=wordpress&logoColor=FFFFFF&label=Live%20Demo&labelColor=3858E9&color=3858E9)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/WordPress/ai-provider-for-anthropic/trunk/.wordpress-org/blueprints/blueprint.json)

[![PHPUnit](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/phpunit.yml/badge.svg)](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/phpunit.yml) [![Plugin Check](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/plugin-check.yml) [![Dependency Review](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/dependency-review.yml/badge.svg)](https://github.com/WordPress/ai-provider-for-anthropic/actions/workflows/dependency-review.yml)

> An Anthropic (Claude) provider for the [PHP AI Client](https://github.com/WordPress/php-ai-client) SDK. Works as both a Composer package and a WordPress plugin.

## Requirements

- PHP 7.4 or higher
- WordPress 7.0 or higher

## Installation

### As a Composer Package

```bash
composer require wordpress/ai-provider-for-anthropic
```

### As a WordPress Plugin

1. Download the plugin files
2. Upload to `/wp-content/plugins/ai-provider-for-anthropic/`
3. Activate the plugin through the WordPress admin
4. Add your Anthropic API key under **Settings > Connectors**

## Usage

### With WordPress

The provider automatically registers itself with the PHP AI Client on the `init` hook. Add your API key under **Settings > Connectors**, or configure it in code:

```php
// Set your Anthropic API key (or use the ANTHROPIC_API_KEY environment variable)
putenv('ANTHROPIC_API_KEY=your-api-key');

// Use the provider
$result = AiClient::prompt('Hello, world!')
    ->usingProvider('anthropic')
    ->generateTextResult();
```

### As a Standalone Package

```php
use WordPress\AiClient\AiClient;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

// Register the provider
$registry = AiClient::defaultRegistry();
$registry->registerProvider(AnthropicProvider::class);

// Set your API key
putenv('ANTHROPIC_API_KEY=your-api-key');

// Generate text
$result = AiClient::prompt('Explain quantum computing')
    ->usingProvider('anthropic')
    ->generateTextResult();

echo $result->toText();
```

## Supported Models

Available models are dynamically discovered from the Anthropic API. This includes Claude models for text generation with multimodal input support. See the [Anthropic documentation](https://docs.anthropic.com/en/docs/about-claude/models) for the full list of available models.

## Configuration

The provider uses the `ANTHROPIC_API_KEY` environment variable for authentication. You can set this in your environment or via PHP:

```php
putenv('ANTHROPIC_API_KEY=your-api-key');
```

In WordPress 7.0 and above, you can instead save the key under **Settings > Connectors**, or define an `ANTHROPIC_API_KEY` constant in `wp-config.php`. A key provided via the environment variable or constant takes precedence over one saved in the Connectors screen.

## Maintainers

Maintainers for this repo are [David Stone (@superdav42)](https://github.com/superdav42), [Felix Arntz (@felixarntz)](https://github.com/felixarntz), [Jason Adams (@JasonTheAdams)](https://github.com/JasonTheAdams), [Jeffrey Paul (@jeffpaul)](https://github.com/jeffpaul), and [Lauri Saarni (@saarnilauri)](https://github.com/saarnilauri); all can be reached using the [@WordPress/ai-provider-for-anthropic-maintainers](https://github.com/orgs/WordPress/teams/ai-provider-for-anthropic-maintainers) team.
