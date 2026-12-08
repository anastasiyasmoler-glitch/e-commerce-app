# Demo product photos (catalog seed)

- One JPEG per seeded **product** slug: `{slug}.jpg` (81 files).
- `ProductImageMap::pathForSlug()` and `SeedsCatalogDemo::seedProductImage()` skip upload when the file is missing.
- Regenerate shots only when adding SKUs; keep 1024×1024 baseline JPEG (`file *.jpg` should report `JPEG image data`).

Store slugs (`cozy-storage`, `nordic-home`, etc.) do not require images here.