# Contributing

Content is developed backend-first and remains headless and independent of host application models and frontend frameworks.

Before proposing a change, read [DESIGN.md](DESIGN.md) and [SPEC.md](SPEC.md). New behavior requires a focused failing test first; behavior-neutral refactors begin from a green suite.

Run the package checks with the Composer scripts:

```bash
composer test
composer lint
composer analyse
composer check
```

Changes must preserve the documented public contracts, explicit authorization boundary, scalar identity boundary, and package layering.
