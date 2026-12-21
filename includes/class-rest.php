<?php
/**
 * Plugin REST endpoints:
 *
 * - GET refservice/v1/list: the results region of a list with the panel,
 *   for the panel script. Public. The request carries the list's config
 *   token, the owner's normalized config signed with the site's auth salt,
 *   so a visitor can change only what the panel lets them change. No nonce
 *   and no user data in the token, so full-page caches can keep it.
 * - GET refservice/v1/categories: the /categories payload for the block
 *   editor's pickers, for users who can edit posts. The API key stays on
 *   the server.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Rest
{
    /**
     * REST namespace.
     */
    const REST_NAMESPACE = 'refservice/v1';

    /**
     * Seconds a CDN or browser may keep a list response.
     */
    const LIST_MAX_AGE = 60;

    /**
     * Single instance
     */
    private static $instance = null;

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
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    /**
     * Sign a normalized list config: base64url(json) . '.' . HMAC-SHA256.
     *
     * The same config always gives the same token.
     *
     * @param array $config Normalized config (RefService_Display::normalize_config()).
     */
    public static function sign(array $config): string
    {
        $json = (string) wp_json_encode($config);
        return self::base64url_encode($json) . '.' . hash_hmac('sha256', $json, wp_salt('auth'));
    }

    /**
     * The config inside a token, or null when the token is malformed or its
     * signature does not match.
     *
     * @param string $token Token from sign().
     */
    public static function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (2 !== count($parts) || '' === $parts[0] || !preg_match('/^[a-f0-9]{64}$/', $parts[1])) {
            return null;
        }
        $json = self::base64url_decode($parts[0]);
        if (null === $json || !hash_equals(hash_hmac('sha256', $json, wp_salt('auth')), $parts[1])) {
            return null;
        }
        $config = json_decode($json, true);
        return is_array($config) ? $config : null;
    }

    /**
     * Register the routes.
     */
    public function register_routes()
    {
        register_rest_route(self::REST_NAMESPACE, '/list', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_list'),
            'permission_callback' => '__return_true',
            'args' => array(
                'token' => array(
                    'type' => 'string',
                    'required' => true,
                ),
                'base' => array(
                    'type' => 'string',
                    'default' => '',
                ),
            ),
        ));

        register_rest_route(self::REST_NAMESPACE, '/categories', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_categories'),
            'permission_callback' => array($this, 'can_edit_posts'),
            'args' => array(
                'language' => array(
                    'type' => 'string',
                    'default' => '',
                    'validate_callback' => array($this, 'is_language_code'),
                ),
            ),
        ));
    }

    /**
     * Permission for the editor route.
     */
    public function can_edit_posts(): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * An empty value or a short language code such as fi, en or pt-BR.
     *
     * @param mixed $value Raw value.
     */
    public function is_language_code($value): bool
    {
        return is_string($value) && (bool) preg_match('/^([a-zA-Z]{2,3}([_-][a-zA-Z0-9]{2,8})?)?$/', $value);
    }

    /**
     * GET refservice/v1/list: {html, total, page, last_page, url}.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_list(WP_REST_Request $request)
    {
        $config = self::verify((string) $request->get_param('token'));
        if (null === $config || array() !== array_diff_key(RefService_Display::normalize_config(array()), $config)) {
            return new WP_Error(
                'refservice_bad_token',
                __('This list can not be loaded. Reload the page.', 'refservice-references'),
                array('status' => 403)
            );
        }

        $base_url = self::page_address($request->get_param('base'));

        // RefService_List_State unslashes, as it does for $_GET; REST params are unslashed already.
        $state = new RefService_List_State($config, wp_slash($request->get_query_params()), $base_url);
        $results = RefService_Display::get_instance()->results($state);

        $response = new WP_REST_Response(array(
            'html' => $results['html'],
            'total' => $results['total'],
            'page' => $results['page'],
            'last_page' => $results['last_page'],
            'url' => $state->url(),
        ));
        $response->header('Cache-Control', 'public, max-age=' . self::LIST_MAX_AGE);
        return $response;
    }

    /**
     * GET refservice/v1/categories: the API's /categories payload.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_categories(WP_REST_Request $request)
    {
        $params = array();
        $language = (string) $request->get_param('language');
        if ('' !== $language) {
            $params['language'] = $language;
        }

        $categories = RefService_Api_Client::get_instance()->get_categories($params);
        if (is_wp_error($categories)) {
            return new WP_Error(
                'refservice_api_error',
                RefService_Api_Client::error_message($categories),
                array('status' => 502)
            );
        }
        return new WP_REST_Response($categories);
    }

    /**
     * Longest page address accepted in the `base` parameter.
     */
    const MAX_BASE = 2000;

    /**
     * The address of the page the list is on: the site's origin (scheme,
     * host, port) plus the `base` parameter (path and query, as the script
     * sends location.pathname + location.search). A base that is not a
     * site-relative path (missing, longer than 2000 characters, starting
     * with "//" or "/\", or carrying a scheme or host) falls back to the
     * home page's path. The request headers are never read, so the
     * response is the same for everyone and safe to cache publicly.
     *
     * @param mixed $base The `base` parameter.
     */
    private static function page_address($base): string
    {
        $home = wp_parse_url(home_url('/'));
        $origin = (isset($home['scheme']) ? $home['scheme'] : 'http') . '://' . (isset($home['host']) ? $home['host'] : '')
            . (isset($home['port']) ? ':' . $home['port'] : '');
        $path = isset($home['path']) && '' !== $home['path'] ? $home['path'] : '/';

        if (
            is_string($base) && '' !== $base && strlen($base) <= self::MAX_BASE
            && (bool) preg_match('#^/(?![/\\\\])#', $base)
            && !preg_match('/[\x00-\x20\x7f\\\\]/', $base)
        ) {
            $path = $base;
        }

        return esc_url_raw($origin . $path);
    }

    /**
     * URL-safe base64 without padding.
     */
    private static function base64url_encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode URL-safe base64; null when it is not valid.
     */
    private static function base64url_decode(string $data): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $data)) {
            return null;
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return false === $decoded ? null : $decoded;
    }
}
