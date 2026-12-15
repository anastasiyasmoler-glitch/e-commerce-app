package opensearch

import "context"

// BootstrapIndices ensures products and categories indices exist with expected mappings.
// If the products index already exists, EnsureProductsIndex applies a best-effort PUT
// _mapping patch (catalog_version, deleted) so deploys pick up additive field changes
// without a manual reindex. Breaking mapping changes still require a new index name.
func BootstrapIndices(ctx context.Context, client *Client) error {
	if err := client.EnsureProductsIndex(ctx); err != nil {
		return err
	}

	return client.EnsureCategoriesIndex(ctx)
}
