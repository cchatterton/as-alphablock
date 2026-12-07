AlphaBlock v3.4.3 combines Header Tag/Class support with rendered editor previews.

- Respect span and p selections, H1–H6, legacy numeric heading levels and optional sanitized header classes.
- Render actual Card/List results in the editor using the shared query path.
- Cover the preview with translucent diagonal grey stripes; inert content prevents links and controls from acting while clicks can select the block.
- Show editor-only messages for invalid JSON, missing Card selections and empty results.
- Retain the published ACF fields, saved keys, title guidance, query behaviour and frontend layouts. Explicit debug now also dumps executed preview query arguments.

Version 3.4.2 was already published from another update, so this release uses 3.4.3 rather than replacing an existing tag.

For a file-by-file upgrade from published 3.4.2, replace `alphablock/template.php` and `alphablock/block.json`. The full ZIP contains all seven deployment files. No ACF sync is needed when the published 3.4.2 schema is already installed. For older installations without Header Tag/Class controls, install the complete folder and sync the field group normally.

Validation: 371 disposable WordPress/SQLite assertions, including 38 complete supplied 3.2.1 frontend render comparisons and 76 missing/explicit Card comparisons against 3.3.5; 17 editor tests; PHP syntax, whitespace, JSON and package checks. Production ACF PRO, theme styling and preview click behaviour still need a staging smoke test. No live site is deployed by this release.
