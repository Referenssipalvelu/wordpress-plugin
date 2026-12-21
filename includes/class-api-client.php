<?php
/**
 * API Client class for RefService References plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Api_Client
{
    /**
     * Option name for the registry of transient cache keys set by this class.
     */
    const CACHE_KEYS_OPTION = 'refservice_cache_keys';

    /**
     * Prefix of the long-lived copy of each successful response, served when
     * the API is rate limited, failing or unreachable.
     */
    const STALE_PREFIX = 'refservice_stale_';

    /**
     * Most fresh keys and error markers kept in the registry. Stale copies
     * have their own cap (STALE_KEYS_CAP), so neither class can push the
     * other out: many detail pages' stale copies never starve the fresh
     * cache, and a burst of failures never evicts the stale copies.
     */
    const CACHE_KEYS_CAP = 100;

    /**
     * Most stale copies kept in the registry.
     */
    const STALE_KEYS_CAP = 100;

    /**
     * Site-wide transient set after any 429, for the Retry-After time:
     * while it is set, visitor queries that miss the cache report busy
     * without asking the API.
     */
    const LIMITED_KEY = 'refservice_limited_until';

    /**
     * Longest cache lifetime of a searched list, in seconds.
     */
    const SEARCH_CACHE_TTL = 300;

    /**
     * Single instance
     */
    private static $instance = null;

    /**
     * API endpoint
     */
    private $endpoint;

    /**
     * API key
     */
    private $api_key;

    /**
     * Cache duration in minutes
     */
    private $cache_duration;

    /**
     * Whether the last request() returned a stale copy.
     */
    private $last_stale = false;

    /**
     * Get instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->endpoint = trailingslashit(get_option('refservice_api_endpoint', 'https://referenssipalvelu.fi/api/v1'));
        $this->api_key = get_option('refservice_api_key', '');
        $this->cache_duration = (int) get_option('refservice_cache_duration', 30);
    }

    /**
     * Make API request
     *
     * @param string   $endpoint Path under the API base, e.g. 'references'.
     * @param array    $params   Query parameters.
     * @param int|null $ttl        Fresh cache lifetime in seconds; null uses the cache duration option.
     * @param bool     $keep_stale Whether to keep a long-lived copy for outages.
     * @param bool     $visitor_query Whether visitor parameters caused this request:
     *                                a cache miss then spends the visitor budget.
     * @return array|WP_Error
     */
    private function request($endpoint, $params = array(), $ttl = null, $keep_stale = true, $visitor_query = false)
    {
        $this->last_stale = false;

        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', __('API key is not configured.', 'refservice-references'));
        }

        // Build URL
        $url = $this->endpoint . $endpoint;
        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        // Check cache (key includes the API key so switching keys never
        // serves data cached for a different key/company)
        $hash = md5($url . '|' . $this->api_key);
        $cache_key = 'refservice_' . $hash;
        $stale_key = self::STALE_PREFIX . $hash;
        $cached = get_transient($cache_key);
        if (false !== $cached) {
            // Negative cache hit: reconstruct the WP_Error without hitting the network
            if (is_array($cached) && !empty($cached['__refservice_error'])) {
                $error_data = '';
                if (isset($cached['status'])) {
                    $error_data = array(
                        'status' => $cached['status'],
                        'error' => isset($cached['error']) ? $cached['error'] : '',
                    );
                }
                $error = new WP_Error(
                    isset($cached['code']) ? $cached['code'] : 'api_error',
                    isset($cached['message']) ? $cached['message'] : __('API request failed.', 'refservice-references'),
                    $error_data
                );
                return !empty($cached['stale_ok']) ? $this->stale_or_error($stale_key, $error) : $error;
            }
            return $cached;
        }

        // A visitor query that misses the cache spends the site-wide budget.
        // Once it is spent, or while the API is rate limiting this site,
        // report busy without asking the API (a stale copy is served if one
        // exists). The limit is checked first so it spends no budget.
        if ($visitor_query && (false !== get_transient(self::LIMITED_KEY) || !RefService_Visitor_Budget::get_instance()->try_spend())) {
            return $this->stale_or_error(
                $stale_key,
                new WP_Error('refservice_busy', __('Filtering is busy right now, try again in a moment.', 'refservice-references'))
            );
        }

        // Only relax TLS verification and unsafe-URL rejection in local/dev
        // environments (e.g. an internal Docker network with self-signed certs
        // or service-name hosts). In production, certificates must be verified.
        $is_local = function_exists('wp_get_environment_type')
            && in_array(wp_get_environment_type(), array('local', 'development'), true);

        // Make request
        $response = wp_remote_get($url, array(
            'headers' => array(
                'X-API-Key' => $this->api_key,
                'Accept' => 'application/json',
            ),
            'timeout' => apply_filters('refservice_api_timeout', 5),
            'sslverify' => !$is_local,
            'reject_unsafe_urls' => !$is_local,
        ));

        // Handle errors
        if (is_wp_error($response)) {
            // Debug logging
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('RefService wp_remote_get Error: ' . $response->get_error_message());
                error_log('RefService Request URL: ' . $url);
            }
            $this->cache_error($cache_key, $response->get_error_code(), $response->get_error_message(), null, '', $this->error_cache_ttl(), true);
            return $this->stale_or_error($stale_key, $response);
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        // Debug logging
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('RefService API Status: ' . $status_code);
            error_log('RefService API URL: ' . $url);
            error_log('RefService API Response Body (first 300 chars): ' . substr($body, 0, 300));
        }

        if ($status_code !== 200) {
            // Every API error is JSON shaped {error, message}.
            $error_body = json_decode($body, true);
            $error_label = (is_array($error_body) && isset($error_body['error']) && is_string($error_body['error']))
                ? $error_body['error']
                : '';
            if (is_array($error_body) && isset($error_body['message']) && is_string($error_body['message']) && $error_body['message'] !== '') {
                $error_message = $error_body['message'];
            } elseif ($error_label !== '') {
                $error_message = $error_label;
            } else {
                $error_message = __('API request failed.', 'refservice-references');
            }
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('RefService API Error Response (first 300 chars): ' . substr($body, 0, 300));
            }

            // Rate limits and server errors are temporary: serve the stale copy.
            $is_temporary = 429 === (int) $status_code || (int) $status_code >= 500;
            $error_ttl = 429 === (int) $status_code ? $this->retry_after_ttl($response) : $this->error_cache_ttl();
            if (429 === (int) $status_code) {
                set_transient(self::LIMITED_KEY, time() + $error_ttl, $error_ttl);
            }
            $this->cache_error($cache_key, 'api_error', $error_message, $status_code, $error_label, $error_ttl, $is_temporary);
            $error = new WP_Error('api_error', $error_message, array('status' => $status_code, 'error' => $error_label));
            return $is_temporary ? $this->stale_or_error($stale_key, $error) : $error;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('RefService JSON Error: ' . json_last_error_msg());
                error_log('RefService Response Body (first 300 chars): ' . substr($body, 0, 300));
            }
            // A broken body is temporary like a server error: serve the stale copy.
            $error_message = __('Invalid JSON response from API.', 'refservice-references');
            $this->cache_error($cache_key, 'json_error', $error_message, null, '', $this->error_cache_ttl(), true);
            return $this->stale_or_error($stale_key, new WP_Error('json_error', $error_message));
        }

        // Cache successful response, plus a long-lived copy for outages
        $fresh_ttl = null === $ttl ? $this->cache_duration * MINUTE_IN_SECONDS : (int) $ttl;
        $entries = array($cache_key => array($data, $fresh_ttl));
        $stale_ttl = (int) apply_filters('refservice_stale_ttl', 7 * DAY_IN_SECONDS);
        if ($keep_stale && $stale_ttl > 0) {
            $entries[$stale_key] = array($data, $stale_ttl);
        }
        $this->set_cached($entries);

        return $data;
    }

    /**
     * Return the stale copy under $stale_key when there is one (and flag the
     * response as stale), otherwise the error.
     *
     * @param string   $stale_key Transient key of the stale copy.
     * @param WP_Error $error     Error to return when there is no stale copy.
     * @return array|WP_Error
     */
    private function stale_or_error($stale_key, $error)
    {
        $stale = get_transient($stale_key);
        if (false !== $stale && is_array($stale)) {
            $this->last_stale = true;
            return $stale;
        }
        return $error;
    }

    /**
     * Lifetime of a negative-cache entry, in seconds.
     */
    private function error_cache_ttl()
    {
        return max(1, (int) apply_filters('refservice_error_cache_ttl', 60));
    }

    /**
     * Lifetime of a negative-cache entry after a 429: the Retry-After seconds,
     * capped by the refservice_max_retry_after filter, else the error TTL.
     *
     * @param array $response wp_remote_get() response.
     */
    private function retry_after_ttl($response)
    {
        $retry_after = wp_remote_retrieve_header($response, 'retry-after');
        if (is_array($retry_after)) {
            $retry_after = reset($retry_after);
        }
        $retry_after = is_string($retry_after) ? trim($retry_after) : '';
        if ($retry_after === '' || !ctype_digit($retry_after) || (int) $retry_after < 1) {
            return $this->error_cache_ttl();
        }
        $max = max(1, (int) apply_filters('refservice_max_retry_after', 300));
        return min((int) $retry_after, $max);
    }

    /**
     * Cache an error marker so failed requests are not retried on every page
     * view (negative caching).
     *
     * @param string      $cache_key Fresh transient key.
     * @param string      $code      WP_Error code.
     * @param string      $message   Error message.
     * @param int|null    $status    HTTP status, null for transport errors.
     * @param string      $label     The API's `error` field.
     * @param int         $ttl       Lifetime in seconds.
     * @param bool        $stale_ok  Whether a stale copy may be served instead.
     */
    private function cache_error($cache_key, $code, $message, $status, $label, $ttl, $stale_ok)
    {
        $marker = array(
            '__refservice_error' => true,
            'code' => $code,
            'message' => $message,
            'status' => $status,
            'error' => $label,
            'stale_ok' => (bool) $stale_ok,
        );
        $this->set_cached(array($cache_key => array($marker, $ttl)));
    }

    /**
     * Set transients and record their keys in the registry so clear_cache()
     * works on sites with a persistent object cache. Called once per
     * request(), so the registry is read, pruned and written once.
     *
     * The registry maps each key to its expiry timestamp (0 = never), in
     * write order. Pruning reads only that map, never the cached payloads.
     * Keys fall in two classes with separate caps: fresh keys and error
     * markers (at most CACHE_KEYS_CAP) and stale copies (at most
     * STALE_KEYS_CAP). When a class is over its cap, its expired keys are
     * dropped, then its oldest keys are evicted (and their transients
     * deleted); a new key never evicts a key of the other class. The keys
     * just written go only when nothing else of their class is left.
     *
     * @param array $entries Transient key => array(value, ttl in seconds).
     */
    private function set_cached(array $entries)
    {
        $now = time();
        $keys = self::registry();

        foreach ($entries as $cache_key => $entry) {
            list($value, $ttl) = $entry;
            set_transient($cache_key, $value, $ttl);
            // Re-registering moves the key to the end (newest).
            unset($keys[$cache_key]);
            $keys[$cache_key] = $ttl > 0 ? $now + (int) $ttl : 0;
        }

        $classes = array(
            'fresh' => array('cap' => self::CACHE_KEYS_CAP, 'keys' => array()),
            'stale' => array('cap' => self::STALE_KEYS_CAP, 'keys' => array()),
        );
        foreach (array_keys($keys) as $cache_key) {
            $class = 0 === strpos($cache_key, self::STALE_PREFIX) ? 'stale' : 'fresh';
            $classes[$class]['keys'][] = $cache_key;
        }

        foreach ($classes as $class) {
            if (count($class['keys']) <= $class['cap']) {
                continue;
            }
            $kept = array();
            $written = array();
            foreach ($class['keys'] as $cache_key) {
                if (isset($entries[$cache_key])) {
                    $written[] = $cache_key;
                } elseif (0 !== $keys[$cache_key] && $keys[$cache_key] <= $now) {
                    // Expired: its transient is already gone or about to be.
                    unset($keys[$cache_key]);
                } else {
                    $kept[] = $cache_key;
                }
            }
            // Oldest first, the keys just written last.
            $victims = array_merge($kept, $written);
            $excess = count($victims) - $class['cap'];
            if ($excess > 0) {
                foreach (array_slice($victims, 0, $excess) as $evicted) {
                    unset($keys[$evicted]);
                    delete_transient($evicted);
                }
            }
        }

        update_option(self::CACHE_KEYS_OPTION, $keys, false);
    }

    /**
     * The key registry as key => expiry timestamp. A registry written by
     * 2.0.x (a plain list of keys) is migrated: its transients are deleted,
     * since their expiry is unknown.
     *
     * @return array<string, int>
     */
    private static function registry()
    {
        $stored = get_option(self::CACHE_KEYS_OPTION, array());
        if (!is_array($stored)) {
            return array();
        }
        $keys = array();
        foreach ($stored as $key => $expires) {
            if (is_string($key)) {
                $keys[$key] = (int) $expires;
            } elseif (is_string($expires)) {
                delete_transient($expires);
            }
        }
        return $keys;
    }

    /**
     * Get company information.
     *
     * Pass `language` to get the company's labels in that language; without
     * it the API serves them in the company's first language.
     *
     * @param array $params Query parameters (`language`).
     * @return array|WP_Error
     */
    public function get_company(array $params = array())
    {
        $params = array_filter(
            array_intersect_key($params, array('language' => true)),
            function ($value) {
                return is_scalar($value) && '' !== (string) $value;
            }
        );
        return $this->request('company', $params);
    }

    /**
     * Get references
     *
     * Passes filters, language, search, match, sort, direction, page,
     * per_page and limit through. limit is dropped when page or per_page is
     * present: the API answers 422 to the combination. A searched list is
     * cached for at most five minutes.
     *
     * A visitor query that misses the cache counts against the site-wide
     * visitor budget. When the budget is spent it returns a `refservice_busy`
     * WP_Error. Cache hits never spend. Visitor queries keep no stale copy.
     *
     * @param array $params        Query parameters.
     * @param bool  $visitor_query Whether the parameters come from a visitor's query string.
     * @return array|WP_Error
     */
    public function get_references(array $params = array(), bool $visitor_query = false)
    {
        if (isset($params['page']) || isset($params['per_page'])) {
            unset($params['limit']);
        }

        // A searched list is short-lived and has no stale copy: every search
        // text is its own URL, so keeping them for days would fill the cache.
        if (isset($params['search']) && trim((string) $params['search']) !== '') {
            $ttl = min($this->cache_duration * MINUTE_IN_SECONDS, self::SEARCH_CACHE_TTL);
            return $this->request('references', $params, $ttl, false, $visitor_query);
        }

        // Only owner lists keep a stale copy: visitor queries are unbounded,
        // and their long-lived copies would push everything else out of the
        // key registry.
        return $this->request('references', $params, null, !$visitor_query, $visitor_query);
    }

    /**
     * Get the filter panel groups: products, services and switched-on custom
     * categories with their labels and reference counts.
     *
     * @param array $params Query parameters (language).
     * @return array|WP_Error
     */
    public function get_categories(array $params = array())
    {
        return $this->request('categories', $params);
    }

    /**
     * Whether the last request returned a stale copy because the API was
     * rate limited, failing or unreachable.
     */
    public function last_response_was_stale(): bool
    {
        return $this->last_stale;
    }

    /**
     * Whether the current viewer may see the API's own error messages.
     */
    public static function is_admin_viewer(): bool
    {
        return current_user_can('manage_options');
    }

    /**
     * Whether an error is temporary: busy, rate limited (429), a server
     * error (5xx), an unreadable body or a transport failure. A missing API
     * key and other API answers (401, 404, 422) are not.
     *
     * @param WP_Error $error The error.
     */
    public static function is_temporary_error(WP_Error $error): bool
    {
        $code = $error->get_error_code();
        if ('no_api_key' === $code) {
            return false;
        }
        if ('refservice_busy' === $code || 'json_error' === $code) {
            return true;
        }
        $data = $error->get_error_data();
        if (is_array($data) && isset($data['status']) && '' !== $data['status']) {
            $status = (int) $data['status'];
            return 429 === $status || $status >= 500;
        }
        return 'api_error' !== $code;
    }

    /**
     * The text to show for an API error: the API's message for admins, a
     * generic text for everyone else.
     *
     * @param WP_Error $error The error.
     */
    public static function error_message(WP_Error $error): string
    {
        $generic = __('References are unavailable right now.', 'refservice-references');
        if (!self::is_admin_viewer()) {
            return $generic;
        }
        $message = $error->get_error_message();
        return $message !== '' ? $message : $generic;
    }

    /**
     * Get single reference
     */
    public function get_reference($id, $params = array())
    {
        return $this->request('references/' . intval($id), $params);
    }

    /**
     * Get products
     */
    public function get_products($params = array())
    {
        return $this->request('products', $params);
    }

    /**
     * Get services
     */
    public function get_services($params = array())
    {
        return $this->request('services', $params);
    }

    /**
     * Clear cache
     *
     * Static so it can be called without an instance (e.g. from uninstall
     * context where only this class file and WordPress are loaded).
     */
    public static function clear_cache()
    {
        // Delete every transient recorded in the key registry. Using
        // delete_transient() also works on sites with a persistent object
        // cache (Redis/Memcached), where raw SQL on wp_options would not.
        foreach (array_keys(self::registry()) as $cache_key) {
            delete_transient($cache_key);
        }
        delete_option(self::CACHE_KEYS_OPTION);
        delete_transient(self::LIMITED_KEY);

        // Best-effort second step: remove transients left behind by older
        // plugin versions that did not maintain the key registry. Underscores
        // are escaped because '_' is a single-character wildcard in LIKE.
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
            WHERE option_name LIKE '\\_transient\\_refservice\\_%'
            OR option_name LIKE '\\_transient\\_timeout\\_refservice\\_%'"
        );
    }
}

