package opensearch

import "context"

// BootstrapIndices ensures products and categories indices exist with expected mappings.
func BootstrapIndices(ctx context.Context, client *Client) error {
	if err := client.EnsureProductsIndex(ctx); err != nil {
		return err
	}

	return client.EnsureCategoriesIndex(ctx)
}
