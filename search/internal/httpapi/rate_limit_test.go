package httpapi

import (
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/stretchr/testify/require"
)

func TestClientIPFromXForwardedFor(t *testing.T) {
	req := httptest.NewRequest(http.MethodGet, "/search", nil)
	req.Header.Set("X-Forwarded-For", " 203.0.113.1 , 198.51.100.2")
	require.Equal(t, "203.0.113.1", clientIP(req))
}

func TestClientIPFromRemoteAddr(t *testing.T) {
	req := httptest.NewRequest(http.MethodGet, "/search", nil)
	req.RemoteAddr = "192.0.2.10:54321"
	require.Equal(t, "192.0.2.10", clientIP(req))
}

func TestSearchRateLimitPerMinuteEnv(t *testing.T) {
	t.Setenv("SEARCH_RATE_LIMIT_PER_MINUTE", "3")
	require.Equal(t, 3, searchRateLimitPerMinute())

	t.Setenv("SEARCH_RATE_LIMIT_PER_MINUTE", "0")
	require.Equal(t, 120, searchRateLimitPerMinute())

	t.Setenv("SEARCH_RATE_LIMIT_PER_MINUTE", "nope")
	require.Equal(t, 120, searchRateLimitPerMinute())
}

func TestIPRateLimiterBlocksAfterLimit(t *testing.T) {
	limiter := newIPRateLimiter(2)

	require.True(t, limiter.allow("1.2.3.4"))
	require.True(t, limiter.allow("1.2.3.4"))
	require.False(t, limiter.allow("1.2.3.4"))
	require.True(t, limiter.allow("9.9.9.9"))
}

func TestWithSearchRateLimitOnlySearchGET(t *testing.T) {
	t.Setenv("SEARCH_RATE_LIMIT_PER_MINUTE", "1")

	called := 0
	inner := http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		called++
		w.WriteHeader(http.StatusOK)
	})
	handler := withSearchRateLimit(inner)

	reqSearch := httptest.NewRequest(http.MethodGet, "/search?q=x", nil)
	reqSearch.RemoteAddr = "10.0.0.1:1"
	recSearch := httptest.NewRecorder()
	handler.ServeHTTP(recSearch, reqSearch)
	require.Equal(t, http.StatusOK, recSearch.Code)

	recBlocked := httptest.NewRecorder()
	handler.ServeHTTP(recBlocked, reqSearch)
	require.Equal(t, http.StatusTooManyRequests, recBlocked.Code)

	reqHealth := httptest.NewRequest(http.MethodGet, "/healthz", nil)
	reqHealth.RemoteAddr = "10.0.0.1:2"
	recHealth := httptest.NewRecorder()
	handler.ServeHTTP(recHealth, reqHealth)
	require.Equal(t, http.StatusOK, recHealth.Code)

	require.Equal(t, 2, called)
}
