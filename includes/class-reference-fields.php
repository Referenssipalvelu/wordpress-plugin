<?php
/**
 * Reference field helpers for RefService References plugin.
 *
 * Reads the API v1 reference fields with fallbacks to the legacy fields, so
 * cards, the detail template and theme overrides share one reading of the
 * data. Stateless: every method is static.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Reference_Fields
{
    /**
     * Tag groups in display order: the group key and the reference field.
     *
     * @var array<string, string>
     */
    private static $tag_groups = array(
        'products' => 'products',
        'services' => 'services',
        'custom_category_1' => 'custom_categories_1',
        'custom_category_2' => 'custom_categories_2',
    );

    /**
     * Every product, service and custom category of a reference, products
     * first, then services, then the custom categories. Falls back to the
     * legacy `product` and `service` objects when the arrays are missing.
     * Items without a name are skipped.
     *
     * @param array $reference Reference from the API.
     * @return array<int, array{group: string, id: int, name: string}>
     */
    public static function tags($reference)
    {
        $tags = array();
        $legacy = array('products' => 'product', 'services' => 'service');

        foreach (self::$tag_groups as $group => $field) {
            if (isset($reference[$field]) && is_array($reference[$field])) {
                $items = $reference[$field];
            } elseif (isset($legacy[$group]) && !empty($reference[$legacy[$group]]) && is_array($reference[$legacy[$group]])) {
                $items = array($reference[$legacy[$group]]);
            } else {
                continue;
            }

            foreach ($items as $item) {
                if (!is_array($item) || !isset($item['name']) || !is_scalar($item['name']) || '' === trim((string) $item['name'])) {
                    continue;
                }
                $tags[] = array(
                    'group' => $group,
                    'id' => isset($item['id']) ? (int) $item['id'] : 0,
                    'name' => (string) $item['name'],
                );
            }
        }

        return $tags;
    }

    /**
     * Name for the single category line (`.refservice-reference-category`,
     * `.refservice-detail-category`): the first product, else the first
     * service, as in 2.0.1. Custom categories never fill it, so a reference
     * with only custom categories renders the line exactly as before.
     *
     * @param array $tags Tags from tags().
     * @return string Empty when the reference has no product or service.
     */
    public static function category_name($tags)
    {
        foreach ($tags as $tag) {
            if ('products' === $tag['group'] || 'services' === $tag['group']) {
                return $tag['name'];
            }
        }
        return '';
    }

    /**
     * Short description as HTML: `description_short_html`, else the plain
     * `description_short`. Output still goes through wp_kses_post().
     *
     * @param array $reference Reference from the API.
     * @return string
     */
    public static function short_html($reference)
    {
        return self::first_string($reference, array('description_short_html', 'description_short'));
    }

    /**
     * Long description as HTML: `description_html`, else the plain
     * `description`. Output still goes through wp_kses_post().
     *
     * @param array $reference Reference from the API.
     * @return string
     */
    public static function long_html($reference)
    {
        return self::first_string($reference, array('description_html', 'description'));
    }

    /**
     * The reference's contact person from `contact`, else from the legacy
     * `seller` (which has no role). Null when there is neither.
     *
     * @param array $reference Reference from the API.
     * @return array{name: ?string, role: ?string, email: ?string, phone: ?string}|null
     */
    public static function contact($reference)
    {
        if (!empty($reference['contact']) && is_array($reference['contact'])) {
            $source = $reference['contact'];
        } elseif (!empty($reference['seller']) && is_array($reference['seller'])) {
            $source = $reference['seller'];
            unset($source['role']);
        } else {
            return null;
        }

        $contact = array();
        foreach (array('name', 'role', 'email', 'phone') as $key) {
            $contact[$key] = (isset($source[$key]) && is_scalar($source[$key]) && '' !== (string) $source[$key])
                ? (string) $source[$key]
                : null;
        }

        return $contact;
    }

    /**
     * Review text in the served language: the translation when the review
     * was written in another language and a translation exists, else the
     * original text.
     *
     * @param array  $review   Review from the API.
     * @param string $language Served language code.
     * @return string
     */
    public static function review_text($review, $language)
    {
        $text = isset($review['text']) && is_scalar($review['text']) ? (string) $review['text'] : '';
        $original = isset($review['language']) ? (string) $review['language'] : '';

        if ('' !== $language && $original !== $language
            && isset($review['translations'][$language])
            && is_scalar($review['translations'][$language])
            && '' !== (string) $review['translations'][$language]
        ) {
            return (string) $review['translations'][$language];
        }

        return $text;
    }

    /**
     * First non-empty string among the given keys.
     *
     * @param array    $data Source array.
     * @param string[] $keys Keys in order of preference.
     * @return string
     */
    private static function first_string($data, $keys)
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && '' !== (string) $data[$key]) {
                return (string) $data[$key];
            }
        }
        return '';
    }
}
