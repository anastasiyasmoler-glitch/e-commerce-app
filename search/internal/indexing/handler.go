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
	DeleteProduct(ctx context.Context, productID string) error
	PatchProductAvailability(ctx context.Context, productID string, available bool) error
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
			return h.products.DeleteProduct(ctx, id)
		}
		doc, err := productDocumentFromPayload(payload, true)
		if err != nil {
			return err
		}
		return h.products.UpsertProduct(ctx, doc)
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
			return h.products.DeleteProduct(ctx, id)
		}
		doc, err := productDocumentFromPayload(payload, false)
		if err != nil {
			return err
		}
		return h.products.UpsertProductCatalog(ctx, doc)
	case "product.unpublished":
		id, err := productIDFromDeletePayload(payload)
		if err != nil {
			return err
		}
		return h.products.DeleteProduct(ctx, id)
	case "product.deleted":
		id, err := productIDFromDeletePayload(payload)
		if err != nil {
			return err
		}
		return h.products.DeleteProduct(ctx, id)
	case "stock.changed":
		id, available, err := availabilityFromStockPayload(payload)
		if err != nil {
			return err
		}
		return h.products.PatchProductAvailability(ctx, id, available)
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

func productDocumentFromPayload(payload []byte, includeAvailability bool) (opensearch.ProductDocument, error) {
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

	slug, _ := optionalString(raw, "slug")
	sku, _ := optionalString(raw, "sku")
	image, _ := optionalString(raw, "image")
	description, _ := optionalString(raw, "description")

	doc := opensearch.ProductDocument{
		ID:          id,
		StoreID:     storeID,
		CategoryID:  optionalStringID(raw, "category_id"),
		Name:        name,
		Slug:        slug,
		SKU:         sku,
		Image:       image,
		Description: description,
		Price:       optionalInt(raw, "price"),
	}

	if includeAvailability {
		available, known := productAvailabilityFromPayload(raw)
		if known {
			doc.Available = available
		} else {
			doc.Available = true
		}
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

func productAvailabilityFromPayload(raw map[string]json.RawMessage) (bool, bool) {
	if inStock, ok := raw["in_stock"]; ok && len(inStock) > 0 && string(inStock) != "null" {
		var parsed bool
		if err := json.Unmarshal(inStock, &parsed); err == nil {
			return parsed, true
		}
	}
	quantity := optionalInt(raw, "quantity")
	reserved := optionalInt(raw, "reserved")
	if quantity > 0 || reserved > 0 {
		return quantity-reserved > 0, true
	}

	return false, false
}

func productIDFromDeletePayload(payload []byte) (string, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return "", fmt.Errorf("decode delete payload: %w", err)
	}

	return requiredStringID(raw, "id")
}

func availabilityFromStockPayload(payload []byte) (string, bool, error) {
	var raw map[string]json.RawMessage
	if err := json.Unmarshal(payload, &raw); err != nil {
		return "", false, fmt.Errorf("decode stock payload: %w", err)
	}

	productID, err := requiredStringID(raw, "product_id")
	if err != nil {
		return "", false, err
	}

	quantity := optionalInt(raw, "quantity")
	reserved := optionalInt(raw, "reserved")
	available := quantity-reserved > 0

	return productID, available, nil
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
