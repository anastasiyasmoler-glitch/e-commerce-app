package httpapi

import (
	"crypto/subtle"
	"net/http"
	"os"
	"strings"
)

func withMetricsAuth(next http.Handler) http.Handler {
	required := strings.TrimSpace(os.Getenv("METRICS_BEARER_TOKEN"))

	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/metrics" {
			next.ServeHTTP(w, r)

			return
		}

		if required == "" {
			if isTrustedMetricsClient(r) {
				next.ServeHTTP(w, r)

				return
			}

			writeJSONError(w, http.StatusForbidden, "metrics disabled")

			return
		}

		auth := strings.TrimSpace(r.Header.Get("Authorization"))
		if !strings.HasPrefix(auth, "Bearer ") {
			writeJSONError(w, http.StatusUnauthorized, "unauthorized")

			return
		}

		token := strings.TrimPrefix(auth, "Bearer ")
		if subtle.ConstantTimeCompare([]byte(token), []byte(required)) != 1 {
			writeJSONError(w, http.StatusUnauthorized, "unauthorized")

			return
		}

		next.ServeHTTP(w, r)
	})
}

func isTrustedMetricsClient(r *http.Request) bool {
	ip := clientIP(r)

	return ip == "127.0.0.1" || ip == "::1" || ip == "localhost" || strings.HasPrefix(ip, "10.") ||
		strings.HasPrefix(ip, "172.") || strings.HasPrefix(ip, "192.168.")
}
