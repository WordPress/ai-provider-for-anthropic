# Changelog

All notable changes to this project will be documented in this file.  The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased] - TBD

## [1.0.6] - 2026-12-03
### Changed
- Updated setup and FAQ documentation for Connectors API-key configuration, key precedence, and connection troubleshooting ([#56](https://github.com/WordPress/ai-provider-for-anthropic/pull/56)).
- Bump WordPress tested-up-to version 7.2 ([#58](https://github.com/WordPress/ai-provider-for-anthropic/pull/58)).
- Bump WordPress minimum supported version to 7.0 ([#58](https://github.com/WordPress/ai-provider-for-anthropic/pull/58)).

### Fixed
- Support Anthropic Agent Skills by ignoring code-execution results, merging custom tools, and preserving containers when resuming paused turns ([#26](https://github.com/WordPress/ai-provider-for-anthropic/pull/26)).
- Flatten top-level `oneOf`, `anyOf`, and `allOf` in tool input schemas to prevent Anthropic requests from failing ([#43](https://github.com/WordPress/ai-provider-for-anthropic/pull/43)).
- Report server tool usage, such as web search request counts, in the result's additional data ([#46](https://github.com/WordPress/ai-provider-for-anthropic/pull/46)).
- Restored corrupted metadata for four development dependencies in `composer.lock`, resolving Composer installation conflicts ([#49](https://github.com/WordPress/ai-provider-for-anthropic/pull/49)).
- Defaulted `max_tokens` to the model's output limit (capped at 16,000) instead of a fixed 4,096 when no limit is configured, and reported the limit that was actually sent in `TokenLimitReachedException` ([#55](https://github.com/WordPress/ai-provider-for-anthropic/issues/55)).

### Developer
- Enabled AI editor experiments in the Playground blueprint ([#47](https://github.com/WordPress/ai-provider-for-anthropic/pull/47)).
- Added Security policy with responsible disclosure guidance and a link to the WordPress HackerOne program ([#50](https://github.com/WordPress/ai-provider-for-anthropic/pull/50)).
- Added a global `CODEOWNERS` fallback assigning all files to the maintainers team ([#51](https://github.com/WordPress/ai-provider-for-anthropic/pull/51)).
- Added maintainer information to the README and contribution guidelines in `CONTRIBUTING.md` ([#52](https://github.com/WordPress/ai-provider-for-anthropic/pull/52)).
- Added test coverage for HTTP 529 Overloaded and other 5xx responses surfaced as `ServerException` ([#53](https://github.com/WordPress/ai-provider-for-anthropic/pull/53)).
- Added Dependabot updates for GitHub Actions and Composer, plus dependency review and WordPress Plugin Check workflows ([#60](https://github.com/WordPress/ai-provider-for-anthropic/pull/60)).
- Bump `actions/checkout` from 5.0.1 to 7.0.1 ([#64](https://github.com/WordPress/ai-provider-for-anthropic/pull/64)).
- Bump `actions/github-script` from 7.0.1 to 9.0.0 ([#64](https://github.com/WordPress/ai-provider-for-anthropic/pull/64)).
- Bump `shivammathur/setup-php` from 2.37.2 to 2.40.0 ([#64](https://github.com/WordPress/ai-provider-for-anthropic/pull/64)).

## [1.0.5] - 2026-10-01
### Changed
- Throw `TokenLimitReachedException` when the Anthropic API stops with `max_tokens` or `model_context_window_exceeded`, instead of silently returning a truncated result ([#4](https://github.com/WordPress/ai-provider-for-anthropic/pull/4)).
- Added a WordPress Playground preview blueprint ([#40](https://github.com/WordPress/ai-provider-for-anthropic/pull/40)).

### Fixed
- Preserved extended thinking signatures across conversation turns, preventing "thinking.signature: Field required" errors on multi-turn conversations ([#31](https://github.com/WordPress/ai-provider-for-anthropic/pull/31)).
- Continued turns that stop with `pause_turn` instead of returning a truncated result ([#32](https://github.com/WordPress/ai-provider-for-anthropic/pull/32)).
- Made model sorting robust to empty regex matches and tested compatibility with PHP AI Client 1.3.1 ([#34](https://github.com/WordPress/ai-provider-for-anthropic/pull/34)).
- Anthropic thinking-token usage is now reported via thoughtTokens, with totals preserved and paused-turn continuations accumulated correctly ([#44](https://github.com/WordPress/ai-provider-for-anthropic/pull/44)).

## [1.0.4] - 2026-08-17
### Changed
- Bumped WordPress tested-up-to version 7.1 [#35](https://github.com/WordPress/ai-provider-for-anthropic/pull/35).

### Fixed
- Corrected model metadata for Claude Opus 4.7 and later, including Claude 5 models, so unsupported sampling parameters are no longer advertised during automatic model selection [#25](https://github.com/WordPress/ai-provider-for-anthropic/pull/25).
- Normalized empty tool-call arguments as JSON objects, preventing Anthropic API errors when replaying tool calls that accept no arguments [#23](https://github.com/WordPress/ai-provider-for-anthropic/pull/23).

## [1.0.3] - 2026-05-13

- Add a provider logo to the metadata if the client version > 1.3.0 ([#18](https://github.com/WordPress/ai-provider-for-anthropic/pull/18)).

## [1.0.2] - 2026-03-04

- Add plugin directory assets by @shaunandrews in https://github.com/WordPress/ai-provider-for-anthropic/pull/10
- Add 'connector' tag to readme.txt by @jeffpaul in https://github.com/WordPress/ai-provider-for-anthropic/pull/12
- Add provider description by @felixarntz in https://github.com/WordPress/ai-provider-for-anthropic/pull/13

## [1.0.1] - 2026-02-23

- Initial release of the plugin
- Support for Claude text generation models
- Function calling support
- Extended thinking support

## [1.0.0] - 2026-02-11

- Initial release of the Composer package

[Unreleased]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.6...HEAD
[1.0.6]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.5...1.0.6
[1.0.5]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.4...1.0.5
[1.0.4]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.3...1.0.4
[1.0.3]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/WordPress/ai-provider-for-anthropic/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/WordPress/ai-provider-for-anthropic/tree/1.0.0