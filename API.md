# API

Supported public surface for `studeo/content`.

## Table of Contents

<!-- generated:contents -->
- [Namespace](#namespace)
- [Models](#models)
- [Relationships](#relationships)
- [Tables](#tables)
- [Enums](#enums)
- [Contracts and extension points](#contracts-and-extension-points)
- [Queries and Actions](#queries-and-actions)
  - [Queries (`Studeo\Content\Queries\`)](#queries-studeocontentqueries)
  - [Actions (`Studeo\Content\Actions\`)](#actions-studeocontentactions)
- [Blueprints, views, and support](#blueprints-views-and-support)
- [Data transfer objects, rules, events, and exceptions](#data-transfer-objects-rules-events-and-exceptions)
  - [Input and output DTOs (`Studeo\Content\Data\`)](#input-and-output-dtos-studeocontentdata)
  - [Validation rules (`Studeo\Content\Rules\`)](#validation-rules-studeocontentrules)
  - [Post-commit domain events (`Studeo\Content\Events\`)](#post-commit-domain-events-studeocontentevents)
  - [Domain exceptions (`Studeo\Content\Exceptions\`)](#domain-exceptions-studeocontentexceptions)
- [Opt-in HTTP JSON API](#opt-in-http-json-api)
- [Installation and companion packages](#installation-and-companion-packages)
<!-- /generated:contents -->

## Namespace

The package namespace is `Studeo\Content\` rooted at the package directory, bootstrapped by `Studeo\Content\ContentServiceProvider`. Models are grouped under `Studeo\Content\Models\`.

## Models

- `Document` — polymorphically owned by a consumer model (`documentable`), scoped by editorial `state` (`published` or `draft`).
- `Section` — ordered band or region within a document (`key`, `position`, editorial metadata, `variant`, `is_visible`).
- `Article` — ordered layout region or repeatable item within a section (`key`, `position`, `layout`, `variant`, editorial metadata, `is_visible`).
- `Block` — ordered placement record within an article and `slot`, exclusively owning one typed child.
- `TextBlock` — core typed textual content (`title`, `content`, `format`).
- `ListBlock` — core typed list header/footer metadata (`title`, `intro`, `outro`, `variant`).
- `ListItem` — ordered, optionally nestable item within a list block (`parent_id`, `position`, `label`, `body`, `url`, `icon`).
- `ImageBlock` — core typed image reference and editorial metadata (`media_ref`, `media_preset`, `title`, `alt_text`, `caption`, `link_url`, `focal_x`, `focal_y`, `frame`, `lightbox`).
- `CtaBlock` — core typed call-to-action link or button (`label`, `url`, `target`, `variant`, `icon`).
- `EmbedBlock` — optional host-governed dynamic widget or media embed (`provider`, `reference`, `params`).

*(Optional publish-time revision snapshot support is deferred as a future enhancement.)*

## Relationships

```text
Document hasMany Sections
Section belongsTo Document
Section hasMany Articles
Article belongsTo Section
Article hasMany Blocks
Block belongsTo Article
Block hasOne typed child (TextBlock | ListBlock | ImageBlock | CtaBlock | EmbedBlock | custom registered block)
ListBlock hasMany ListItems
ListItem belongsTo ListBlock
ListItem belongsTo parent (nullable ListItem)
```

## Tables

```text
content_documents          (unique: documentable_type, documentable_id, state)
content_sections
content_articles
content_blocks
content_text_blocks
content_list_blocks
content_list_items
content_image_blocks
content_cta_blocks
content_embed_blocks       (optional, host-governed embed block)
```

Table prefix and per-table overrides resolve through `Support\Tables`.

## Enums

- `Studeo\Content\Enums\DocumentState` (`published`, `draft`)
- `Studeo\Content\Enums\TextFormat` (`plain`, `markdown`, `html`)
- `Studeo\Content\Enums\CtaTarget` (`_self`, `_blank`)
- `Studeo\Content\Enums\ContentAbility` — canonical package-owned ability enum:
  - Document lifecycle: `content.document.view_draft`, `content.document.create`, `content.document.publish`, `content.document.discard_draft`, `content.document.delete`, `content.document.sync_blueprint`
  - Sections: `content.section.create`, `content.section.update`, `content.section.reorder`, `content.section.delete`
  - Articles: `content.article.create`, `content.article.update`, `content.article.reorder`, `content.article.delete`
  - Blocks and media: `content.block.create`, `content.block.update`, `content.block.reorder`, `content.block.delete`, `content.media.upload`

## Contracts and extension points

- `ContentMediaResolver` — resolves opaque `media_ref` and optional `media_preset` into `ResolvedMediaData`, reports per-preset upload requirements (`requirements(?string $preset = null): ?MediaRequirementsData`), and handles reference-checked post-commit asset deletion (bound via `bindIf` to `StudeoImagesMediaResolver` backed by `studeo/images`).
- `ContentTextRenderer` — renders `TextBlock` formats (`plain`, `markdown`, `html`) into safe output.
- `ContentSanitizer` — filters authored `html` fragments against a strict tag, attribute, and URI-scheme allowlist.
- `BlockTypeDefinition` and `BlockTypeRegistry` — registers core and consumer-supplied typed block definitions without altering `content_blocks` or core typed tables.
- `EmbedResolver` — optional host-owned contract validating and resolving allowlisted `EmbedBlock` providers for host widgets, forms, maps, or external embeds (default `NullEmbedResolver` fails closed).
- `ContentAuthorizer` and `ContentAuthorizationContext` — host-bound authorization contract checking `ContentAbility` permissions before mutations or draft reads (default `DenyAllContentAuthorizer` fails closed).
- `ContentActorResolver` — resolves request actor scalar identifiers when optional endpoints or bridges are enabled (default `DefaultContentActorResolver`).
- `BlueprintLoader` — loads `DocumentBlueprint` instances from external definitions (`PhpBlueprintLoader`, `JsonBlueprintLoader`, `YamlBlueprintLoader`).

## Queries and Actions

### Queries (`Studeo\Content\Queries\`)

- `GetPublishedDocumentViewQuery` — reads `published` `DocumentView` (excludes hidden nodes, utilizes cache).
- `GetDraftDocumentViewQuery` — reads `draft` `DocumentView` after enforcing `ContentAbility::DocumentViewDraft`.
- `GetDocumentViewByIdQuery` — loads `DocumentView` by document ID (enforces `ContentAbility::DocumentViewDraft` for drafts).

### Actions (`Studeo\Content\Actions\`)

- Document lifecycle & sync: `CreateDocumentAction`, `DeleteDocumentAction`, `StartDraftAction`, `PromoteDraftAction`, `DiscardDraftAction`, `SyncDocumentBlueprintAction`
- Sections: `CreateSectionAction`, `UpdateSectionAction`, `ReorderSectionsAction`, `DeleteSectionAction`
- Articles: `CreateArticleAction`, `StampRepeatableArticleAction`, `UpdateArticleAction`, `ReorderArticlesAction`, `DeleteArticleAction`
- Blocks: `CreateBlockAction`, `UpdateBlockAction`, `ReorderBlocksAction`, `DeleteBlockAction`
- List items: `CreateListItemAction`, `UpdateListItemAction`, `ReorderListItemsAction`, `DeleteListItemAction`
- Media: `UploadContentMediaAction`

## Blueprints, views, and support

- `Studeo\Content\DocumentView` — immutable single-query read projection wrapping `DocumentData`, supporting ordered traversal, visible-only filtering, slot partitioning (`blocksInSlot`), and parent-scoped key lookup (`section`, `article`, `block`, `has`).
- `Studeo\Content\DocumentBlueprint` and `Studeo\Content\Services\BlueprintRegistry` — declarative template structure and registry supporting fluent PHP (`DocumentBlueprint::make()`), normalized arrays (`DocumentBlueprint::fromArray()` / `toArray()`), `restrictFieldsToDeclared()`, element-level `editableFields()`, lazy registration, and idempotent synchronization.
- `Studeo\Content\Support\ContentCapabilities` — explicit policy descriptor (`locked()`, `repeatableArticles()`, `freeform()`) governing content editing, visibility toggling (`canToggleVisibility`), structural mutations, and allowlists.
- `Studeo\Content\Services\BlueprintFieldPolicyResolver` and `Studeo\Content\Services\BlueprintFieldGuard` — resolves effective editable field allowlists (combining host `blueprints.editable_fields` config overrides with blueprint `editableFields()` / `restrictFieldsToDeclared()`) and enforces field-level mutation guards (`CapabilityViolationException::disallowedField()`).
- `Studeo\Content\Support\InputData`, `Studeo\Content\Support\OutputData`, `Studeo\Content\Support\PublicAction`, `Studeo\Content\Support\Tables`, `Studeo\Content\Support\Keys`, `Studeo\Content\Support\SafeUrls`, `Studeo\Content\Support\FrontendCatalogue` — foundation primitives for DTO separation, actorless system actions, configurable tables, parent-scoped keys, safe URL checks, and frontend discovery.

## Data transfer objects, rules, events, and exceptions

### Input and output DTOs (`Studeo\Content\Data\`)

- Inputs (`InputData`): `CreateDocumentInput`, `StartDraftInput`, `PromoteDraftInput`, `DiscardDraftInput`, `SyncDocumentBlueprintInput`, `CreateSectionInput`, `UpdateSectionInput`, `ReorderSectionsInput`, `CreateArticleInput`, `StampRepeatableArticleInput`, `UpdateArticleInput`, `ReorderArticlesInput`, `CreateBlockInput`, `UpdateBlockInput`, `ReorderBlocksInput`, `CreateListItemInput`, `UpdateListItemInput`, `ReorderListItemsInput`, `UploadContentMediaInput`.
- Outputs (`OutputData`): `DocumentData`, `SectionData`, `ArticleData`, `BlockData`, `TextBlockData`, `ListBlockData`, `ListItemData`, `ImageBlockData`, `CtaBlockData`, `EmbedBlockData`, `ResolvedMediaData`, `StoredMediaData`, `MediaRequirementsData`, `ContentCapabilitiesData`, `BlueprintSyncResultData`.

### Validation rules (`Studeo\Content\Rules\`)

- `ContentKeyRule`, `ContentTypeKeyRule`, `DotPathRule`, `FocalCoordinateRule`, `SafeUrlRule`, `SlotNameRule`.

### Post-commit domain events (`Studeo\Content\Events\`)

- `DocumentCreated`, `DocumentDeleted`, `DraftStarted`, `DocumentPublished`, `DraftDiscarded`, `DocumentBlueprintSynced`, `SectionCreated`, `SectionUpdated`, `SectionsReordered`, `SectionDeleted`, `ArticleCreated`, `RepeatableArticleStamped`, `ArticleUpdated`, `ArticlesReordered`, `ArticleDeleted`, `BlockCreated`, `BlockUpdated`, `BlocksReordered`, `BlockDeleted`, `ListItemCreated`, `ListItemUpdated`, `ListItemsReordered`, `ListItemDeleted`, `ContentMediaUploaded`.

### Domain exceptions (`Studeo\Content\Exceptions\`)

- `ContentException` (abstract `DomainException` base) and concrete subclasses: `CapabilityViolationException`, `ContentMediaException`, `ContentNotFoundException`, `DuplicateKeyException`, `InvalidBlueprintException`, `InvalidEmbedException`, `InvalidHierarchyException`, `StateConflictException`, `UnsupportedBlockTypeException`.

## Opt-in HTTP JSON API

- Routes are disabled by default (`content.routes.enabled = false`) and may be permanently suppressed by calling `Content::ignoreRoutes()` (`Studeo\Content\Content::ignoreRoutes()`) during provider registration.
- `Studeo\Content\Http\DefaultContentActorResolver`, `Studeo\Content\Http\ActorContext`, and `Studeo\Content\Http\ContentExceptionResponder` handle scalar actor resolution, per-request actor context isolation, and consistent JSON error mapping (`401`, `403`, `404`, `409`, `422`).
- Public endpoints: `GET documents/published`, `GET documents/{document}` (published documents only without auth).
- Protected endpoints (requiring resolved actor + `ContentAuthorizer`): `GET documents/draft`, `POST documents`, `DELETE documents/{document}`, `POST documents/draft/start`, `POST documents/draft/promote`, `POST documents/draft/discard`, `POST documents/{document}/blueprint-sync`, section/article/block/list-item CRUD + reorder + `articles/stamp`, and multipart `POST media`.

## Installation and companion packages

- Console command `content:install` (`Studeo\Content\Console\InstallContentCommand`) publishes configuration and migrations non-destructively (`--frontend=` supporting `livewire`, `inertia`, or `none`, plus `--force` for config overwrite).
- Publish tags: `content-config` (`config/content.php`) and `content-migrations` (`database/migrations`).
- Consumer boundary: Host models and domain packages attach strictly through `Document`'s polymorphic `documentable` relationship using opaque scalar IDs, morph aliases, and explicit editorial `state` (`published` or `draft`). Consumer classes are never imported by `studeo/content`.
- Companion packages: Site management (`studeo/cms`) and mutually-exclusive visual editors (`livewire` -> `studeo/content-livewire` via `content-livewire:install`; `inertia` -> `studeo/content-inertia-vue` via `content-inertia-vue:install`) remain separate packages outside `studeo/content`.
