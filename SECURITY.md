# Security

Please report suspected vulnerabilities privately to the package maintainer. Do not disclose credentials, private user data, or an exploitable proof of concept in a public issue.

Content does not authenticate users or select an authorization guard. Consuming applications must authenticate callers and provide authorization through the documented contracts.

## Trust boundaries and authorization

- **Fail-closed host contracts**: Authorization enters explicitly through `ContentAuthorizer`, defaulting to fail-closed denial until the host application registers its own implementation, while actor resolution delegates to `ContentActorResolver` without importing host user models.
- **Scalar consumer and actor boundary**: Consumer records attach solely through polymorphic `documentable_type` morph aliases and opaque scalar `documentable_id` identifiers, never importing host user or consumer Eloquent models or declaring foreign keys to host tables.
- **Opt-in HTTP surface**: HTTP endpoints remain disabled by default and may be permanently suppressed via `Content::ignoreRoutes()`.

## Input validation, URI safety, and sanitization

- **Safe URI validation**: `Support\SafeUrls` accepts only explicit safe schemes (`https`, `http`, `mailto`, `tel`), single-leading-slash relative paths, and `#` fragments while rejecting `javascript:`, `data:`, `vbscript:`, protocol-relative `//` URLs, backslashes, and control characters.
- **Key and dot-path hygiene**: `Support\Keys` restricts section, article, block, and slot identifiers to lowercase ASCII alphanumeric segments with `-` or `_`, eliminating path ambiguity and cross-database collation divergence.
- **Server-side Markdown and HTML sanitization**: Plain text escapes markup, Markdown renders through `ContentTextRenderer`, and authored HTML passes through `ContentSanitizer` stripping scripts, inline event handlers, arbitrary inline styles, and unsafe URI schemes.
- **Fail-closed embeds**: `EmbedBlock` remains disabled by default, rejects raw HTML or script payloads, and delegates provider validation and rendering exclusively to host-registered `EmbedResolver` implementations.

## Data integrity and media lifecycle

- **Transactional dual-database integrity**: Multi-write mutations, list-item hierarchy validation, and `draft` to `published` promotion execute inside native database transactions with portable table and constraint names via `Support\Tables`.
- **Reference-safe media cleanup**: Media deletions execute post-commit only after confirming across both `published` and `draft` states that no remaining `ImageBlock` references the asset.
