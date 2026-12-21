<?php
/**
 * Display class for RefService References plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Display
{
    /**
     * Single instance
     */
    private static $instance = null;

    /**
     * API client
     */
    private $api_client;

    /**
     * Whether a list on this request renders a visitor's search (noindex).
     *
     * @var bool
     */
    private static $noindex = false;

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
        $this->api_client = RefService_Api_Client::get_instance();
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_filter('wp_robots', array($this, 'filter_wp_robots'));
    }

    /**
     * Register assets. Nothing is enqueued here: enqueue_styles() runs when
     * a reference list or detail is actually rendered, so pages without
     * plugin output load no plugin CSS. On the shortcode path that happens
     * during the_content, and WordPress then prints the styles in the footer.
     */
    public function enqueue_assets()
    {
        $display_mode = get_option('refservice_display_mode', 'themed');

        // Full CSS in themed mode, structural-only CSS in no-themed mode
        if ($display_mode === 'themed') {
            wp_register_style(
                'refservice-references-style',
                REFSERVICE_PLUGIN_URL . 'assets/css/style.css',
                array(),
                REFSERVICE_PLUGIN_VERSION
            );
        } else {
            wp_register_style(
                'refservice-references-minimal',
                REFSERVICE_PLUGIN_URL . 'assets/css/style-minimal.css',
                array(),
                REFSERVICE_PLUGIN_VERSION
            );
        }

        // Carousel JS (enqueued on demand when a carousel renders)
        wp_register_script(
            'refservice-carousel',
            REFSERVICE_PLUGIN_URL . 'assets/js/carousel.js',
            array(),
            REFSERVICE_PLUGIN_VERSION,
            true
        );

        // Attach custom CSS so it prints whenever the stylesheet does
        $custom_css = get_option('refservice_custom_css', '');
        if (!empty($custom_css)) {
            wp_add_inline_style(
                $display_mode === 'themed' ? 'refservice-references-style' : 'refservice-references-minimal',
                $custom_css
            );
        }
    }

    /**
     * Enqueue the stylesheet for the active display mode. Called at render
     * time by both the list and the detail views. Safe to call before the
     * wp_enqueue_scripts registration has run: the handle is queued and
     * resolved when styles are printed.
     */
    public function enqueue_styles()
    {
        $display_mode = get_option('refservice_display_mode', 'themed');
        wp_enqueue_style(
            $display_mode === 'themed' ? 'refservice-references-style' : 'refservice-references-minimal'
        );
    }

    /**
     * Turn shortcode or block attributes into the owner config of a list.
     *
     * Missing keys take the shortcode defaults. The prefix stays empty
     * unless a valid one is given; render_references() assigns the next one.
     *
     * @param array $atts Shortcode-style attributes.
     * @return array Normalized config (see RefService_List_State).
     */
    public static function normalize_config(array $atts): array
    {
        $default_layout = get_option('refservice_default_layout', 'grid');
        $config = array(
            'layout' => isset($atts['layout']) && is_scalar($atts['layout'])
                ? sanitize_text_field((string) $atts['layout'])
                : ($default_layout ? $default_layout : 'grid'),
            'columns' => isset($atts['columns']) && is_scalar($atts['columns']) ? intval($atts['columns']) : 3,
            'limit' => !empty($atts['limit']) && is_scalar($atts['limit']) ? intval($atts['limit']) : null,
        );

        foreach (array_keys(RefService_List_State::GROUPS) as $group) {
            $config[$group] = !empty($atts[$group]) && is_scalar($atts[$group])
                ? preg_replace('/[^0-9,]/', '', (string) $atts[$group])
                : '';
        }

        $config['language'] = !empty($atts['language']) && is_scalar($atts['language']) ? (string) $atts['language'] : '';
        $config['filters'] = self::to_bool(isset($atts['filters']) ? $atts['filters'] : null, false);
        $config['search'] = self::to_bool(isset($atts['search']) ? $atts['search'] : null, true);
        $config['sort_control'] = self::to_bool(isset($atts['sort_control']) ? $atts['sort_control'] : null, true);
        $config['filter_groups'] = self::parse_filter_groups(isset($atts['filter_groups']) ? $atts['filter_groups'] : 'all');
        $config['match'] = isset($atts['match']) && 'all' === $atts['match'] ? 'all' : 'any';

        $per_page = isset($atts['per_page']) && is_scalar($atts['per_page']) ? intval($atts['per_page']) : 0;
        if ($per_page < 1) {
            $per_page = intval(get_option('refservice_default_per_page', 12));
        }
        $config['per_page'] = max(1, min(50, $per_page > 0 ? $per_page : 12));

        $config['show_tags'] = self::to_bool(isset($atts['show_tags']) ? $atts['show_tags'] : null, true);
        $config['default_sort'] = isset($atts['default_sort']) && is_string($atts['default_sort']) && isset(RefService_List_State::SORTS[$atts['default_sort']])
            ? $atts['default_sort']
            : 'date_desc';
        $config['prefix'] = isset($atts['prefix']) && is_string($atts['prefix']) && preg_match('/^rs\d*_$/', $atts['prefix'])
            ? $atts['prefix']
            : '';

        return $config;
    }

    /**
     * Read a boolean attribute: true/1/yes/on or false/0/no/off.
     *
     * @param mixed $value   Raw value.
     * @param bool  $default Value when missing or unrecognized.
     */
    private static function to_bool($value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (!is_scalar($value)) {
            return $default;
        }
        $value = strtolower(trim((string) $value));
        if (in_array($value, array('true', '1', 'yes', 'on'), true)) {
            return true;
        }
        if (in_array($value, array('false', '0', 'no', 'off'), true)) {
            return false;
        }
        return $default;
    }

    /**
     * Filter groups from "all" or a comma-separated list, in the owner's order.
     *
     * @param mixed $value Raw value (string or array).
     * @return string[]
     */
    private static function parse_filter_groups($value): array
    {
        $all = array_keys(RefService_List_State::GROUPS);
        if (is_array($value)) {
            $value = implode(',', array_filter($value, 'is_scalar'));
        }
        if (!is_scalar($value)) {
            return $all;
        }
        $value = trim((string) $value);
        if ('' === $value || 'all' === $value) {
            return $all;
        }
        $groups = array();
        foreach (explode(',', $value) as $group) {
            $group = trim($group);
            if (in_array($group, $all, true) && !in_array($group, $groups, true)) {
                $groups[] = $group;
            }
        }
        return $groups;
    }

    /**
     * Render references
     */
    public function render_references($atts)
    {
        $config = self::normalize_config(is_array($atts) ? $atts : array());
        if ('' === $config['prefix']) {
            $config['prefix'] = RefService_List_State::next_prefix();
        }

        // Language detection: use explicit language or auto-detect
        $config['language'] = RefService_Language::get_instance()->detect_language($config['language']);

        // Visitor state is read-only navigation (search, filter, page): no nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $state = new RefService_List_State($config, $_GET);

        if ($state->has_panel()) {
            return $this->render_panel_list($state);
        }

        // Company in the served language, so its labels match the content.
        $company = $this->api_client->get_company(array('language' => $config['language']));
        if (is_wp_error($company)) {
            return '<p class="refservice-error">' . esc_html(RefService_Api_Client::error_message($company)) . '</p>';
        }

        // Get references
        $response = $this->api_client->get_references($state->api_params(), $state->is_visitor_query());
        if (is_wp_error($response)) {
            $this->log_api_error($response);
            return '<p class="refservice-error">' . esc_html(RefService_Api_Client::error_message($response)) . '</p>';
        }

        $references = isset($response['data']) ? $response['data'] : array();
        if (empty($references)) {
            return '<p class="refservice-empty">' . esc_html__('No references found.', 'refservice-references') . '</p>';
        }

        // Start output buffering
        ob_start();

        // Render references
        $this->render_references_html($references, $company, $config['layout'], $config['columns'], $config['show_tags']);

        return ob_get_clean();
    }

    /**
     * A list with the visitor panel: wrapper, panel and results region.
     */
    private function render_panel_list(RefService_List_State $state)
    {
        $config = $state->config();

        $company = $this->api_client->get_company(array('language' => $config['language']));
        if (is_wp_error($company)) {
            return '<p class="refservice-error">' . esc_html(RefService_Api_Client::error_message($company)) . '</p>';
        }

        // Without categories the panel still offers search and sort.
        $categories = $this->api_client->get_categories(array('language' => $config['language']));
        if (is_wp_error($categories) || !is_array($categories)) {
            $categories = array();
        }

        if ('' !== $state->search()) {
            self::$noindex = true;
        }

        $this->enqueue_styles();
        $display_mode = get_option('refservice_display_mode', 'themed');
        list($company_color, $company_color_text) = $this->company_colors($company);
        $class = 'refservice-list refservice-list-layout-' . $config['layout'] . ' refservice-' . $display_mode;

        return '<div class="' . esc_attr($class) . '" id="' . esc_attr($state->prefix() . 'list') . '" data-refservice-token=""'
            . ' style="--refservice-color: ' . esc_attr($company_color) . '; --refservice-color-text: ' . esc_attr($company_color_text) . ';">'
            . RefService_Filter_Panel::render($state, $categories)
            . $this->render_results($state)
            . '</div>';
    }

    /**
     * The results region of a list with the panel: count, cards or the
     * empty state, and paging. Returns the whole region element, so a
     * script can swap it in place.
     *
     * A page past the end is clamped to the last page by asking once more.
     */
    public function render_results(RefService_List_State $state): string
    {
        $config = $state->config();
        $open = '<div class="refservice-results" aria-live="polite">';

        $company = $this->api_client->get_company(array('language' => $config['language']));
        if (is_wp_error($company)) {
            return $open . '<p class="refservice-error">' . esc_html(RefService_Api_Client::error_message($company)) . '</p></div>';
        }

        $response = $this->api_client->get_references($state->api_params(), $state->is_visitor_query());
        if (!is_wp_error($response) && !$state->is_carousel()) {
            $last_page = isset($response['meta']['last_page']) ? max(1, (int) $response['meta']['last_page']) : 1;
            if ($state->page() > $last_page) {
                $state->clamp_page($last_page);
                $response = $this->api_client->get_references($state->api_params(), $state->is_visitor_query());
            }
        }
        if (is_wp_error($response)) {
            $this->log_api_error($response);
            return $open . '<p class="refservice-error">' . esc_html(RefService_Api_Client::error_message($response)) . '</p></div>';
        }

        $references = isset($response['data']) && is_array($response['data']) ? $response['data'] : array();
        $meta = isset($response['meta']) && is_array($response['meta']) ? $response['meta'] : array();
        $total = isset($meta['total']) ? (int) $meta['total'] : count($references);
        $last_page = isset($meta['last_page']) ? max(1, (int) $meta['last_page']) : 1;

        ob_start();
        ?>
        <p class="refservice-count" tabindex="-1"><?php
            /* translators: %d: number of references */
            echo esc_html(sprintf(_n('%d reference', '%d references', $total, 'refservice-references'), $total));
        ?></p>
        <?php
        if (!empty($references)) {
            $this->render_references_html($references, $company, $config['layout'], $config['columns'], $config['show_tags']);
            if (!$state->is_carousel() && $last_page > 1) {
                $this->render_pagination($state, $last_page);
            }
        } elseif ($state->is_visitor_query()) {
            ?>
            <p class="refservice-empty refservice-empty-filtered">
                <?php esc_html_e('No references match these filters.', 'refservice-references'); ?>
                <a class="refservice-clear-filters" href="<?php echo esc_url($state->clear_url()); ?>"><?php esc_html_e('Clear filters', 'refservice-references'); ?></a>
            </p>
            <?php
        } else {
            echo '<p class="refservice-empty">' . esc_html__('No references found.', 'refservice-references') . '</p>';
        }

        return $open . ob_get_clean() . '</div>';
    }

    /**
     * Numbered page links with previous and next.
     */
    private function render_pagination(RefService_List_State $state, int $last_page)
    {
        $current = $state->page();
        ?>
        <nav class="refservice-pagination" aria-label="<?php esc_attr_e('Pages', 'refservice-references'); ?>">
            <?php if ($current > 1) : ?>
                <a class="refservice-page refservice-page-prev" href="<?php echo esc_url($state->url(array('page' => $current - 1))); ?>" data-refservice-page="<?php echo esc_attr((string) ($current - 1)); ?>"><?php esc_html_e('Previous', 'refservice-references'); ?></a>
            <?php endif; ?>
            <?php foreach (self::page_window($current, $last_page) as $page) : ?>
                <?php if (null === $page) : ?>
                    <span class="refservice-page refservice-page-gap" aria-hidden="true">&hellip;</span>
                <?php elseif ($page === $current) : ?>
                    <span class="refservice-page refservice-page-current" aria-current="page"><?php echo esc_html((string) $page); ?></span>
                <?php else : ?>
                    <a class="refservice-page" href="<?php echo esc_url($state->url(array('page' => $page))); ?>" data-refservice-page="<?php echo esc_attr((string) $page); ?>"><?php echo esc_html((string) $page); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($current < $last_page) : ?>
                <a class="refservice-page refservice-page-next" href="<?php echo esc_url($state->url(array('page' => $current + 1))); ?>" data-refservice-page="<?php echo esc_attr((string) ($current + 1)); ?>"><?php esc_html_e('Next', 'refservice-references'); ?></a>
            <?php endif; ?>
        </nav>
        <?php
    }

    /**
     * Page numbers to show, at most 7 slots; null marks an ellipsis.
     *
     * @return array<int|null>
     */
    private static function page_window(int $current, int $last_page): array
    {
        if ($last_page <= 7) {
            return range(1, $last_page);
        }
        if ($current <= 4) {
            return array_merge(range(1, 5), array(null, $last_page));
        }
        if ($current >= $last_page - 3) {
            return array_merge(array(1, null), range($last_page - 4, $last_page));
        }
        return array(1, null, $current - 1, $current, $current + 1, null, $last_page);
    }

    /**
     * Log an API error when debugging.
     */
    private function log_api_error(WP_Error $error)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('RefService API Error: ' . $error->get_error_message());
            error_log('RefService API Error Code: ' . $error->get_error_code());
            // phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Company colours, sanitized, with the 2.0.1 fallbacks.
     *
     * @return string[] Background and text colour.
     */
    private function company_colors($company)
    {
        $company_color = !empty($company['color']) ? sanitize_hex_color($company['color']) : '';
        if (empty($company_color)) {
            $company_color = '#000000';
        }
        $company_color_text = !empty($company['color_text']) ? sanitize_hex_color($company['color_text']) : '';
        if (empty($company_color_text)) {
            $company_color_text = '#ffffff';
        }
        return array($company_color, $company_color_text);
    }

    /**
     * Add noindex to a page whose list shows a visitor's search. Filters
     * and paging stay indexable; a search makes thin, endless pages.
     *
     * Block themes render the content before wp_head, so the flag set at
     * render time is enough. Classic themes print wp_head first, so the
     * queried post's content is scanned for lists in render order.
     *
     * @param array $robots Robots directives.
     * @return array
     */
    public function filter_wp_robots($robots)
    {
        if (self::$noindex || $this->content_lists_have_search()) {
            return wp_robots_no_robots($robots);
        }
        return $robots;
    }

    /**
     * Whether a list in the queried post would render a visitor's search.
     * Blocks render before shortcodes (do_blocks runs at the_content
     * priority 9, do_shortcode at 11), so they take the first prefixes.
     */
    private function content_lists_have_search()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (empty($_GET) || !is_singular()) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post) || '' === $post->post_content) {
            return false;
        }

        $configs = array();
        foreach ($this->find_blocks(parse_blocks($post->post_content)) as $attributes) {
            // Block attributes have no panel yet: the block only takes a prefix.
            $configs[] = self::normalize_config(array('filters' => !empty($attributes['showFilters'])));
        }
        if (preg_match_all('/' . get_shortcode_regex(array('refservice', 'refservice_references')) . '/', $post->post_content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if ('[' === $match[1] && ']' === $match[6]) {
                    continue; // Escaped [[refservice]].
                }
                $atts = shortcode_parse_atts($match[3]);
                $configs[] = self::normalize_config(is_array($atts) ? $atts : array());
            }
        }

        foreach ($configs as $index => $config) {
            if (empty($config['filters']) || empty($config['search'])) {
                continue;
            }
            $config['prefix'] = RefService_List_State::prefix_for($index + 1);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $state = new RefService_List_State($config, $_GET);
            if ('' !== $state->search()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Attributes of every references block, depth first in document order.
     *
     * @param array $blocks Parsed blocks.
     * @return array[]
     */
    private function find_blocks(array $blocks)
    {
        $found = array();
        foreach ($blocks as $block) {
            if ('refservice/references' === $block['blockName']) {
                $found[] = is_array($block['attrs']) ? $block['attrs'] : array();
            }
            if (!empty($block['innerBlocks'])) {
                $found = array_merge($found, $this->find_blocks($block['innerBlocks']));
            }
        }
        return $found;
    }

    /**
     * Render references HTML
     */
    private function render_references_html($references, $company, $layout, $columns, $show_tags = true)
    {
        $this->enqueue_styles();

        $display_mode = get_option('refservice_display_mode', 'themed');
        list($company_color, $company_color_text) = $this->company_colors($company);
        $is_carousel = ($layout === 'carousel');
        $wrapper_class = 'refservice-references refservice-layout-' . esc_attr($layout) . ' refservice-' . esc_attr($display_mode);
        $item_class = 'refservice-reference-item refservice-col-' . esc_attr($columns);

        if ($is_carousel) {
            wp_enqueue_script('refservice-carousel');
        }

        ?>
        <?php if ($is_carousel) : ?>
        <div class="refservice-carousel-wrapper refservice-<?php echo esc_attr($display_mode); ?>" style="--refservice-color: <?php echo esc_attr($company_color); ?>; --refservice-color-text: <?php echo esc_attr($company_color_text); ?>; --refservice-carousel-columns: <?php echo esc_attr($columns); ?>;">
            <div class="refservice-carousel-track" data-columns="<?php echo esc_attr($columns); ?>">
                <?php foreach ($references as $reference) : ?>
                    <div class="refservice-carousel-slide">
                        <div class="refservice-reference-card">
                            <?php $this->render_card_inner($reference, $company, $show_tags); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($references) > intval($columns)) : ?>
                <div class="refservice-carousel-nav">
                    <button class="refservice-carousel-btn refservice-carousel-prev" aria-label="<?php esc_attr_e('Previous', 'refservice-references'); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                    </button>
                    <button class="refservice-carousel-btn refservice-carousel-next" aria-label="<?php esc_attr_e('Next', 'refservice-references'); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                </div>
            <?php endif; ?>
        </div>
        <?php else : ?>
        <div class="<?php echo esc_attr($wrapper_class); ?>" style="--refservice-color: <?php echo esc_attr($company_color); ?>; --refservice-color-text: <?php echo esc_attr($company_color_text); ?>;">
            <?php foreach ($references as $reference) : ?>
                <div class="<?php echo esc_attr($item_class); ?>">
                    <div class="refservice-reference-card">
                        <?php $this->render_card_inner($reference, $company, $show_tags); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Render the inner content of a reference card (shared between grid/list and carousel)
     *
     * @param array $reference Reference from the API.
     * @param array $company   Company from the API.
     * @param bool  $show_tags Whether to render the tag list.
     */
    private function render_card_inner($reference, $company, $show_tags = true)
    {
        $tags = RefService_Reference_Fields::tags($reference);
        $category_name = RefService_Reference_Fields::category_name($tags);
        // The category line already shows one tag: list only the others.
        $card_tags = RefService_Reference_Fields::tags_without_category($tags);
        $description_short = RefService_Reference_Fields::short_html($reference);
        ?>
        <?php if (!empty($reference['image_main'])) : ?>
            <figure class="refservice-reference-image">
                <img src="<?php echo esc_url($reference['image_main']); ?>" 
                     alt="<?php echo esc_attr($reference['name'] ?? ''); ?>"
                     loading="lazy">
            </figure>
        <?php endif; ?>
        
        <div class="refservice-reference-content">
            <?php if ('' !== $category_name) : ?>
                <span class="refservice-reference-category">
                    <?php echo esc_html($category_name); ?>
                </span>
            <?php endif; ?>

            <?php if ($show_tags && !empty($card_tags)) : ?>
                <ul class="refservice-reference-tags">
                    <?php foreach ($card_tags as $tag) : ?>
                        <li class="refservice-tag refservice-tag-<?php echo esc_attr($tag['group']); ?>"><?php echo esc_html($tag['name']); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <h3 class="refservice-reference-title">
                <?php echo esc_html($reference['name'] ?? ''); ?>
            </h3>

            <?php if ('' !== $description_short) : ?>
                <div class="refservice-reference-description">
                    <?php echo wp_kses_post($description_short); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($reference['customer'])) : ?>
                <div class="refservice-reference-customer">
                    <?php if (!empty($reference['customer']['image'])) : ?>
                        <img src="<?php echo esc_url($reference['customer']['image']); ?>" 
                             alt="<?php echo esc_attr($reference['customer']['name']); ?>"
                             class="refservice-customer-logo">
                    <?php endif; ?>
                    <?php if (!empty($reference['customer']['name'])) : ?>
                        <span class="refservice-customer-name"><?php echo esc_html($reference['customer']['name']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <div class="refservice-reference-footer">
                <?php 
                $url_pattern = get_option('refservice_detail_url_pattern', '');
                $link_url = '';
                $link_target = '';
                $link_rel = '';
                
                if (!empty($url_pattern)) {
                    $company_for_url = $company;
                    $link_url = str_replace(
                        array('{id}', '{company}'),
                        array($reference['id'], $company_for_url['subdomain'] ?? ''),
                        $url_pattern
                    );
                    if (strpos($link_url, 'http') === 0) {
                        $link_target = '_blank';
                        $link_rel = 'noopener noreferrer';
                    }
                } else {
                    if (get_option('permalink_structure')) {
                        $link_url = home_url('/references/' . $reference['id'] . '/');
                    } else {
                        $link_url = add_query_arg('refservice_reference_id', (int) $reference['id'], home_url('/'));
                    }
                }
                ?>
                <?php if (!empty($link_url)) : ?>
                    <a href="<?php echo esc_url($link_url); ?>" 
                       class="refservice-reference-link"
                       <?php if ($link_target) : ?>target="<?php echo esc_attr($link_target); ?>"<?php endif; ?>
                       <?php if ($link_rel) : ?>rel="<?php echo esc_attr($link_rel); ?>"<?php endif; ?>>
                        <?php esc_html_e('Read More', 'refservice-references'); ?>
                        <span class="refservice-arrow">→</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}

