# Design

Why `studeo/content` is shaped as it is. Observable behavior is in [SPEC.md](SPEC.md) and the supported conceptual surface is in [API.md](API.md).

## Purpose

`studeo/content` provides reusable, structured, presentation-agnostic content for fixed and semi-structured websites, composable blog posts, forum posts, and host-owned application pages. It supplies the content tree, typed blocks, layout hints, blueprints, and authoring contracts; consuming applications and domain packages supply ownership, routing, authorization, publication policy, and frontend rendering.

## Ecosystem boundaries

The package sits inside a three-layer separation:

- **`studeo/content` (headless core):** Owns the content hierarchy (`Document → Section → Article → Block`), typed block models and tables, slot placement, parent-scoped addressing keys, declarative blueprints and idempotent sync, single-query read projection (`DocumentView`), media/text/embed contracts, and authoring capability descriptors. It ships zero views, zero CSS, zero authentication, and zero routes enabled by default (an opt-in HTTP JSON API may be enabled via configuration and suppressed with `Content::ignoreRoutes()`).
- **Domain consumers (`studeo/cms`, `studeo/blog`, host modules):** Own consumer records (such as `CmsPage`, `CmsFragment`, or `BlogPost`), URL routing, navigation menus, SEO metadata (`studeo/seo`), slug redirects, access/role gating and unauthorized redirect destinations, publication schedules, and domain widgets (catalogs, schedules, forms).
- **Optional presentation and visual-editing packages (`studeo/content-livewire`, `studeo/content-inertia-vue`):** Built on `studeo/blade-ui` and `studeo/vue-ui` respectively, these separate packages provide mode-aware block renderers and inline/contextual visual editors shared by `studeo/cms-*`, `studeo/blog-*`, and host applications.

## Single template, dual mode

Replicating a frozen frontend layout into a separate backend administration form for every site is brittle and duplicates layout maintenance. `studeo/content` is designed so host sites author their frontend layout once using mode-aware content primitives:

- **Public mode:** Renders pure semantic markup with host styling and zero editor wrappers or administration assets.
- **Edit mode:** Renders the exact same template and layout while overlaying editing affordances driven by the document's authoring capabilities.

Because strict inline editing inside narrow grid cells, clipped containers, or collapsed accordions frequently breaks layout geometry, editing follows a **hybrid inline model**:

- Plain and short rich text edit directly in place with matching typography.
- Structured or layout-sensitive blocks (images, lists, accordions, calls to action, embeds) edit through a contextual popover or side drawer styled with isolated UI tokens while live-updating the rendered page underneath so editors see before-and-after results in context.

## Ownership boundary

`ContentDocument` (`Document`) is the sole polymorphic integration boundary (`documentable_type` morph alias + opaque scalar `documentable_id`), scoped by editorial `state` (`published` and `draft`):

```text
consumer model → ContentDocument (published | draft) → ContentSection → ContentArticle → ContentBlock
```

The package never imports consumer models or requires foreign keys to host tables. This single boundary supports:

- **Full editorial pages** (`CmsPage` in `studeo/cms`).
- **Hybrid embedded regions** (`CmsFragment` in `studeo/cms` for shared footers, global contact blocks, or editorial bands interleaved with dynamic host controllers such as course catalogs or news feeds).
- **Composable domain entries** (optional structured-layout mode for `BlogPost` in `studeo/blog` alongside Markdown).

## Content hierarchy and layout semantics

### Authoritative block sequence and slots

- A document contains ordered sections.
- A section contains ordered articles.
- An article contains ordered blocks.
- A block (`ContentBlock`) is an ordered placement record owning one exclusive typed child.

Placing `ContentBlock` as the unified ordering layer avoids splitting text, image, and list collections into separate sibling tables that cannot be interleaved cleanly. Each `ContentBlock` also carries a string `slot` (default `'default'`) so an `Article` can group multiple mixed blocks per column or bespoke template region (such as `'col_1'`, `'col_2'`, `'media'`, or `'overlay'`) without hardcoding a maximum column count.

### Parent-scoped keys

Sections, articles, and blocks carry an optional `key` scoped uniquely within their parent (`(document_id, key)`, `(section_id, key)`, `(article_id, key)`). Parent-scoped keys serve two purposes without causing global slug collisions across documents:

- Fixed-layout templates address individual blocks by stable dot paths (for example, `about-us.founder.photo`).
- Section keys double as stable HTML `#anchor` targets for multi-page dropdown links and single-page scroll navigation.

### No CSS in storage

Storing raw CSS or framework utility class maps in database columns couples content to a specific CSS framework and allows editorial data to break responsive grids. `Section`, `Article`, and `Block` store only opaque semantic presentation hints (`variant`, `layout`, `icon`, `frame`, focal coordinates, visibility). Host templates map those hints to their own design tokens, animations, SVG backdrops, dividers, or CSS Grid rules.

## Three authoring modes and blueprints

One content model and editor supports three authoring policies supplied via `ContentCapabilities`:

1. **Locked / slot-bound regions:** Fixed brochure bands and bespoke grids where editors update existing block content only and cannot add, reorder, or delete structural nodes.
2. **Repeatable-article sections:** Hero sliders, feature or service card grids, project portfolios, client logo grids, team bio directories, and heterogeneous accordions. Each repeated item is an `Article` inside a locked `Section`: editors cannot alter the section's layout or chrome, yet can add, reorder, or remove `Article` items stamped from a fixed article blueprint.
3. **Freeform / composable documents:** Structured blog posts and flexible landing pages where editors freely add, reorder, delete, and choose layouts across sections, articles, and blocks.

For fixed and repeatable-article websites, a declarative **`DocumentBlueprint`** defined alongside templates declares the expected sections, articles, slots, capability constraints, and starter blocks. To fit idiomatic Laravel workflows without forcing a single schema syntax, `DocumentBlueprint` exposes both an expressive **fluent PHP builder** (`DocumentBlueprint::make(...)`) and plain array hydration (`DocumentBlueprint::fromArray(...)`). Core ships thin PHP, JSON, and YAML (`symfony/yaml`) loader adapters interchangeably over the same normalized array schema. Idempotent blueprint sync materializes missing structure across environments without overwriting editor-modified content and reports retired keys rather than deleting existing data silently.

Locking structural mutations via `ContentCapabilities` (for example `canToggleVisibility: false` on fixed-frame nodes) and restricting editable fields via `DocumentBlueprint::restrictFieldsToDeclared()` or explicit `editableFields()` declarations keeps non-technical editors focused on intended content slots while still allowing host applications to override any section, article, block, or list-item field list in `content.blueprints.editable_fields`.

## Typed content and block registry

Each block type has distinct validation, sanitization, and media lifecycle rules, so every typed payload owns its own dedicated model and table rather than sharing a nullable JSON bucket on `content_blocks`:

- **Locked core typed blocks:**
  - **`TextBlock`:** Stores textual body, optional title, and explicit `format` (`plain`, `markdown`, or sanitized `html`). Supports structural inline formatting and semantic inline accent marks styled by the host theme rather than arbitrary inline styles.
  - **`ListBlock` and `ListItem`:** Models lists in normalized relational rows instead of unstructured JSON arrays. `ListBlock` carries optional `title`, `intro`, `outro`, and semantic `variant` (`bullet`, `numbered`, `key_value`, `accordion`, `cards`, or host-defined). `ListItem` carries `position`, optional self-referencing `parent_id` for nested items, and optional `label`, `body`, `url`, and `icon`. Heterogeneous accordions whose panels contain mixed blocks (headings, multiple links, CTAs, text) are modeled cleanly as repeatable `Article`s inside an accordion `Section`.
  - **`ImageBlock`:** Stores editorial metadata (`title`, `alt_text`, `caption`, `link_url`, `focal_x`, `focal_y`, `frame`, `lightbox`) separately from asset storage.
  - **`CtaBlock`:** Models explicit button or link actions (`label`, validated `url`, optional `target`, `variant`, `icon`) without burying button markup inside prose blocks.
- **Flexible, host-governed embed block (`EmbedBlock`):**
  - Models dynamic widgets (`provider`, optional `reference`, validated scalar `params`) such as maps, forms, videos, or host domain widgets without imposing rigid structural schema invariants in the package charter, because embedded widget shapes vary widely across website designs.
  - `studeo/content` enforces only the safety boundary: no raw untrusted HTML or script payloads. Which providers exist, what parameters they accept, and how they render stay governed by the host's `EmbedResolver`. On fixed or hybrid website templates, host views may also render domain widgets directly between `Section`s or `CmsFragment`s without needing `EmbedBlock`.
- **Extensible custom blocks (`BlockTypeRegistry`):** Allows domain packages (`studeo/blog`, host modules) to register additional typed blocks (such as code or quote blocks) backed by their own typed tables while reusing `ContentBlock` ordering, slots, and sync.

## Media

`ImageBlock` stores an opaque `media_ref` and optional `media_preset` rather than a hard-coded storage path or file library model. Technical metadata (URLs, `srcset`, MIME type, dimensions) and storage lifecycle enter through `ContentMediaResolver`, binding cleanly to `studeo/images` or any host media library. Replacements and deletions trigger cleanup hooks post-commit via `DB::afterCommit()`, verifying that no active `ImageBlock` in either `draft` or `published` still references an asset before deleting it.

## Read performance and sanitization

- **Single-query read graph (`DocumentView`):** Public and editorial reads load `Document → Sections → Articles → Blocks → typed children` (including `ListItem`s) in a single eager-loaded read model indexed by parent-scoped keys and cacheable per `(document_id, state)` with post-commit invalidation.
- **Server-side text safety:** Plain text escapes HTML, Markdown renders through a safe server-side pipeline (`ContentTextRenderer`), and HTML blocks pass through an allowlist sanitizer (`ContentSanitizer`) blocking scripts, event attributes, and unsafe URI schemes.

## Draft vs live lifecycle

`studeo/content` adopts **staged draft and published documents** per consumer record:

- **Per-state cardinality:** Each consuming entity may own up to one `published` `Document` and one `draft` `Document`, uniquely keyed by `(documentable_type, documentable_id, state)`.
- **Lazy drafts:** Drafts are materialized only when editing begins (cloning from `published` if one exists, or starting empty for an unpublished consumer) and removed upon publish or discard. Unedited pages carry only a `published` document.
- **Isolated preview and atomic promotion:** Public reads resolve `published` exclusively. Editors work against `draft` inside the real site layout to preview multi-section edits before release, then atomically promote `draft → published` inside a database transaction (or discard `draft` without disturbing `published`).
- **Why direct live edits were rejected:** Mutating a single live document directly exposes half-finished multi-section edits to live visitors mid-session and prevents true full-page before-and-after preview.
- **Deferred revision history:** Optional publish-time `DocumentRevision` snapshots (`content_revisions`) are intentionally deferred as a future enhancement and are not required in initial core migrations.

## Package architecture conventions

`studeo/content` follows the same architectural conventions established across the Studeo package family:

- **Headless root namespace:** Public code lives directly under `Studeo\Content\` at the package root with zero views, zero CSS, and zero routes enabled by default.
- **Direct queries and narrative workflows:** Domain mutations live in focused Action classes using native database transactions, and reads live in focused Query classes. Repositories and presentation layers are not introduced without an approved decision.
- **DTO, rule, event, and exception discipline:** Validated inputs cross via `Support\InputData` (`*Input`), read projections via `Support\OutputData` (`*Data`), format-only rules in `Rules\`, `final readonly` scalar/enum `Events\` post-commit via `DB::afterCommit()`, typed `ContentException` subclasses for domain violations, and `#[PublicAction]` for actorless system actions.
- **Portable database schema:** Table prefix and explicit table overrides flow through `Support\Tables` with portable index and constraint names across supported database engines.
- **Explicit integration and installation:** Authorization enters via `ContentAuthorizer` and `ContentAbility` (with scalar actor resolution through `ContentActorResolver`). `content:install` and `Support\FrontendCatalogue` guide host setup alongside `Content::ignoreRoutes()`, while optional visual packages (`studeo/content-livewire`, `studeo/content-inertia-vue`) stay separate packages.
