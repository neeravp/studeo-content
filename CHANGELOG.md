# Changelog

Breaking and notable changes per release, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). While the version is `0.x`, a minor release may break.

## [Unreleased]

## [0.2.0]

- Added `MediaRequirementsData` and `ContentMediaResolver::requirements(?string $preset = null): ?MediaRequirementsData` (breaking contract addition for custom `ContentMediaResolver` implementations; implemented by `StudeoImagesMediaResolver` via `StudeoImagesPresetRequirements` and returning `null` in `NullContentMediaResolver`).

## [0.1.0]

First release: headless, presentation-agnostic structured content core under `Studeo\Content\` (`Document -> Section -> Article -> Block`) with staged `published` and `draft` lifecycle, core typed blocks (`TextBlock`, `ListBlock`/`ListItem`, `ImageBlock`, `CtaBlock`), optional host-governed `EmbedBlock` and `BlockTypeRegistry`, `studeo/images` media resolver with cross-state post-commit reference cleanup, single-query `DocumentView` projection and caching, fluent PHP and array/YAML/JSON `DocumentBlueprint` synchronization with element-level `editableFields` enforcement, fail-closed authorization and sanitization contracts, opt-in JSON HTTP API (`Content::ignoreRoutes()`), `php artisan content:install`, `InputData`/`OutputData` DTOs, post-commit domain events, and dual PostgreSQL/MySQL support.
