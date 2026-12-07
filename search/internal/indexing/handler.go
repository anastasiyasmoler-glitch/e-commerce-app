package indexing

import (
	"context"
	"encoding/json"
	"fmt"
	"log/slog"

	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/opensearch"
)

type ProductStore interface {
	UpsertProduct(ctx context.Context, doc opensearch.ProductDocument) error
	UpsertProductCatalog(ctx context.Context, doc opensearch.ProductDocument) error
	DeleteProduct(ctx context.Context, productID string, catalogVersion int64) error
	PatchProductAvailability(ctx context.Context, productID string, available bool, catalogVersion int64) error
}

type CategoryStore interface {
	UpsertCategory(ctx context.Context, doc opensearch.CategoryDocument) error
	DeleteCategory(ctx context.Context, categoryID string) error
}

type Handler struct {
	products   ProductStore
	categories CategoryStore
}

func NewHandler(products ProductStore, categories CategoryStore) *Handler {
	return &Handler{products: products, categories: categories}
}

func (h *Handler) Handle(ctx context.Context, topic string, payload []byte) error {
	switch topic {
	case "product.created", "product.published":
		var raw map[string]json.RawMessage
		if err := json.Unmarshal(payload, &raw); err != nil {
			return fmt.Errorf("decode product payload: %w", err)
		}
		if !productIsPublished(raw) {
			id, err := requiredStringID(raw, "id")
			if err != nil {
				return err
			}
			return h.products.DeleteProduct(ctx, id, catalogVersionFromPayload(raw))
		}
		doc, err := productDocumentFromPayload(payload)
		if err != nil {
			return err
		}
		return h.products.UpsertProductCatalog(ctx, doc)
	case "product.updated":
		var raw map[string]json.RawMessage
		if err := json.Unmarshal(payload, &raw); err != nil {
			return fmt.Errorf("decode product payload: %w", err)
		}
		if !productIsPublished(raw) {
			id, err := requiredStringID(raw, "id")
			if err != nil {
				return err
			}
			return h.products.DeleteProduct(ctx, id, catalogVersionFromPayload(raw))
		}
		doc, err := productDocumentFromPayload(payload)
		if err != nil {
			return err
		}
		return h.products.UpsertProductCatalog(ctx, doc)
	case "product.unpublished":
		id, version, err := productIDAndVersionFromDeletePayload(payload)
		if err != nil {
			return err
		}
		return h.products.DeleteProduct(ctx, id, version)
	case "product.deleted":
		id, version, err := productIDAndVersionFromDeletePayload(payload)
		if err != nil {
			return err
		}
		return h.products.DeleteProduct(ctx, id, version)
	case "stock.changed":
		id, available, version, err := availabilityFromStockPayload(payload)
		if err != nil {
			return err
		}
		return h.products.PatchProductAvailability(ctx, id, available, version)
	case "category.created", "category.updated":
		doc, err := categoryDocumentFromPayload(payload)
		if err != nil {
			return err
		}
		return h.categories.UpsertCategory(ctx, doc)
	case "category.deleted":
		id, err := categoryIDFromDeletePayload(payload)
		if err != nil {
			return err
		}
		return h.categories.DeleteCategory(ctx, id)
	default:
		slog.Debug("skip unhandled topic", "topic", topic)
		return nil
	}
}

func catalogVersionFromPayload(raw map[string]json.RawMessage) int64 {
	return int64(optionalInt(raw, "catalog_version"))
}

func productDocumentFromPayload(payload []byte) (opensearch.ProductDocument, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return opensearch.ProductDocument{}, fmt.Errorf("decode product payload: %w", err)
	}

	id, err := requiredStringID(raw, "id")
	if err != nil {
		return opensearch.ProductDocument{}, err
	}
	storeID, err := requiredStringID(raw, "store_id")
	if err != nil {
		return opensearch.ProductDocument{}, err
	}

	name, err := requiredString(raw, "name")
	if err != nil {
		return opensearch.ProductDocument{}, err
	}

	price, err := optionalPrice(raw, "price")
	if err != nil {
		return opensearch.ProductDocument{}, err
	}

	slug, _ := optionalString(raw, "slug")
	sku, _ := optionalString(raw, "sku")
	image, _ := optionalString(raw, "image")
	description, _ := optionalString(raw, "description")

	doc := opensearch.ProductDocument{
		ID:             id,
		StoreID:        storeID,
		CategoryID:     optionalStringID(raw, "category_id"),
		Name:           name,
		Slug:           slug,
		SKU:            sku,
		Image:          image,
		Description:    description,
		Price:          price,
		CatalogVersion: catalogVersionFromPayload(raw),
	}

	if attrs, ok := raw["attributes"]; ok && len(attrs) > 0 && string(attrs) != "null" {
		trimmed := string(attrs)
		if trimmed == "[]" {
			doc.Attributes = map[string]any{}
		} else {
			var decoded map[string]any
			if err := json.Unmarshal(attrs, &decoded); err != nil {
				return opensearch.ProductDocument{}, fmt.Errorf("decode attributes: %w", err)
			}
			doc.Attributes = decoded
		}
	}

	return doc, nil
}

func productIDFromDeletePayload(payload []byte) (string, error) {
	id, _, err := productIDAndVersionFromDeletePayload(payload)

	return id, err
}

func productIDAndVersionFromDeletePayload(payload []byte) (string, int64, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return "", 0, fmt.Errorf("decode delete payload: %w", err)
	}

	id, err := requiredStringID(raw, "id")
	if err != nil {
		return "", 0, err
	}

	return id, catalogVersionFromPayload(raw), nil
}

func availabilityFromStockPayload(payload []byte) (string, bool, int64, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return "", false, 0, fmt.Errorf("decode stock payload: %w", err)
	}

	productID, err := requiredStringID(raw, "product_id")
	if err != nil {
		return "", false, 0, err
	}

	quantity := optionalInt(raw, "quantity")
	reserved := optionalInt(raw, "reserved")
	available := quantity-reserved > 0

	return productID, available, catalogVersionFromPayload(raw), nil
}

func productIsPublished(raw map[string]json.RawMessage) bool {
	pub, ok := raw["is_published"]
	if !ok || len(pub) == 0 || string(pub) == "null" {
		return false
	}

	var published bool
	if err := json.Unmarshal(pub, &published); err != nil {
		return false
	}

	return published
}

func categoryDocumentFromPayload(payload []byte) (opensearch.CategoryDocument, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return opensearch.CategoryDocument{}, fmt.Errorf("decode category payload: %w", err)
	}

	id, err := requiredStringID(raw, "id")
	if err != nil {
		return opensearch.CategoryDocument{}, err
	}
	storeID, err := requiredStringID(raw, "store_id")
	if err != nil {
		return opensearch.CategoryDocument{}, err
	}
	name, err := requiredString(raw, "name")
	if err != nil {
		return opensearch.CategoryDocument{}, err
	}

	slug, _ := optionalString(raw, "slug")

	return opensearch.CategoryDocument{
		ID:       id,
		StoreID:  storeID,
		ParentID: optionalStringID(raw, "parent_id"),
		Name:     name,
		Slug:     slug,
	}, nil
}

func categoryIDFromDeletePayload(payload []byte) (string, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return "", fmt.Errorf("decode category delete payload: %w", err)
	}

	return requiredStringID(raw, "id")
}
