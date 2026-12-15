package search

import (
	"context"
	"encoding/json"
	"fmt"
	"log/slog"
	"strings"

	"github.com/anastasiyasmoler-glitch/e-commerce-app/search/internal/opensearch"
)

type CategoryNameLookup interface {
	CategoryNames(ctx context.Context, ids []string) (map[string]string, error)
}

type OpenSearchEngine struct {
	Client             *opensearch.Client
	Categories         CategoryNameLookup
	FacetAttributeKeys []string
	FuzzySearch        bool
}

func (e *OpenSearchEngine) Search(ctx context.Context, params Params) (Result, error) {
	body, empty, err := buildSearchBody(params, e.FacetAttributeKeys, e.FuzzySearch)
	if err != nil {
		return Result{}, err
	}
	if empty {
		return emptyResult(params), nil
	}

	raw, err := e.Client.SearchIndex(ctx, body)
	if err != nil {
		return Result{}, err
	}

	return parseSearchResponse(ctx, raw, params, e.FacetAttributeKeys, e.Categories)
}

const maxResultWindow = 10000

func emptyResult(params Params) Result {
	return Result{
		Query: params.Query,
		Items: []Item{},
		Facets: Facets{
			Attributes: map[string][]FacetValue{},
		},
		Pagination: Pagination{
			Page:       params.Page,
			PerPage:    params.PerPage,
			Total:      0,
			TotalPages: 0,
		},
	}
}

func buildSearchBody(p Params, facetAttributeKeys []string, fuzzySearch bool) ([]byte, bool, error) {
	from := (p.Page - 1) * p.PerPage
	if from >= maxResultWindow {
		return nil, true, nil
	}

	if from+p.PerPage > maxResultWindow {
		return nil, true, nil
	}

	must, err := buildTextMust(p.Query, fuzzySearch)
	if err != nil {
		return nil, false, err
	}

	baseFilters := catalogVisibilityFilters(p.StoreID)
	postFilters := userFilters(p, userFilterOptions{})

	boolQuery := map[string]interface{}{
		"must": must,
	}
	if len(baseFilters) > 0 {
		boolQuery["filter"] = baseFilters
	}

	payload := map[string]interface{}{
		"from": from,
		"size": p.PerPage,
		"query": map[string]interface{}{
			"bool": boolQuery,
		},
		"sort": buildSort(p.Sort),
		"aggs": buildFacetAggs(p, facetAttributeKeys, fuzzySearch),
	}

	if len(postFilters) > 0 {
		payload["post_filter"] = map[string]interface{}{
			"bool": map[string]interface{}{
				"filter": postFilters,
			},
		}
	}

	body, err := json.Marshal(payload)

	return body, false, err
}

func catalogVisibilityFilters(storeID string) []map[string]interface{} {
	filters := []map[string]interface{}{
		{
			"bool": map[string]interface{}{
				"must_not": map[string]interface{}{
					"term": map[string]interface{}{"deleted": true},
				},
			},
		},
	}
	if storeID != "" {
		filters = append(filters, map[string]interface{}{
			"term": map[string]interface{}{"store_id": storeID},
		})
	}

	return filters
}

type userFilterOptions struct {
	skipCategory  bool
	skipAttribute string
	skipAvailable bool
	skipPrice     bool
}

func userFilters(p Params, opts userFilterOptions) []map[string]interface{} {
	filters := []map[string]interface{}{}
	if !opts.skipCategory && len(p.CategoryIDs) > 0 {
		filters = append(filters, map[string]interface{}{
			"terms": map[string]interface{}{"category_id": p.CategoryIDs},
		})
	}
	if !opts.skipAvailable && p.Available != nil {
		filters = append(filters, map[string]interface{}{
			"term": map[string]interface{}{"available": *p.Available},
		})
	}
	if !opts.skipPrice && (p.PriceMin != nil || p.PriceMax != nil) {
		rangeFilter := map[string]interface{}{}
		if p.PriceMin != nil {
			rangeFilter["gte"] = *p.PriceMin
		}
		if p.PriceMax != nil {
			rangeFilter["lte"] = *p.PriceMax
		}
		filters = append(filters, map[string]interface{}{
			"range": map[string]interface{}{"price": rangeFilter},
		})
	}
	for code, value := range p.Attributes {
		if opts.skipAttribute != "" && code == opts.skipAttribute {
			continue
		}
		filters = append(filters, map[string]interface{}{
			"term": map[string]interface{}{
				fmt.Sprintf("attributes.%s", code): value,
			},
		})
	}

	return filters
}

func buildTextMust(query string, fuzzySearch bool) (interface{}, error) {
	if strings.TrimSpace(query) == "" {
		return map[string]interface{}{"match_all": map[string]interface{}{}}, nil
	}

	multiMatch := map[string]interface{}{
		"query":  query,
		"fields": []string{"name^2", "description"},
	}
	if fuzzySearch {
		multiMatch["fuzziness"] = "AUTO"
	}

	return map[string]interface{}{
		"multi_match": multiMatch,
	}, nil
}

func buildSort(sort Sort) []map[string]interface{} {
	out := []map[string]interface{}{}
	switch sort {
	case SortPriceAsc:
		out = append(out, map[string]interface{}{"price": map[string]string{"order": "asc"}})
	case SortPriceDesc:
		out = append(out, map[string]interface{}{"price": map[string]string{"order": "desc"}})
	default:
		out = append(out, map[string]interface{}{"_score": map[string]string{"order": "desc"}})
	}

	out = append(out, map[string]interface{}{"id": map[string]string{"order": "asc"}})

	return out
}

func facetAgg(name string, p Params, facetAttributeKeys []string, fuzzySearch bool, opts userFilterOptions) map[string]interface{} {
	must, _ := buildTextMust(p.Query, fuzzySearch)
	filters := catalogVisibilityFilters(p.StoreID)
	filters = append(filters, userFilters(p, opts)...)

	return map[string]interface{}{
		"filter": map[string]interface{}{
			"bool": map[string]interface{}{
				"must":   must,
				"filter": filters,
			},
		},
		"aggs": map[string]interface{}{
			name: termsOrRangeAgg(name, facetAttributeKeys),
		},
	}
}

func termsOrRangeAgg(name string, facetAttributeKeys []string) map[string]interface{} {
	if name == "price" {
		return map[string]interface{}{
			"range": map[string]interface{}{
				"field": "price",
				"ranges": []map[string]interface{}{
					{"key": "0-5000", "from": 0, "to": 5001},
					{"key": "5001-10000", "from": 5001, "to": 10001},
					{"key": "10001-50000", "from": 10001, "to": 50001},
					{"key": "50001+", "from": 50001},
				},
			},
		}
	}

	field := name
	for _, key := range facetAttributeKeys {
		if name == "attr_"+key {
			field = fmt.Sprintf("attributes.%s", key)
			break
		}
	}

	return map[string]interface{}{
		"terms": map[string]interface{}{
			"field": field,
			"size":  50,
		},
	}
}

func buildFacetAggs(p Params, facetAttributeKeys []string, fuzzySearch bool) map[string]interface{} {
	aggs := map[string]interface{}{
		"category_id": facetAgg("category_id", p, facetAttributeKeys, fuzzySearch, userFilterOptions{skipCategory: true}),
		"available":   facetAgg("available", p, facetAttributeKeys, fuzzySearch, userFilterOptions{skipAvailable: true}),
		"price":       facetAgg("price", p, facetAttributeKeys, fuzzySearch, userFilterOptions{skipPrice: true}),
	}

	for _, key := range facetAttributeKeys {
		aggs["attr_"+key] = facetAgg("attr_"+key, p, facetAttributeKeys, fuzzySearch, userFilterOptions{skipAttribute: key})
	}

	return aggs
}

func parseSearchResponse(ctx context.Context, raw []byte, params Params, facetAttributeKeys []string, categories CategoryNameLookup) (Result, error) {
	var decoded struct {
		Hits struct {
			Total struct {
				Value int `json:"value"`
			} `json:"total"`
			Hits []struct {
				Source map[string]interface{} `json:"_source"`
			} `json:"hits"`
		} `json:"hits"`
		Aggregations map[string]json.RawMessage `json:"aggregations"`
	}

	if err := json.Unmarshal(raw, &decoded); err != nil {
		return Result{}, err
	}

	items := make([]Item, 0, len(decoded.Hits.Hits))
	for _, hit := range decoded.Hits.Hits {
		items = append(items, mapHit(hit.Source))
	}

	total := decoded.Hits.Total.Value
	totalPages := 0
	if params.PerPage > 0 {
		totalPages = (total + params.PerPage - 1) / params.PerPage
	}
	if params.Page > totalPages && totalPages > 0 {
		items = []Item{}
	}

	result := Result{
		Query: params.Query,
		Items: items,
		Facets: Facets{
			Attributes: map[string][]FacetValue{},
		},
		Pagination: Pagination{
			Page:       params.Page,
			PerPage:    params.PerPage,
			Total:      total,
			TotalPages: totalPages,
		},
	}

	if agg, ok := decoded.Aggregations["category_id"]; ok {
		result.Facets.CategoryID = parseFilteredAggBuckets(agg, "category_id", false)
		if categories != nil && len(result.Facets.CategoryID) > 0 {
			ids := make([]string, 0, len(result.Facets.CategoryID))
			for _, facet := range result.Facets.CategoryID {
				ids = append(ids, facet.Value)
			}
			names, err := categories.CategoryNames(ctx, ids)
			if err != nil {
				slog.Warn("category name lookup failed", "err", err)
			} else {
				for i := range result.Facets.CategoryID {
					if label := names[result.Facets.CategoryID[i].Value]; label != "" {
						result.Facets.CategoryID[i].Label = label
					}
				}
			}
		}
	}
	if agg, ok := decoded.Aggregations["available"]; ok {
		result.Facets.Available = parseFilteredAggBuckets(agg, "available", false)
	}
	if agg, ok := decoded.Aggregations["price"]; ok {
		result.Facets.Price = parseFilteredAggBuckets(agg, "price", true)
	}
	for _, key := range facetAttributeKeys {
		aggName := "attr_" + key
		if agg, ok := decoded.Aggregations[aggName]; ok {
			result.Facets.Attributes[key] = parseFilteredAggBuckets(agg, aggName, false)
		}
	}

	return result, nil
}

func parseFilteredAggBuckets(raw json.RawMessage, inner string, rangeBuckets bool) []FacetValue {
	var envelope map[string]json.RawMessage
	if err := json.Unmarshal(raw, &envelope); err != nil {
		return nil
	}

	innerRaw, ok := envelope[inner]
	if !ok {
		if rangeBuckets {
			return parseRangeBuckets(raw)
		}

		return parseTermsBuckets(raw)
	}

	if rangeBuckets {
		return parseRangeBuckets(innerRaw)
	}

	return parseTermsBuckets(innerRaw)
}

func mapHit(source map[string]interface{}) Item {
	item := Item{
		Attributes: map[string]string{},
	}
	if v, ok := source["id"]; ok {
		item.ID = fmt.Sprint(v)
	}
	if v, ok := source["store_id"]; ok {
		item.StoreID = fmt.Sprint(v)
	}
	if v, ok := source["category_id"]; ok {
		item.CategoryID = fmt.Sprint(v)
	}
	if v, ok := source["name"].(string); ok {
		item.Name = v
	}
	if v, ok := source["slug"].(string); ok {
		item.Slug = v
	}
	if v, ok := source["sku"].(string); ok {
		item.SKU = v
	}
	if v, ok := source["description"].(string); ok {
		item.Description = v
	}
	if v, ok := source["image"].(string); ok {
		item.Image = v
	}
	if v, ok := source["price"]; ok {
		switch typed := v.(type) {
		case float64:
			item.Price = int(typed)
		case int:
			item.Price = typed
		}
	}
	if v, ok := source["available"].(bool); ok {
		item.Available = v
	}
	if attrs, ok := source["attributes"].(map[string]interface{}); ok {
		for key, value := range attrs {
			item.Attributes[key] = fmt.Sprint(value)
		}
	}

	return item
}

func parseTermsBuckets(raw json.RawMessage) []FacetValue {
	var decoded struct {
		Buckets []struct {
			Key      interface{} `json:"key"`
			DocCount int         `json:"doc_count"`
		} `json:"buckets"`
	}
	if err := json.Unmarshal(raw, &decoded); err != nil {
		return nil
	}

	out := make([]FacetValue, 0, len(decoded.Buckets))
	for _, bucket := range decoded.Buckets {
		out = append(out, FacetValue{
			Value: fmt.Sprint(bucket.Key),
			Count: bucket.DocCount,
		})
	}

	return out
}

func parseRangeBuckets(raw json.RawMessage) []FacetValue {
	var decoded struct {
		Buckets []struct {
			Key      string `json:"key"`
			DocCount int    `json:"doc_count"`
		} `json:"buckets"`
	}
	if err := json.Unmarshal(raw, &decoded); err != nil {
		return nil
	}

	out := make([]FacetValue, 0, len(decoded.Buckets))
	for _, bucket := range decoded.Buckets {
		out = append(out, FacetValue{
			Value: bucket.Key,
			Count: bucket.DocCount,
		})
	}

	return out
}
