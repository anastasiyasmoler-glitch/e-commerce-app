package opensearch

import (
	"context"
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/stretchr/testify/require"
)

func TestBootstrapIndicesEnsuresProductsAndCategories(t *testing.T) {
	var productsCreated bool
	var categoriesCreated bool
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.Method == http.MethodHead && r.URL.Path == "/products":
			http.NotFound(w, r)
		case r.Method == http.MethodPut && r.URL.Path == "/products":
			productsCreated = true
			w.WriteHeader(http.StatusCreated)
		case r.Method == http.MethodPut && r.URL.Path == "/products/_mapping":
			w.WriteHeader(http.StatusOK)
		case r.Method == http.MethodHead && r.URL.Path == "/categories":
			http.NotFound(w, r)
		case r.Method == http.MethodPut && r.URL.Path == "/categories":
			categoriesCreated = true
			w.WriteHeader(http.StatusCreated)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	require.NoError(t, BootstrapIndices(context.Background(), client))
	require.True(t, productsCreated)
	require.True(t, categoriesCreated)
}
