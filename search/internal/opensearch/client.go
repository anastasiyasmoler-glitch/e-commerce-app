package opensearch

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
	"time"
)

const productsIndex = "products"

type Client struct {
	baseURL    string
	httpClient *http.Client
}

func NewClient(baseURL string) *Client {
	return &Client{
		baseURL: strings.TrimRight(strings.TrimSpace(baseURL), "/"),
		httpClient: &http.Client{
			Timeout: 10 * time.Second,
		},
	}
}

// Refresh forces a refresh of the products and categories indices so that
// recently indexed documents become searchable immediately.
func (c *Client) Refresh(ctx context.Context) error {
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.baseURL+"/_refresh", nil)
	if err != nil {
		return err
	}

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer closeResponseBody(resp.Body)

	if resp.StatusCode < http.StatusOK || resp.StatusCode >= http.StatusMultipleChoices {
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("refresh indices: status %d: %s", resp.StatusCode, strings.TrimSpace(string(body)))
	}

	return nil
}

func (c *Client) Ready(ctx context.Context) error {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, c.baseURL+"/_cluster/health?wait_for_status=yellow&timeout=5s", nil)
	if err != nil {
		return err
	}

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer closeResponseBody(resp.Body)

	if resp.StatusCode < http.StatusOK || resp.StatusCode >= http.StatusMultipleChoices {
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("cluster health: status %d: %s", resp.StatusCode, strings.TrimSpace(string(body)))
	}

	var payload struct {
		Status string `json:"status"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&payload); err != nil {
		return err
	}

	switch payload.Status {
	case "green", "yellow":
		return nil
	default:
		return fmt.Errorf("cluster status %q", payload.Status)
	}
}

func (c *Client) SearchIndex(ctx context.Context, body []byte) ([]byte, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.baseURL+"/"+productsIndex+"/_search", bytes.NewReader(body))
	if err != nil {
		return nil, err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return nil, err
	}
	defer closeResponseBody(resp.Body)

	raw, err := io.ReadAll(io.LimitReader(resp.Body, 8<<20))
	if err != nil {
		return nil, err
	}

	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("search: status %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}

	return raw, nil
}

func (c *Client) EnsureProductsIndex(ctx context.Context) error {
	head, err := http.NewRequestWithContext(ctx, http.MethodHead, c.baseURL+"/"+productsIndex, nil)
	if err != nil {
		return err
	}

	headResp, err := c.httpClient.Do(head)
	if err != nil {
		return err
	}
	closeResponseBody(headResp.Body)

	if headResp.StatusCode == http.StatusOK {
		return c.ensureProductsMapping(ctx)
	}

	if headResp.StatusCode != http.StatusNotFound {
		return fmt.Errorf("index head: status %d", headResp.StatusCode)
	}

	req, err := http.NewRequestWithContext(ctx, http.MethodPut, c.baseURL+"/"+productsIndex, strings.NewReader(productsIndexMapping))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer closeResponseBody(resp.Body)

	if resp.StatusCode != http.StatusOK && resp.StatusCode != http.StatusCreated {
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("create index: status %d: %s", resp.StatusCode, strings.TrimSpace(string(body)))
	}

	return c.ensureProductsMapping(ctx)
}

func (c *Client) ensureProductsMapping(ctx context.Context) error {
	const patch = `{
  "properties": {
    "catalog_version": { "type": "long" },
    "deleted": { "type": "boolean" }
  }
}`

	req, err := http.NewRequestWithContext(ctx, http.MethodPut, c.baseURL+"/"+productsIndex+"/_mapping", strings.NewReader(patch))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return err
	}
	defer closeResponseBody(resp.Body)

	if resp.StatusCode != http.StatusOK && resp.StatusCode != http.StatusCreated {
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return fmt.Errorf("patch products mapping: status %d: %s", resp.StatusCode, strings.TrimSpace(string(body)))
	}

	return nil
}

const productsIndexMapping = `{
  "settings": {
    "index": {
      "number_of_shards": 1,
      "number_of_replicas": 0
    }
  },
  "mappings": {
    "dynamic_templates": [
      {
        "attribute_facets": {
          "path_match": "attributes.*",
          "mapping": {
            "type": "keyword"
          }
        }
      }
    ],
    "properties": {
      "id": { "type": "keyword" },
      "store_id": { "type": "keyword" },
      "category_id": { "type": "keyword" },
      "name": { "type": "text" },
      "slug": { "type": "keyword" },
      "sku": { "type": "keyword" },
      "description": { "type": "text" },
      "price": { "type": "integer" },
      "attributes": { "type": "object" },
      "image": { "type": "keyword" },
      "available": { "type": "boolean" },
      "catalog_version": { "type": "long" },
      "deleted": { "type": "boolean" }
    }
  }
}`
