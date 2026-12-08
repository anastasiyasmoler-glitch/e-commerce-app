package search

import (
	"context"
	"encoding/json"
	"errors"
	"testing"

	"github.com/stretchr/testify/require"
)

type stubCategoryLookup struct {
	names map[string]string
	err   error
}

func (s stubCategoryLookup) CategoryNames(context.Context, []string) (map[string]string, error) {
	return s.names, s.err
}

func TestBuildSearchBodyUsesPostFilterAndFacetFilters(t *testing.T) {
	available := true
	min := 100
	max := 5000
	body, empty, err := buildSearchBody(Params{
		Query:       "desk",
		CategoryIDs: []string{"9", "10"},
		Available:   &available,
		PriceMin:    &min,
		PriceMax:    &max,
		Attributes:  map[string]string{"color": "black"},
		Page:        1,
		PerPage:     20,
	}, []string{"color"}, true)
	require.NoError(t, err)
	require.False(t, empty)

	var decoded map[string]interface{}
	require.NoError(t, json.Unmarshal(body, &decoded))
	require.Contains(t, decoded, "post_filter")

	aggs, ok := decoded["aggs"].(map[string]interface{})
	require.True(t, ok)
	categoryAgg, ok := aggs["category_id"].(map[string]interface{})
	require.True(t, ok)
	require.Contains(t, categoryAgg, "filter")
}

func TestBuildSearchBodyReturnsEmptyBeyondResultWindow(t *testing.T) {
	_, empty, err := buildSearchBody(Params{Page: 600, PerPage: 20}, nil, false)
	require.NoError(t, err)
	require.True(t, empty)
}

func TestBuildSortPriceAscAppendsIDTiebreaker(t *testing.T) {
	sort := buildSort(SortPriceAsc)
	require.Len(t, sort, 2)
	require.Contains(t, sort[1], "id")
}

func TestParseSearchResponseClearsItemsWhenPageBeyondTotal(t *testing.T) {
	raw := []byte(`{
  "hits": {
    "total": { "value": 25 },
    "hits": [{ "_source": { "id": "p1", "name": "Chair" } }]
  }
}`)

	result, err := parseSearchResponse(
		context.Background(),
		raw,
		Params{Page: 5, PerPage: 10},
		nil,
		nil,
	)
	require.NoError(t, err)
	require.Empty(t, result.Items)
	require.Equal(t, 3, result.Pagination.TotalPages)
	require.Equal(t, 25, result.Pagination.Total)
}

func TestParseSearchResponseKeepsResultsWhenCategoryLookupFails(t *testing.T) {
	raw := []byte(`{
  "hits": {
    "total": { "value": 1 },
    "hits": [{ "_source": { "id": "p1", "name": "Chair" } }]
  },
  "aggregations": {
    "category_id": {
      "category_id": {
        "buckets": [{ "key": "9", "doc_count": 1 }]
      }
    }
  }
}`)

	result, err := parseSearchResponse(
		context.Background(),
		raw,
		Params{Page: 1, PerPage: 10},
		nil,
		stubCategoryLookup{err: errors.New("mget unavailable")},
	)
	require.NoError(t, err)
	require.Len(t, result.Items, 1)
	require.Equal(t, "p1", result.Items[0].ID)
	require.Len(t, result.Facets.CategoryID, 1)
	require.Empty(t, result.Facets.CategoryID[0].Label)
}
