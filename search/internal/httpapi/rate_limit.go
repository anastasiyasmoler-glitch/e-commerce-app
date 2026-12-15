package httpapi

import (
	"net"
	"net/http"
	"os"
	"strconv"
	"strings"
	"sync"
	"time"
)

type ipRateLimiter struct {
	mu     sync.Mutex
	hits   map[string][]time.Time
	limit  int
	window time.Duration
}

func newIPRateLimiter(perMinute int) *ipRateLimiter {
	if perMinute < 1 {
		perMinute = 120
	}

	return &ipRateLimiter{
		hits:   make(map[string][]time.Time),
		limit:  perMinute,
		window: time.Minute,
	}
}

func searchRateLimitPerMinute() int {
	raw := strings.TrimSpace(os.Getenv("SEARCH_RATE_LIMIT_PER_MINUTE"))
	if raw == "" {
		return 120
	}

	n, err := strconv.Atoi(raw)
	if err != nil || n < 1 {
		return 120
	}

	return n
}

func clientIP(r *http.Request) string {
	if xff := strings.TrimSpace(r.Header.Get("X-Forwarded-For")); xff != "" {
		parts := strings.Split(xff, ",")

		return strings.TrimSpace(parts[0])
	}

	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}

	return host
}

func (l *ipRateLimiter) allow(ip string) bool {
	now := time.Now()
	cutoff := now.Add(-l.window)

	l.mu.Lock()
	defer l.mu.Unlock()

	stamps := l.hits[ip]
	filtered := stamps[:0]
	for _, t := range stamps {
		if t.After(cutoff) {
			filtered = append(filtered, t)
		}
	}

	if len(filtered) >= l.limit {
		l.hits[ip] = filtered

		return false
	}

	filtered = append(filtered, now)
	l.hits[ip] = filtered

	return true
}

func withSearchRateLimit(next http.Handler) http.Handler {
	limiter := newIPRateLimiter(searchRateLimitPerMinute())

	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method == http.MethodGet && r.URL.Path == "/search" {
			if !limiter.allow(clientIP(r)) {
				writeJSONError(w, http.StatusTooManyRequests, "too many requests")

				return
			}
		}

		next.ServeHTTP(w, r)
	})
}
