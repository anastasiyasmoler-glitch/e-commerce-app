# Demo product photos (catalog seed)

- One JPEG per seeded **product** slug: `{slug}.jpg` (81 files, ~21 MB total in git).
- `ProductImageMap::pathForSlug()` and `SeedsCatalogDemo::seedProductImage()` skip upload when the file is missing.
- Regenerate shots only when adding SKUs; keep 1024×1024 baseline JPEG (`file *.jpg` should report `JPEG image data`). Do not bulk-recompress or rewrite existing files in drive-by commits.
- Optional later: track `*.jpg` here with **Git LFS** if clone size becomes a problem; plain git is intentional for this training repo.

Store slugs (`cozy-storage`, `nordic-home`, etc.) do not require images here.