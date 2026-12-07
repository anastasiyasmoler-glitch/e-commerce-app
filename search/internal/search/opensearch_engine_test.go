package search

import (
	"encoding/json"
	"testing"

	"github.com/stretchr/testify/require"
)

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
