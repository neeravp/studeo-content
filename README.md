# Studeo Content

Reusable, presentation-agnostic structured content for websites, blogs, forums, and other Laravel modules.

## Table of Contents

<!-- generated:contents -->
- [Conceptual model](#conceptual-model)
- [Ecosystem split](#ecosystem-split)
- [Installation](#installation)
- [Optional HTTP JSON API](#optional-http-json-api)
- [Documentation](#documentation)
- [Status](#status)
- [License](#license)
<!-- /generated:contents -->

## Conceptual model

```text
Consumer model (CmsPage, CmsFragment, BlogPost, …)
    └── ContentDocument (published | draft)
          └── ContentSection
                └── ContentArticle
                      └── ContentBlock (slot + position)
                            ├── TextBlock
                            ├── ListBlock
                            │     └── ListItem (optional nesting)
                            ├── ImageBlock
                            ├── CtaBlock
                            ├── EmbedBlock (optional, host-governed)
                            └── Custom registered blocks
```

The PHP model names are concise because the `Studeo\Content` namespace supplies the `Content` context. Database tables use the `content_*` prefix (configurable through `Support\Tables`) for clear ownership.

## Ecosystem split

- **`studeo/content` (headless core):** Owns staged `published` and `draft` documents, the content tree, core typed block models and tables (`TextBlock`, `ListBlock`/`ListItem`, `ImageBlock`, `CtaBlock`), optional host-governed `EmbedBlock` and `BlockTypeRegistry`, slot placement, parent-scoped keys, fluent PHP + array/YAML/JSON `DocumentBlueprint` sync, single-query read projection (`DocumentView`), and media/text/embed/authorization contracts. Zero views, CSS, or authentication; optional HTTP JSON routes are disabled by default.
- **Domain consumers:** `studeo/cms` (pages, shared fragments, SEO, redirects, role-gated access policies), `studeo/blog` (optional structured-layout posts), and host application modules attach via `ContentDocument`.
- **Visual rendering and inline editing:** Optional frontend packages (`studeo/content-livewire` and `studeo/content-inertia-vue`) render host-authored templates in dual public/edit mode without duplicating website layouts.

## Installation

Install the package with Composer and run the interactive or flag-driven setup command:

```bash
composer require studeo/content
php artisan content:install --frontend=livewire
```

Supported `--frontend` values:

- `livewire` — configures integration with `studeo/content-livewire` (`php artisan content-livewire:install`).
- `inertia` — configures integration with `studeo/content-inertia-vue` (`php artisan content-inertia-vue:install`).
- `none` — configures headless core usage without a frontend companion package.

Pass `--force` to overwrite an existing `config/content.php`. You may also publish assets selectively via `php artisan vendor:publish` using tags `content-config` and `content-migrations`.

## Optional HTTP JSON API

HTTP JSON endpoints are disabled by default (`content.routes.enabled = false`). Host applications that want the built-in JSON endpoints can enable them in `config/content.php` (`routes.enabled => true`), customize `routes.prefix` and `routes.middleware`, and bind `Studeo\Content\Contracts\ContentAuthorizer` and `Studeo\Content\Contracts\ContentActorResolver`.

To guarantee routes stay disabled regardless of configuration (for example in host modules or companion frontend packages), call `Content::ignoreRoutes()` during a service provider's `register()` method.

## Documentation

- [DESIGN.md](DESIGN.md) — principles, architectural boundaries, authoring modes, and locked lifecycle decisions.
- [SPEC.md](SPEC.md) — observable behavior for documents, sections, articles, blocks, typed payloads, blueprints, draft/published promotion, installation, and opt-in HTTP API.
- [API.md](API.md) — models, relationships, tables, contracts, queries, actions, DTOs, events, exceptions, blueprints, and extension points.

## Status

Published for the maintainer's own use and offered as-is under the MIT license. The version line is `0.x`: a minor release may break, so pin a minor constraint in `composer.json`. Issues and pull requests may go unanswered; forks are welcome. Security reports go through the private reporting route in [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
