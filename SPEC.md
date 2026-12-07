# Specification

Observable behavior of `studeo/content`. Conceptual public names are listed in [API.md](API.md); implementation structure is not itself a contract.

## Documents and read graph

A `Document` attaches to one consumer-owned record through a polymorphic `documentable` relationship using a host-configured morph alias and an opaque scalar `documentable_id`, scoped by editorial `state` (`published` or `draft`). At most one `published` and one `draft` `Document` may exist per `(documentable_type, documentable_id)` pair. The package does not require a foreign key to any consumer table.

A document contains zero or more ordered `Section` records. Reading a document through `DocumentView` returns an immutable read projection loading sections, articles, blocks, typed block payloads, and list items in ordered hierarchy, supporting both sequential traversal and dot-path lookup by parent-scoped `key` (`sectionKey`, `sectionKey.articleKey`, `sectionKey.articleKey.blockKey`). Document read caches are keyed per state and invalidate post-commit when owned content changes.

## Sections

Sections represent ordered horizontal bands or logical regions within a document ordered by `position`. A section may carry:

- An optional `key` unique within its parent `document_id` (serving as both a programmatic lookup address and a stable HTML `#anchor` identifier).
- Optional editorial metadata (`eyebrow`, `heading`, `subheading`, `icon`, opaque `variant` key) and a visibility flag (`is_visible`).
- Zero or more ordered `Article` records.

Depending on document or section capabilities, a section acts as a fixed structural region, a repeatable-article collection (locked section layout with addable, reorderable, removable `Article` items stamped from a blueprint), or a freeform region.

## Articles

Articles represent ordered layout regions, repeating cards, slides, profiles, or accordion panels within a section, ordered by `position`. An article may carry:

- An optional `key` unique within its parent `section_id`.
- An opaque semantic `layout` key (such as single-column, multi-column, or split layout), optional opaque `variant` key, optional `eyebrow`, `heading`, `subheading`, `icon`, and visibility flag (`is_visible`).
- Zero or more ordered `Block` placement records.

## Blocks and slots

Articles contain an ordered collection of `Block` placement records partitioned by string `slot` (default `'default'`) and ordered by `position` within `(article_id, slot)`. Each block may carry an optional `key` unique within its parent `article_id`.

- Every `Block` holds an exclusive one-to-one ownership reference to one typed child record; a typed child cannot belong to multiple blocks simultaneously.
- Reordering operations update block `slot` and `position` atomically inside a database transaction across mixed typed children.
- Deleting a section, article, or block cascades cleanly to owned descendants and invokes reference-checked post-commit cleanup hooks for detached media references.

## Typed blocks

Core required typed blocks are `TextBlock`, `ListBlock` (with `ListItem`), `ImageBlock`, and `CtaBlock`. `EmbedBlock` is an optional, host-governed typed block, and `BlockTypeRegistry` supports additional registered block types.

### Text

`TextBlock` stores an optional `title`, textual `content`, and `format` (`plain`, `markdown`, or `html`):

- `plain` content escapes markup characters on render.
- `markdown` content renders through a safe server-side Markdown pipeline (`ContentTextRenderer`).
- `html` content passes through an allowlist sanitizer (`ContentSanitizer`) permitting safe structural and inline semantics (headings, paragraphs, emphasis, strong, superscript, subscript, safe `https`/`http`/`mailto`/`tel`/relative links, and semantic accent marks) while stripping scripts, inline event attributes, arbitrary inline styles, and unsafe URI schemes.

### Lists

`ListBlock` carries an optional `title`, optional `intro` text, optional `outro` text, an opaque semantic `variant` (`bullet`, `numbered`, `key_value`, `accordion`, `cards`, or host-defined), and an ordered collection of `ListItem` records.

Each `ListItem` stores `position`, an optional self-referencing `parent_id` belonging to the same `ListBlock` (supporting nested items), and optional `label`, `body`, `url` (validated for safe URI schemes), and `icon`. Items cannot reference parents outside their own `ListBlock` or form cycles.

### Images

`ImageBlock` stores an optional opaque `media_ref` string (nullable for unpopulated blueprint starter slots) and optional `media_preset` resolved through `ContentMediaResolver` into `ResolvedMediaData`, keeping technical file metadata separate from editorial fields: optional `title`, `alt_text`, optional `caption`, optional `link_url`, optional `focal_x` and `focal_y` focal percentage coordinates (`0.00`–`100.00`), optional opaque `frame` preset, and a `lightbox` boolean. `ContentMediaResolver::requirements(?string $preset = null)` returns `MediaRequirementsData` (`max_bytes` and accepted MIME types) for the resolved preset, or `null` when the preset is unknown or unavailable.

Replacing a `media_ref` or deleting an `ImageBlock` dispatches media cleanup notification post-commit via `DB::afterCommit()` only after ensuring the transaction committed and verifying that no remaining `ImageBlock` in either `draft` or `published` still references the asset.

### Calls to action

`CtaBlock` stores `label`, validated `url` (allowing safe relative paths, `https`, `http`, `mailto`, and `tel` schemes), optional `target`, optional opaque `variant`, and optional `icon`.

### Embeds (optional, host-governed)

When enabled, `EmbedBlock` stores an allowlisted `provider` key, optional scalar `reference`, and host-validated scalar `params`, resolved exclusively by a host-registered `EmbedResolver`. Raw untrusted HTML, inline scripts, or arbitrary `<iframe>` markup are rejected; all provider schemas, widget parameters, and rendering behaviors remain host-governed.

### Custom registered types

Consumers and companion packages may register additional typed block definitions through `BlockTypeRegistry`, each backed by its own typed model, validation, and storage while participating identically in `Block` ordering, slots, and serialization.

## Blueprints and sync

A `DocumentBlueprint` declaratively describes fixed sections, fixed articles, repeatable-article templates, slots, block defaults, field editability rules (`restrictFieldsToDeclared()`, element `editableFields()`), and `ContentCapabilities` for a document. Blueprints may be constructed through either an expressive fluent PHP builder (`DocumentBlueprint::make()`) or plain normalized arrays (`DocumentBlueprint::fromArray()`), allowing host applications to author blueprints in PHP, YAML, or JSON through thin built-in loaders.

Host applications can override resolved editable field allowlists for any blueprint node or list item via `content.blueprints.editable_fields`. Effective editable field precedence resolves from host config override, to explicit element `editableFields()`, to `restrictFieldsToDeclared()`, to unrestricted (`null`).

Executing blueprint synchronization is idempotent and runs transactionally:

- Missing sections, articles, slots, and starter blocks are created with their declared keys and positions against the target state (`published`, or an active `draft` when reconciled).
- Existing editor-modified content in matching keyed blocks is preserved untouched.
- Previously synced keys no longer present in the blueprint are reported for review rather than destructively deleted.

## Draft vs live lifecycle

- Public `DocumentView` reads return only the `published` `Document` and never expose `draft` edits.
- Starting an edit session lazily initializes a `draft` `Document` (cloning the `published` tree with fresh section, article, block, and typed-child records while preserving shared `media_ref` values, or creating an empty `draft` when no `published` document exists).
- Promoting `draft` to `published` executes atomically inside a native database transaction, replacing the live tree and removing or retiring the completed `draft` while preserving any media still referenced by the newly published document.
- Discarding a `draft` removes only the staged `draft` tree inside a database transaction without altering `published`, triggering post-commit media cleanup only for `media_ref` values no longer referenced by `published`.
- Optional publish-time revision snapshots are deferred and not part of initial core behavior.

## Contracts, DTOs, events, and integration behavior

- All structural mutations (creating, reordering, or deleting sections, articles, or blocks, or changing layouts) respect consumer-supplied `ContentCapabilities` (including `canToggleVisibility`) and explicit `ContentAuthorizer` checks (`ContentAbility`). Mutating actions also enforce resolved blueprint editable-field allowlists via `BlueprintFieldGuard` and raise `CapabilityViolationException::disallowedField()` when a disallowed field is supplied.
- Write inputs use `InputData` (`*Input`), read projections use `OutputData` (`*Data` with recursive `snake_case` `toArray()`), format-only validation rules live in `Rules\`, domain violations raise typed `ContentException` subclasses, and actorless system actions carry `#[PublicAction]`.
- Multi-write operations execute inside native database transactions and dispatch `final readonly` scalar/enum domain events via `DB::afterCommit()`, suppressing dispatch on transaction rollbacks or no-op updates.
- Table names respect configurable prefixes and overrides via `Support\Tables` with portable constraint names across database engines.
- The package does not authenticate actors, resolve host models, assign roles, or render HTML. Consumers supply actor identity (optionally via `ContentActorResolver`), authorization decisions, access-control redirects, SEO metadata, and frontend rendering.

## Configuration

<!-- generated:config-keys -->
| Config Key | Type | Default |
| --- | --- | --- |
| `table_prefix` | `string` | `'content_'` |
| `tables.documents` | `string` | `'documents'` |
| `tables.sections` | `string` | `'sections'` |
| `tables.articles` | `string` | `'articles'` |
| `tables.blocks` | `string` | `'blocks'` |
| `tables.text_blocks` | `string` | `'text_blocks'` |
| `tables.list_blocks` | `string` | `'list_blocks'` |
| `tables.list_items` | `string` | `'list_items'` |
| `tables.image_blocks` | `string` | `'image_blocks'` |
| `tables.cta_blocks` | `string` | `'cta_blocks'` |
| `tables.embed_blocks` | `string` | `'embed_blocks'` |
| `cache.enabled` | `bool` | `true` |
| `cache.store` | `null` | `null` |
| `cache.prefix` | `string` | `'studeo_content:'` |
| `cache.ttl` | `int` | `3600` |
| `media.default_preset` | `string` | `'image'` |
| `media.uploads_enabled` | `bool` | `true` |
| `lists.max_depth` | `int` | `5` |
| `embeds.enabled` | `bool` | `false` |
| `blueprints.editable_fields` | `array` | `[]` |
| `routes.enabled` | `bool` | `false` |
| `routes.prefix` | `string` | `'api/content'` |
| `routes.middleware` | `array` | `['api']` |
<!-- /generated:config-keys -->

## Opt-in HTTP JSON API

- Routes register only when `content.routes.enabled` is `true` and `Content::ignoreRoutes()` has not been called before boot.
- Published reads (`GET documents/published` and `GET documents/{document}` when state is `published`) require no actor and force `include_hidden = false` on `documents/published` regardless of query parameters.
- All draft reads and mutations resolve the scalar actor via `ContentActorResolver`, reject missing actors with `401` (`error: 'unauthenticated'`), enforce `ContentAuthorizer` (defaulting fail-closed to `403` `error: 'forbidden'`) and `ContentCapabilities` (`403` `error: 'capability_violation'`), and isolate actor context per request.
- Domain exceptions map deterministically into JSON errors (`404` `not_found`, `409` `duplicate_key` / `state_conflict`, `422` for validation, hierarchy, blueprint, embed, unsupported block type, and media failures).
- Media uploads accept multipart file uploads only (`file`) and reject arbitrary local file path strings; text sanitization, safe URI rules, and embed allowlisting apply identically over HTTP.

## Installation command

- Running `php artisan content:install` publishes `config/content.php` and package migrations non-destructively while configuring frontend integration (`--frontend=livewire`, `--frontend=inertia`, or `--frontend=none`).
- Existing `config/content.php` files are preserved unless `--force` is passed, and already-published migrations (matched by filename or suffix) are never duplicated on repeated runs.
- When executed non-interactively with closed stdin and no `--frontend` option, the command exits non-zero without prompting, waiting, or writing files, and prints an example invocation (`php artisan content:install --frontend=livewire`). Unknown `--frontend` values fail cleanly listing valid options.
