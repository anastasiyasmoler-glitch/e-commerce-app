package opensearch

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
)

type ProductDocument struct {
	ID          string         `json:"id"`
	StoreID     string         `json:"store_id"`
	CategoryID  string         `json:"category_id"`
	Name        string         `json:"name"`
	Slug        string         `json:"slug"`
	SKU         string         `json:"sku,omitempty"`
	Description string         `json:"description,omitempty"` // indexed for full-text search
	Price       int            `json:"price"`
	Attributes  map[string]any `json:"attributes,omitempty"`
	Image       string         `json:"image,omitempty"`
	Available   bool           `json:"available"`
}

func (c *Client) UpsertProduct(ctx context.Context, doc ProductDocument) error {
	if doc.ID == "" {
		return fmt.Errorf("product id is required")
	}

	body, err := json.Marshal(doc)
	if err != nil {
		return err
	}

	url := fmt.Sprintf("%s/%s/_doc/%s", c.baseURL, productsIndex, doc.ID)
	req, err := http.NewRequestWithContext(ctx, http.MethodPut, url, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK && resp.StatusCode != http.StatusCreated {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("upsert product: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	return nil
}

// UpsertProductCatalog updates catalog fields without overwriting search availability (stock.changed owns it).
func (c *Client) UpsertProductCatalog(ctx context.Context, doc ProductDocument) error {
	if doc.ID == "" {
		return fmt.Errorf("product id is required")
	}

	payload := map[string]any{
		"doc": map[string]any{
			"id":          doc.ID,
			"store_id":    doc.StoreID,
			"category_id": doc.CategoryID,
			"name":        doc.Name,
			"slug":        doc.Slug,
			"sku":         doc.SKU,
			"description": doc.Description,
			"price":       doc.Price,
			"attributes":  doc.Attributes,
			"image":       doc.Image,
		},
		"doc_as_upsert": true,
	}

	body, err := json.Marshal(payload)
	if err != nil {
		return err
	}

	url := fmt.Sprintf("%s/%s/_update/%s", c.baseURL, productsIndex, doc.ID)
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK && resp.StatusCode != http.StatusCreated {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("upsert product catalog: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	return nil
}

func (c *Client) PatchProductAvailability(ctx context.Context, productID string, available bool) error {
	if productID == "" {
		return fmt.Errorf("product id is required")
	}

	body, err := json.Marshal(map[string]map[string]bool{
		"doc": {"available": available},
	})
	if err != nil {
		return err
	}

	url := fmt.Sprintf("%s/%s/_update/%s", c.baseURL, productsIndex, productID)
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode == http.StatusNotFound {
		return nil
	}

	if resp.StatusCode != http.StatusOK {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("patch availability: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	return nil
}

func (c *Client) GetProduct(ctx context.Context, productID string) (ProductDocument, error) {
	if productID == "" {
		return ProductDocument{}, fmt.Errorf("product id is required")
	}

	url := fmt.Sprintf("%s/%s/_doc/%s", c.baseURL, productsIndex, productID)
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, url, nil)
	if err != nil {
		return ProductDocument{}, err
	}

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return ProductDocument{}, err
	}
	defer resp.Body.Close()

	if resp.StatusCode == http.StatusNotFound {
		return ProductDocument{}, fmt.Errorf("product not found")
	}

	if resp.StatusCode != http.StatusOK {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return ProductDocument{}, fmt.Errorf("get product: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	var payload struct {
		Found  bool            `json:"found"`
		Source ProductDocument `json:"_source"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&payload); err != nil {
		return ProductDocument{}, err
	}
	if !payload.Found {
		return ProductDocument{}, fmt.Errorf("product not found")
	}

	return payload.Source, nil
}

func (c *Client) DeleteProduct(ctx context.Context, productID string) error {
	if productID == "" {
		return fmt.Errorf("product id is required")
	}

	url := fmt.Sprintf("%s/%s/_doc/%s", c.baseURL, productsIndex, productID)
	req, err := http.NewRequestWithContext(ctx, http.MethodDelete, url, nil)
	if err != nil {
		return err
	}

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode == http.StatusNotFound {
		return nil
	}

	if resp.StatusCode != http.StatusOK {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("delete product: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	return nil
}
