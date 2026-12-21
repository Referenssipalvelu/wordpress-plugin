<?php
/**
 * Reference Detail Template
 * 
 * This template can be overridden by copying it to your theme:
 * your-theme/refservice/reference-detail.php
 *
 * Variables in scope: $reference, $company, $wrapper_class, $company_color,
 * $company_color_text, $labels (the company's category labels, or an empty
 * array) and $language (the served language code).
 */

if (!defined('ABSPATH')) {
    exit;
}

$labels = isset($labels) && is_array($labels) ? $labels : array();
$language = isset($language) ? (string) $language : '';
$tags = RefService_Reference_Fields::tags($reference);
$category_name = RefService_Reference_Fields::category_name($tags);
$description_short = RefService_Reference_Fields::short_html($reference);
$description_long = RefService_Reference_Fields::long_html($reference);
$contact = RefService_Reference_Fields::contact($reference);
$reviews = (!empty($reference['reviews']) && is_array($reference['reviews'])) ? $reference['reviews'] : array();

// Tags grouped under the company's labels, in tag order.
$tag_groups = array();
foreach ($tags as $tag) {
    $group = $tag['group'];
    if (!isset($tag_groups[$group])) {
        if ('products' === $group) {
            $label = !empty($labels['products']) && is_string($labels['products']) ? $labels['products'] : __('Products', 'refservice-references');
        } elseif ('services' === $group) {
            $label = !empty($labels['services']) && is_string($labels['services']) ? $labels['services'] : __('Services', 'refservice-references');
        } else {
            $label = !empty($labels[$group]['title']) && is_string($labels[$group]['title']) ? $labels[$group]['title'] : '';
        }
        $tag_groups[$group] = array(
            'label' => $label,
            'names' => array(),
        );
    }
    $tag_groups[$group]['names'][] = $tag['name'];
}
?>

<div class="<?php echo esc_attr($wrapper_class); ?>" style="--refservice-color: <?php echo esc_attr($company_color); ?>; --refservice-color-text: <?php echo esc_attr($company_color_text); ?>;">
    <article class="refservice-detail-article">
        <?php if (!empty($reference['image_main_large'])) : ?>
            <div class="refservice-detail-hero">
                <img src="<?php echo esc_url($reference['image_main_large']); ?>" 
                     alt="<?php echo esc_attr($reference['name'] ?? ''); ?>"
                     class="refservice-detail-main-image">
            </div>
        <?php endif; ?>

        <header class="refservice-detail-header">
            <?php if ('' !== $category_name) : ?>
                <span class="refservice-detail-category">
                    <?php echo esc_html($category_name); ?>
                </span>
            <?php endif; ?>

            <h1 class="refservice-detail-title"><?php echo esc_html($reference['name'] ?? ''); ?></h1>

            <?php if (!empty($tag_groups)) : ?>
                <div class="refservice-detail-tags">
                    <?php foreach ($tag_groups as $group => $tag_group) : ?>
                        <div class="refservice-detail-tag-group refservice-detail-tag-group-<?php echo esc_attr($group); ?>">
                            <?php if ('' !== $tag_group['label']) : ?>
                                <span class="refservice-detail-tag-label"><?php echo esc_html($tag_group['label']); ?></span>
                            <?php endif; ?>
                            <ul class="refservice-reference-tags">
                                <?php foreach ($tag_group['names'] as $tag_name) : ?>
                                    <li class="refservice-tag refservice-tag-<?php echo esc_attr($group); ?>"><?php echo esc_html($tag_name); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($reference['customer'])) : ?>
                <div class="refservice-detail-customer">
                    <?php if (!empty($reference['customer']['image'])) : ?>
                        <img src="<?php echo esc_url($reference['customer']['image']); ?>" 
                             alt="<?php echo esc_attr($reference['customer']['name']); ?>"
                             class="refservice-detail-customer-logo">
                    <?php endif; ?>
                    <?php if (!empty($reference['customer']['name'])) : ?>
                        <span class="refservice-detail-customer-name"><?php echo esc_html($reference['customer']['name']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </header>

        <?php if ('' !== $description_short) : ?>
            <div class="refservice-detail-description refservice-detail-description-short">
                <?php echo wp_kses_post($description_short); ?>
            </div>
        <?php endif; ?>

        <?php if ('' !== $description_long) : ?>
            <div class="refservice-detail-description">
                <?php echo wp_kses_post($description_long); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($reference['images']) && is_array($reference['images'])) : ?>
            <div class="refservice-detail-gallery">
                <h2><?php esc_html_e('Gallery', 'refservice-references'); ?></h2>
                <div class="refservice-detail-gallery-grid">
                    <?php foreach ($reference['images'] as $image) : ?>
                        <figure class="refservice-detail-gallery-item">
                            <a href="<?php echo esc_url($image['url_large'] ?? $image['url']); ?>" 
                               class="refservice-detail-gallery-link"
                               data-lightbox="refservice-gallery">
                                <img src="<?php echo esc_url($image['url']); ?>" 
                                     alt="<?php echo esc_attr($image['title'] ?? ($reference['name'] ?? '')); ?>"
                                     loading="lazy">
                            </a>
                            <?php if (!empty($image['title'])) : ?>
                                <figcaption><?php echo esc_html($image['title']); ?></figcaption>
                            <?php endif; ?>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($reviews)) : ?>
            <section class="refservice-detail-reviews">
                <h2><?php esc_html_e('Reviews', 'refservice-references'); ?></h2>
                <?php foreach ($reviews as $review) : ?>
                    <?php
                    if (!is_array($review)) {
                        continue;
                    }
                    $rating = isset($review['rating']) ? max(0, min(5, (int) $review['rating'])) : 0;
                    $review_text = RefService_Reference_Fields::review_text($review, $language);
                    $author_parts = array();
                    foreach (array('name', 'title', 'company') as $author_key) {
                        if (isset($review['author'][$author_key]) && is_scalar($review['author'][$author_key]) && '' !== (string) $review['author'][$author_key]) {
                            $author_parts[] = (string) $review['author'][$author_key];
                        }
                    }
                    $given_at = isset($review['given_at']) ? (string) $review['given_at'] : '';
                    $given_at_text = RefService_Reference_Fields::format_date($given_at);
                    $verified_at = isset($review['verified']['at']) ? (string) $review['verified']['at'] : '';
                    $verified_at_text = RefService_Reference_Fields::format_date($verified_at);
                    $is_verified = !empty($review['verified']);
                    $review_number = (isset($review['number']) && is_scalar($review['number'])) ? (string) $review['number'] : '';
                    $level = isset($review['level']) ? (int) $review['level'] : 0;
                    ?>
                    <article class="refservice-review<?php echo $level > 0 ? ' refservice-review-level-' . esc_attr($level) : ''; ?>">
                        <?php if ($rating > 0) : ?>
                            <div class="refservice-review-stars" role="img" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: rating from 1 to 5 */ __('Rating: %d out of 5', 'refservice-references'), $rating)); ?>">
                                <span class="refservice-review-star-filled" aria-hidden="true"><?php echo esc_html(str_repeat('★', $rating)); ?></span><span class="refservice-review-star-empty" aria-hidden="true"><?php echo esc_html(str_repeat('☆', 5 - $rating)); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ('' !== $review_text) : ?>
                            <blockquote class="refservice-review-text">
                                <p><?php echo nl2br(esc_html($review_text)); ?></p>
                            </blockquote>
                        <?php endif; ?>
                        <?php if (!empty($author_parts)) : ?>
                            <p class="refservice-review-author"><?php echo esc_html(implode(', ', $author_parts)); ?></p>
                        <?php endif; ?>
                        <?php if ('' !== $given_at_text || $is_verified || '' !== $review_number) : ?>
                            <p class="refservice-review-meta">
                                <?php if ('' !== $given_at_text) : ?>
                                    <time class="refservice-review-date" datetime="<?php echo esc_attr($given_at); ?>"><?php echo esc_html($given_at_text); ?></time>
                                <?php endif; ?>
                                <?php if ($is_verified) : ?>
                                    <span class="refservice-review-verified">
                                        <?php esc_html_e('Verified', 'refservice-references'); ?>
                                        <?php if ('' !== $verified_at_text) : ?>
                                            <time datetime="<?php echo esc_attr($verified_at); ?>"><?php echo esc_html($verified_at_text); ?></time>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ('' !== $review_number) : ?>
                                    <small class="refservice-review-number"><?php echo esc_html($review_number); ?></small>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if (!empty($contact)) : ?>
            <div class="refservice-detail-seller refservice-detail-contact">
                <h2><?php esc_html_e('Contact', 'refservice-references'); ?></h2>
                <?php if (!empty($contact['name'])) : ?>
                    <p><strong><?php echo esc_html($contact['name']); ?></strong></p>
                <?php endif; ?>
                <?php if (!empty($contact['role'])) : ?>
                    <p class="refservice-detail-contact-role"><?php echo esc_html($contact['role']); ?></p>
                <?php endif; ?>
                <?php if (!empty($contact['email'])) : ?>
                    <p><a href="mailto:<?php echo esc_attr($contact['email']); ?>"><?php echo esc_html($contact['email']); ?></a></p>
                <?php endif; ?>
                <?php if (!empty($contact['phone'])) : ?>
                    <p><a href="tel:<?php echo esc_attr($contact['phone']); ?>"><?php echo esc_html($contact['phone']); ?></a></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <footer class="refservice-detail-footer">
            <?php if (!empty($reference['delivery_month']) && !empty($reference['delivery_year'])) : ?>
                <time datetime="<?php echo esc_attr($reference['delivery_year'] . '-' . str_pad($reference['delivery_month'], 2, '0', STR_PAD_LEFT)); ?>">
                    <?php
                    echo esc_html(date_i18n('F Y', mktime(0, 0, 0, (int) $reference['delivery_month'], 1, (int) $reference['delivery_year'])));
                    ?>
                </time>
            <?php endif; ?>
        </footer>
    </article>
</div>

