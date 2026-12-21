<?php
/**
 * The visitor panel of a reference list: search, filter groups and sort.
 *
 * A plain GET form, so it works without JavaScript: submitting it loads the
 * page with this list's parameters in the address. Stateless, so a static
 * helper rather than a singleton.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Filter_Panel
{
    /**
     * Groups with more items than this get the "long" class (collapsed by JS).
     */
    const LONG_GROUP = 8;

    /**
     * Render the panel form.
     *
     * @param RefService_List_State $state      State of the list.
     * @param array                 $categories GET /categories response (empty on error).
     */
    public static function render(RefService_List_State $state, array $categories): string
    {
        $config = $state->config();
        $prefix = $state->prefix();

        ob_start();
        ?>
        <form method="get" action="<?php echo esc_url($state->base_path()); ?>" class="refservice-filters" data-refservice-prefix="<?php echo esc_attr($prefix); ?>">
            <?php self::render_hidden_inputs($state->other_query_args()); ?>

            <?php if (!empty($config['search'])) : ?>
                <div class="refservice-filter-search">
                    <label class="refservice-filter-label" for="<?php echo esc_attr($prefix . 'q'); ?>"><?php esc_html_e('Search references', 'refservice-references'); ?></label>
                    <input type="search" name="<?php echo esc_attr($prefix . 'q'); ?>" id="<?php echo esc_attr($prefix . 'q'); ?>" value="<?php echo esc_attr($state->search()); ?>" maxlength="<?php echo esc_attr((string) RefService_List_State::MAX_SEARCH); ?>">
                </div>
            <?php endif; ?>

            <?php
            foreach ($state->visitor_groups() as $group) {
                self::render_group($state, $group, isset($categories[$group]) ? $categories[$group] : null);
            }
            ?>

            <?php if (!empty($config['sort_control'])) : ?>
                <div class="refservice-filter-sort">
                    <label class="refservice-filter-label" for="<?php echo esc_attr($prefix . 'sort'); ?>"><?php esc_html_e('Sort', 'refservice-references'); ?></label>
                    <select name="<?php echo esc_attr($prefix . 'sort'); ?>" id="<?php echo esc_attr($prefix . 'sort'); ?>" data-refservice-default="<?php echo esc_attr($config['default_sort']); ?>">
                        <?php foreach (self::sort_labels() as $token => $label) : ?>
                            <option value="<?php echo esc_attr($token); ?>"<?php selected($state->sort(), $token); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="refservice-filter-actions">
                <button type="submit" class="refservice-filter-submit"><?php esc_html_e('Show references', 'refservice-references'); ?></button>
                <a class="refservice-clear-filters" href="<?php echo esc_url($state->clear_url()); ?>"><?php esc_html_e('Clear filters', 'refservice-references'); ?></a>
            </div>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Sort choices: token => label.
     *
     * @return array<string, string>
     */
    public static function sort_labels(): array
    {
        return array(
            'date_desc' => __('Newest first', 'refservice-references'),
            'date_asc' => __('Oldest first', 'refservice-references'),
            'customer_asc' => __('Customer A to Z', 'refservice-references'),
            'customer_desc' => __('Customer Z to A', 'refservice-references'),
        );
    }

    /**
     * Legends for groups whose /categories label is empty: group => label.
     *
     * @return array<string, string>
     */
    public static function group_labels(): array
    {
        return array(
            'products' => __('Products', 'refservice-references'),
            'services' => __('Services', 'refservice-references'),
            'custom_category_1' => __('Category 1', 'refservice-references'),
            'custom_category_2' => __('Category 2', 'refservice-references'),
        );
    }

    /**
     * One filter group as a fieldset of checkboxes. Nothing when the group
     * is switched off or has no item with references.
     *
     * @param RefService_List_State $state    State of the list.
     * @param string                $group    Group key.
     * @param array|null            $category The group from /categories.
     */
    private static function render_group(RefService_List_State $state, string $group, $category): void
    {
        if (!is_array($category) || empty($category['items']) || !is_array($category['items'])) {
            return;
        }

        $items = array();
        foreach ($category['items'] as $item) {
            if (!is_array($item) || empty($item['id']) || !isset($item['name']) || '' === trim((string) $item['name'])) {
                continue;
            }
            if (empty($item['reference_count']) || (int) $item['reference_count'] <= 0) {
                continue;
            }
            $items[] = $item;
        }
        if (empty($items)) {
            return;
        }

        $selected = $state->selected($group);
        $name = $state->param($group) . '[]';
        $class = 'refservice-filter-group refservice-filter-group-' . $group;
        if (count($items) > self::LONG_GROUP) {
            $class .= ' refservice-filter-group-long';
        }
        $label = isset($category['label']) && is_scalar($category['label']) ? trim((string) $category['label']) : '';
        if ('' === $label) {
            $defaults = self::group_labels();
            $label = $defaults[$group];
        }
        ?>
        <fieldset class="<?php echo esc_attr($class); ?>">
            <legend class="refservice-filter-legend"><?php echo esc_html($label); ?></legend>
            <ul class="refservice-filter-items">
                <?php foreach ($items as $item) : ?>
                    <li class="refservice-filter-item">
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) (int) $item['id']); ?>"<?php checked(in_array((int) $item['id'], $selected, true)); ?>>
                            <span class="refservice-filter-item-name"><?php echo esc_html($item['name']); ?></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
        </fieldset>
        <?php
    }

    /**
     * Hidden inputs that carry the rest of the page address through a
     * GET submit (other lists, other plugins).
     *
     * @param array  $args   Query arguments.
     * @param string $parent Name of the enclosing array, if any.
     */
    private static function render_hidden_inputs(array $args, string $parent = ''): void
    {
        foreach ($args as $key => $value) {
            $name = '' === $parent ? (string) $key : $parent . '[' . $key . ']';
            if (is_array($value)) {
                self::render_hidden_inputs($value, $name);
            } elseif (is_scalar($value)) {
                echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '">';
            }
        }
    }
}
