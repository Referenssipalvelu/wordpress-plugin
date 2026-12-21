<?php
/**
 * Site-wide budget of upstream list requests caused by visitor parameters
 * (search, filters, sort, paging) that miss the cache.
 *
 * One counter per minute in a transient, with no IP detection, so it works
 * the same behind proxies and CDNs. The default of 60 a minute is half the
 * API key's 120, so owner-configured lists and detail pages keep headroom.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RefService_Visitor_Budget
{
    /**
     * Uncached visitor requests allowed per minute (filter refservice_visitor_budget).
     */
    const DEFAULT_LIMIT = 60;

    /**
     * Lifetime of a minute's counter, in seconds.
     */
    const COUNTER_TTL = 120;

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
    }

    /**
     * Count one uncached visitor request against this minute's budget.
     *
     * @return bool True when the request may go upstream, false when the
     *              budget for this minute is spent.
     */
    public function try_spend(): bool
    {
        $limit = (int) apply_filters('refservice_visitor_budget', self::DEFAULT_LIMIT);
        $key = 'refservice_budget_' . gmdate('YmdHi');
        $used = (int) get_transient($key);
        if ($used >= $limit) {
            return false;
        }
        set_transient($key, $used + 1, self::COUNTER_TTL);
        return true;
    }
}
