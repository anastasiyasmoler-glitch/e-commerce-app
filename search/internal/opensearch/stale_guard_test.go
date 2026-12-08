package opensearch

import (
	"context"
	"net/http"
	"net/http/httptest"
	"sync/atomic"
	"testing"

	"github.com/stretchr/testify/require"
)

func TestUpsertProductSkipsWhenCatalogVersionIsStale(t *testing.T) {
	var puts atomic.Int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.Method == http.MethodGet && r.URL.Path == "/products/_doc/p1":
			w.Header().Set("Content-Type", "application/json")
			_, _ = w.Write([]byte(`{"found":true,"_source":{"id":"p1","catalog_version":20}}`))
		case r.Method == http.MethodPut:
			puts.Add(1)
			w.WriteHeader(http.StatusCreated)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	err := client.UpsertProduct(context.Background(), ProductDocument{
		ID:             "p1",
		Name:           "Older event",
		CatalogVersion: 10,
	})
	require.NoError(t, err)
	require.Equal(t, int32(0), puts.Load())
}

func TestUpsertProductWritesWhenCatalogVersionIsNewer(t *testing.T) {
	var puts atomic.Int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.Method == http.MethodGet && r.URL.Path == "/products/_doc/p1":
			w.Header().Set("Content-Type", "application/json")
			_, _ = w.Write([]byte(`{"found":true,"_source":{"id":"p1","catalog_version":5}}`))
		case r.Method == http.MethodPut:
			puts.Add(1)
			w.WriteHeader(http.StatusCreated)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	err := client.UpsertProduct(context.Background(), ProductDocument{
		ID:             "p1",
		Name:           "Newer event",
		CatalogVersion: 12,
	})
	require.NoError(t, err)
	require.Equal(t, int32(1), puts.Load())
}

func TestUpsertProductWithoutCatalogVersionSkipsStaleCheck(t *testing.T) {
	var gets atomic.Int32
	var puts atomic.Int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.Method {
		case http.MethodGet:
			gets.Add(1)
			http.NotFound(w, r)
		case http.MethodPut:
			puts.Add(1)
			w.WriteHeader(http.StatusCreated)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	err := client.UpsertProduct(context.Background(), ProductDocument{
		ID:   "p1",
		Name: "No version",
	})
	require.NoError(t, err)
	require.Equal(t, int32(0), gets.Load())
	require.Equal(t, int32(1), puts.Load())
}

func TestUpsertProductWritesWhenProductMissing(t *testing.T) {
	var puts atomic.Int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.Method == http.MethodGet && r.URL.Path == "/products/_doc/p1":
			w.WriteHeader(http.StatusNotFound)
		case r.Method == http.MethodPut:
			puts.Add(1)
			w.WriteHeader(http.StatusCreated)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	err := client.UpsertProduct(context.Background(), ProductDocument{
		ID:             "p1",
		Name:           "Create",
		CatalogVersion: 3,
	})
	require.NoError(t, err)
	require.Equal(t, int32(1), puts.Load())
}

func TestUpsertProductPropagatesGetProductError(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method == http.MethodGet {
			w.WriteHeader(http.StatusInternalServerError)
			return
		}
		http.NotFound(w, r)
	}))
	defer srv.Close()

	client := NewClient(srv.URL)
	err := client.UpsertProduct(context.Background(), ProductDocument{
		ID:             "p1",
		Name:           "Broken read",
		CatalogVersion: 1,
	})
	require.Error(t, err)
	require.Contains(t, err.Error(), "get product")
}
