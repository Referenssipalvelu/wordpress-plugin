<?php
/**
 * Visitor state of one reference list: search, filters, sort and page,
 * read from the page address and validated before anything reaches the API.
 *
 * A value object, one per rendered list, so not a singleton. The owner's
 * settings come in as the normalized config (RefService_Display::normalize_config()),
 * the visitor's choices as the query (usually $_GET) under this list's prefix.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_List_State
{
    /**
     * Highest page the API accepts.
     */
    const MAX_PAGE = 10000;

    /**
     * Longest search text the API accepts.
     */
    const MAX_SEARCH = 200;

    /**
     * Most visitor ids kept per filter group, so API addresses stay bounded.
     */
    const MAX_IDS = 50;

    /**
     * Filter groups, in panel order: group key => parameter suffix.
     */
    const GROUPS = array(
        'products' => 'p',
        'services' => 's',
        'custom_category_1' => 'c1',
        'custom_category_2' => 'c2',
    );

    /**
     * Sort tokens: token => array(API sort, API direction).
     */
    const SORTS = array(
        'date_desc' => array('date', 'desc'),
        'date_asc' => array('date', 'asc'),
        'customer_asc' => array('customer', 'asc'),
        'customer_desc' => array('customer', 'desc'),
    );

    /**
     * Lists rendered so far on this request.
     *
     * @var int
     */
    private static $instances = 0;

    /**
     * Normalized owner config.
     *
     * @var array
     */
    private $config;

    /**
     * Page address the links are built on (path and query).
     *
     * @var string
     */
    private $base_url;

    /**
     * Validated visitor values.
     *
     * @var string
     */
    private $search = '';

    /**
     * @var array<string, int[]>
     */
    private $selected = array();

    /**
     * @var string
     */
    private $sort;

    /**
     * @var int
     */
    private $page = 1;

    /**
     * Prefix for the next list on this request: rs_, rs2_, rs3_ and so on.
     * Every list takes one, with or without a panel, so a list's prefix
     * depends only on its position on the page.
     */
    public static function next_prefix(): string
    {
        self::$instances++;
        return self::prefix_for(self::$instances);
    }

    /**
     * Prefix of the n-th list on a page (1-based).
     */
    public static function prefix_for(int $position): string
    {
        return $position <= 1 ? 'rs_' : 'rs' . $position . '_';
    }

    /**
     * @param array  $config   Normalized owner config.
     * @param array  $query    Visitor query, usually $_GET.
     * @param string $base_url Page address the links are built on; defaults
     *                         to the current request's address.
     */
    public function __construct(array $config, array $query, string $base_url = '')
    {
        $this->config = $config;
        $this->sort = $config['default_sort'];
        if ('' === $base_url) {
            $base_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
            // Sanitizing can leave "//host" (e.g. from "/</host"): links
            // built on it would leave the site, so keep only its path and query.
            if ('' !== $base_url && !preg_match('#^/(?![/\\\\])#', $base_url)) {
                $path = wp_parse_url($base_url, PHP_URL_PATH);
                $base_query = wp_parse_url($base_url, PHP_URL_QUERY);
                $path = is_string($path) ? '/' . ltrim($path, '/\\') : '/';
                $base_url = $path . (is_string($base_query) && '' !== $base_query ? '?' . $base_query : '');
            }
        }
        $this->base_url = '' === $base_url ? '/' : $base_url;

        foreach (array_keys(self::GROUPS) as $group) {
            $this->selected[$group] = array();
        }

        // Without the panel the visitor has no say: the list is the owner's.
        if (empty($config['filters'])) {
            return;
        }

        $prefix = $config['prefix'];
        $query = wp_unslash($query);

        if (!empty($config['search']) && isset($query[$prefix . 'q']) && is_scalar($query[$prefix . 'q'])) {
            $search = trim(sanitize_text_field((string) $query[$prefix . 'q']));
            $this->search = trim(self::truncate($search, self::MAX_SEARCH));
        }

        foreach ($this->visitor_groups() as $group) {
            $key = $prefix . self::GROUPS[$group];
            if (isset($query[$key])) {
                $this->selected[$group] = self::parse_ids($query[$key]);
            }
        }

        if (!empty($config['sort_control']) && isset($query[$prefix . 'sort']) && is_scalar($query[$prefix . 'sort'])) {
            $sort = (string) $query[$prefix . 'sort'];
            if (isset(self::SORTS[$sort])) {
                $this->sort = $sort;
            }
        }

        if (!$this->is_carousel() && isset($query[$prefix . 'page']) && is_scalar($query[$prefix . 'page'])) {
            $page = trim((string) $query[$prefix . 'page']);
            if (preg_match('/^\d+$/', $page)) {
                // Out of range clamps: to 10000 here, to the last page at render.
                $this->page = max(1, (int) min(self::MAX_PAGE, (float) $page));
            }
        }
    }

    /**
     * The normalized owner config this state was built from.
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Prefix of this list's parameters.
     */
    public function prefix(): string
    {
        return $this->config['prefix'];
    }

    /**
     * Whether the visitor panel is on.
     */
    public function has_panel(): bool
    {
        return !empty($this->config['filters']);
    }

    /**
     * Whether the list is a carousel (no paging).
     */
    public function is_carousel(): bool
    {
        return 'carousel' === $this->config['layout'];
    }

    /**
     * Search text, trimmed, at most 200 characters.
     */
    public function search(): string
    {
        return $this->search;
    }

    /**
     * Ids the visitor ticked in a group. Empty for owner-fixed groups and
     * groups the panel does not show.
     *
     * @return int[]
     */
    public function selected(string $group): array
    {
        return isset($this->selected[$group]) ? $this->selected[$group] : array();
    }

    /**
     * Sort token: date_desc, date_asc, customer_asc or customer_desc.
     */
    public function sort(): string
    {
        return $this->sort;
    }

    /**
     * Page, 1 to 10000; always 1 for a carousel.
     */
    public function page(): int
    {
        return $this->page;
    }

    /**
     * Clamp the page to the last page the API reported.
     */
    public function clamp_page(int $last_page): void
    {
        $this->page = max(1, min($this->page, $last_page));
    }

    /**
     * Whether any visitor value differs from its default.
     */
    public function is_visitor_query(): bool
    {
        if ('' !== $this->search || $this->sort !== $this->config['default_sort'] || 1 !== $this->page) {
            return true;
        }
        foreach ($this->selected as $ids) {
            if (!empty($ids)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The same list with every visitor value back at its default: the
     * owner's list, on the same page address.
     */
    public function without_visitor_values(): self
    {
        $owner = clone $this;
        $owner->search = '';
        $owner->sort = $this->config['default_sort'];
        $owner->page = 1;
        foreach (array_keys($owner->selected) as $group) {
            $owner->selected[$group] = array();
        }
        return $owner;
    }

    /**
     * Whether the owner fixed a group in the shortcode or block.
     */
    public function is_fixed(string $group): bool
    {
        return isset($this->config[$group]) && (bool) preg_match('/[1-9]/', (string) $this->config[$group]);
    }

    /**
     * Groups the visitor may filter: listed in filter_groups and not fixed by the owner.
     *
     * @return string[]
     */
    public function visitor_groups(): array
    {
        $groups = array();
        foreach ($this->config['filter_groups'] as $group) {
            if (isset(self::GROUPS[$group]) && !$this->is_fixed($group)) {
                $groups[] = $group;
            }
        }
        return $groups;
    }

    /**
     * Parameter name of a visitor value: q, sort, page or a group key.
     */
    public function param(string $name): string
    {
        $suffix = isset(self::GROUPS[$name]) ? self::GROUPS[$name] : $name;
        return $this->config['prefix'] . $suffix;
    }

    /**
     * Parameters for GET /references.
     *
     * Without the panel exactly the 2.0.1 parameters (limit, owner filters,
     * language), plus sort and direction only for a non-default owner sort.
     * With the panel, paged and never limited.
     */
    public function api_params(): array
    {
        $params = array();
        list($sort, $direction) = self::SORTS[$this->sort];

        if (!$this->has_panel()) {
            if (null !== $this->config['limit']) {
                $params['limit'] = $this->config['limit'];
            }
            foreach (array_keys(self::GROUPS) as $group) {
                if ('' !== $this->config[$group]) {
                    $params[$group] = $this->config[$group];
                }
            }
            $params['language'] = $this->config['language'];
            if ('date_desc' !== $this->config['default_sort']) {
                $params['sort'] = $sort;
                $params['direction'] = $direction;
            }
            return $params;
        }

        foreach (array_keys(self::GROUPS) as $group) {
            if ($this->is_fixed($group)) {
                $params[$group] = $this->config[$group];
            } elseif (!empty($this->selected[$group])) {
                $params[$group] = implode(',', $this->selected[$group]);
            }
        }
        $params['match'] = $this->config['match'];
        if ('' !== $this->search) {
            $params['search'] = $this->search;
        }
        $params['sort'] = $sort;
        $params['direction'] = $direction;
        $params['page'] = $this->page;
        $params['per_page'] = $this->config['per_page'];
        $params['language'] = $this->config['language'];

        return $params;
    }

    /**
     * Address of this list with its current state, overrides applied.
     * Keys: search, sort, page and the group keys. A default value (empty
     * search or ids, the owner's sort, page 1) leaves the key out.
     *
     * @param array $overrides Values to replace.
     */
    public function url(array $overrides = array()): string
    {
        $values = array(
            'search' => $this->search,
            'sort' => $this->sort,
            'page' => $this->page,
        );
        foreach (array_keys(self::GROUPS) as $group) {
            $values[$group] = $this->selected[$group];
        }
        $values = array_merge($values, $overrides);

        $args = array();
        if ('' !== (string) $values['search']) {
            $args[$this->param('q')] = (string) $values['search'];
        }
        foreach (array_keys(self::GROUPS) as $group) {
            if (!empty($values[$group])) {
                $args[$this->param($group)] = implode(',', array_map('intval', (array) $values[$group]));
            }
        }
        if ($values['sort'] !== $this->config['default_sort']) {
            $args[$this->param('sort')] = $values['sort'];
        }
        if ((int) $values['page'] > 1) {
            $args[$this->param('page')] = (int) $values['page'];
        }

        return add_query_arg(array_map('rawurlencode', $args), $this->base_without_state());
    }

    /**
     * Address of this list with every visitor value removed.
     */
    public function clear_url(): string
    {
        return $this->base_without_state();
    }

    /**
     * Query arguments of the page address that belong to someone else
     * (other lists, other plugins), for the panel's hidden inputs.
     *
     * @return array
     */
    public function other_query_args(): array
    {
        $query = wp_parse_url($this->base_without_state(), PHP_URL_QUERY);
        $args = array();
        if (is_string($query) && '' !== $query) {
            wp_parse_str($query, $args);
        }
        return $args;
    }

    /**
     * Path of the page address without its query.
     */
    public function base_path(): string
    {
        $parts = preg_split('/[?#]/', $this->base_url, 2);
        return '' === $parts[0] ? '/' : $parts[0];
    }

    /**
     * The page address without this list's parameters.
     */
    private function base_without_state(): string
    {
        $keys = array($this->param('q'), $this->param('sort'), $this->param('page'));
        foreach (array_keys(self::GROUPS) as $group) {
            $keys[] = $this->param($group);
        }
        return remove_query_arg($keys, $this->base_url);
    }

    /**
     * Positive integer ids from a CSV string (links) or an array of
     * scalars (form checkboxes). Anything else is dropped, and only the
     * first MAX_IDS distinct ids are kept.
     *
     * @param mixed $value Raw query value.
     * @return int[]
     */
    private static function parse_ids($value): array
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    return array();
                }
            }
            $parts = array_map('strval', $value);
        } elseif (is_scalar($value)) {
            $parts = explode(',', (string) $value);
        } else {
            return array();
        }

        $ids = array();
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^[1-9]\d{0,9}$/', $part) && !in_array((int) $part, $ids, true)) {
                $ids[] = (int) $part;
                if (count($ids) >= self::MAX_IDS) {
                    break;
                }
            }
        }
        return $ids;
    }

    /**
     * Cut a string to a number of characters, multibyte-safe.
     */
    private static function truncate(string $text, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $length);
        }
        return substr($text, 0, $length);
    }
}
