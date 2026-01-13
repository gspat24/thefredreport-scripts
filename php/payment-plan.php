<?php
/**
 * Shortcode: [fred_plan_selector]
 * - Renders your 4-row plan selector UI (like your screenshot)
 * - "Apply" redirects to /subscribe/{plan-slug}/
 * - If user is already actively subscribed to a plan, that row is DISABLED:
 *    - not clickable
 *    - radio disabled
 *    - shows "Current Plan"
 *
 * Updates (Promo Code):
 * - Adds a "Promo code" radio option with a text box
 * - Promo codes:
 *    - camtrial -> /subscribe/cam-trial/
 *    - free     -> /subscribe/30-day-free-trial-original/
 *    - 30day    -> /subscribe/30-day-free-trial/
 * - Promo plans are hidden unless user is already subscribed to them (then they appear disabled).
 *
 * Add to Code Snippets (Run everywhere) OR your child theme functions.php
 */
add_shortcode('fred_plan_selector', function () {
    // Print assets only once even if shortcode is used multiple times
    static $assets_printed = false;

    // Visible plans
    $plans = [
        [
            'slug'  => 'conference-call-service-monthly',
            'name'  => "Conference Call Service\nMonthly",
            'term'  => 'Monthly',
            'price' => '$100.00',
        ],
        [
            'slug'  => 'conference-call-service-annual',
            'name'  => "Conference Call Service\nAnnual",
            'term'  => 'Annual',
            'price' => '$1,000.00',
        ],
        [
            'slug'  => 'newsletter-service-monthly',
            'name'  => "Newsletter Service\nMonthly",
            'term'  => 'Monthly',
            'price' => '$40.00',
        ],
        [
            'slug'  => 'newsletter-service-annual',
            'name'  => "Newsletter Service\nAnnual",
            'term'  => 'Annual',
            'price' => '$400.00',
        ],
    ];

    // Promo-only plans (hidden unless current)
    // Hard-mapped to your exact slugs
    $promo_defs = [
        'camtrial' => [
            'code'  => 'camtrial',
            'slug'  => 'cam-trial',
            'name'  => "CAM Trial",
            'term'  => 'Trial',
            'price' => '$0.00',
        ],
        'free' => [
            'code'  => 'free',
            'slug'  => '30-day-free-trial-original',
            'name'  => "30 Day Free Trial\nOriginal",
            'term'  => 'Trial',
            'price' => '$0.00',
        ],
        '30day' => [
            'code'  => '30day',
            'slug'  => '30-day-free-trial',
            'name'  => "30 Day Free Trial",
            'term'  => 'Trial',
            'price' => '$0.00',
        ],
    ];

    // Determine which memberships the user is actively subscribed to (MemberPress)
    $active_membership_ids = [];
    if (is_user_logged_in() && class_exists('MeprUser')) {
        $mepr_user = new MeprUser(get_current_user_id());
        $ids = $mepr_user->active_product_subscriptions('ids'); // returns array of product IDs
        if (is_array($ids)) {
            $active_membership_ids = array_map('intval', $ids);
        }
    }

    // Map visible plan slug -> membership product ID (MemberPress Membership CPT: memberpressproduct)
    $slug_to_product_id = [];
    foreach ($plans as $p) {
        $post = get_page_by_path($p['slug'], OBJECT, 'memberpressproduct');
        if ($post && !empty($post->ID)) {
            $slug_to_product_id[$p['slug']] = (int) $post->ID;
        }
    }

    // Determine which visible plans should be disabled (current active membership)
    foreach ($plans as &$p) {
        $pid = $slug_to_product_id[$p['slug']] ?? null;
        $p['product_id'] = $pid;
        $p['is_current'] = ($pid && in_array((int)$pid, $active_membership_ids, true));
        $p['url'] = '/subscribe/' . $p['slug'] . '/';
    }
    unset($p);

    /**
     * Promo: build URL map for JS + detect if user already has promo plan.
     * Also: Only append promo plan rows to the visible list if the user is already subscribed (disabled).
     */
    $promo_urls = [];         // code => URL
    $promo_current_map = [];  // code => bool

    foreach ($promo_defs as $key => $def) {
        $promo_urls[$def['code']] = '/subscribe/' . $def['slug'] . '/';

        $post = get_page_by_path($def['slug'], OBJECT, 'memberpressproduct');
        $pid = ($post && !empty($post->ID)) ? (int)$post->ID : null;

        $is_current = ($pid && in_array($pid, $active_membership_ids, true));
        $promo_current_map[$def['code']] = (bool)$is_current;

        // Only show promo plan row if user already has it (as disabled current)
        if ($is_current) {
            $plans[] = [
                'slug'       => $def['slug'],
                'name'       => $def['name'],
                'term'       => $def['term'],
                'price'      => $def['price'],
                'product_id' => $pid,
                'is_current' => true,
                'url'        => '/subscribe/' . $def['slug'] . '/',
            ];
        }
    }

    // Choose default selected plan = first NOT current; otherwise first plan
    $default_slug = null;
    foreach ($plans as $p) {
        if (empty($p['is_current'])) {
            $default_slug = $p['slug'];
            break;
        }
    }
    if ($default_slug === null && !empty($plans)) {
        $default_slug = $plans[0]['slug'];
    }

    // Prepare promo map payloads for JS
    $promo_map_json = wp_json_encode($promo_urls ?: new stdClass());
    $promo_current_json = wp_json_encode($promo_current_map ?: new stdClass());

    ob_start();

    if (!$assets_printed) {
        $assets_printed = true;
?>
        <style>
            .fred-plans {
                max-width: 980px;
                margin: 0 auto;
                padding: 10px 16px 40px;
                font-family: inherit
            }

            .fred-title {
                text-align: center;
                font-size: 44px;
                line-height: 1.1;
                margin: 10px 0 8px;
                font-weight: 800
            }

            .fred-subtitle {
                text-align: center;
                margin: 0 0 28px;
                color: #222
            }

            .fred-list {
                display: flex;
                flex-direction: column;
                gap: 26px
            }

            .fred-row {
                display: grid;
                grid-template-columns: 1.35fr 1fr 1fr 90px;
                align-items: center;
                background: #fff;
                border: 1px solid #ececec;
                border-radius: 14px;
                padding: 26px 26px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, .05);
                cursor: pointer;
                transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease, opacity .15s ease;
            }

            .fred-row:hover {
                border-color: #dcdcdc;
                box-shadow: 0 14px 36px rgba(0, 0, 0, .08);
                transform: translateY(-1px)
            }

            .fred-col {
                padding: 0 26px
            }

            .fred-col:first-child {
                padding-left: 0
            }

            .fred-col:last-child {
                padding-right: 0
            }

            .fred-term,
            .fred-price,
            .fred-radio {
                border-left: 1px solid #ededed
            }

            .fred-plan {
                font-size: 22px;
                font-weight: 700;
                line-height: 1.25;
                text-align: center;
                color: #111;
                white-space: pre-line
            }

            .fred-term {
                font-size: 22px;
                font-weight: 500;
                text-align: center;
                color: #111
            }

            .fred-price {
                font-size: 22px;
                font-weight: 900;
                text-align: center;
                color: #111
            }

            .fred-radio {
                display: flex;
                justify-content: center;
                gap: 10px;
                align-items: center
            }

            .fred-radio input[type="radio"] {
                width: 18px;
                height: 18px;
                accent-color: #1a73e8;
                margin: 0
            }

            .fred-current-badge {
                display: inline-block;
                font-size: 12px;
                font-weight: 800;
                border: 1px solid #c7c7c7;
                border-radius: 999px;
                padding: 4px 10px;
                color: #333;
                background: #f7f7f7;
                white-space: nowrap;
                margin-right: 1rem;
            }

            /* Disabled/current row */
            .fred-row.is-current {
                opacity: .55;
                cursor: not-allowed;
                transform: none !important;
                box-shadow: 0 8px 22px rgba(0, 0, 0, .04);
            }

            .fred-row.is-current:hover {
                border-color: #ececec
            }

            .fred-actions {
                display: flex;
                justify-content: center;
                margin-top: 26px
            }

            /* Apply button */
            .fred-apply {
                background-color: var(--accent);
                color: #fff;
                border: none;
                padding: 14px 38px;
                border-radius: 14px;
                font-weight: 800;
                font-size: 16px;
                cursor: pointer;
                transition:
                    box-shadow .2s ease,
                    transform .2s ease,
                    background-color .2s ease;
            }

            /* Hover effect */
            .fred-apply:hover {
                box-shadow: 0 14px 32px rgba(0, 0, 0, .18);
                transform: translateY(-2px);
                background-color: var(--accent);
            }

            /* Disabled state */
            .fred-apply[disabled] {
                opacity: .55;
                cursor: not-allowed;
                box-shadow: none;
                transform: none;
            }

            /* Promo UI */
            .fred-promo-wrap {
                display: flex;
                flex-direction: column;
                gap: 10px;
                width: 100%;
                max-width: 560px;
                margin: 0 auto;
            }

            .fred-promo-label {
                text-align: center;
                font-size: 16px;
                font-weight: 800;
                color: #111;
            }

            .fred-promo-radio {
                visibility: hidden;
            }

            .fred-promo-input-row {
                display: flex;
                gap: 10px;
                justify-content: center;
                align-items: center;
            }

            .fred-promo-input {
                width: 100%;
                max-width: 320px;
                border: 1px solid #d7d7d7;
                border-radius: 12px;
                padding: 12px 14px;
                font-size: 16px;
                outline: none;
            }

            .fred-promo-input:focus {
                border-color: var(--accent);
                box-shadow: 0 0 0 3px rgba(0, 0, 0, .06);
            }

            .fred-promo-error {
                display: none;
                color: #b00020;
                font-weight: 800;
                text-align: center;
                font-size: 14px;
            }

            .fred-promo-error.is-visible {
                display: block;
            }

            @media (max-width:860px) {
                .fred-title {
                    font-size: 34px
                }

                .fred-row {
                    grid-template-columns: 1fr 1fr;
                    gap: 12px;
                    padding: 18px
                }

                .fred-term,
                .fred-price,
                .fred-radio {
                    border-left: 0
                }

                .fred-col {
                    padding: 0
                }

                .fred-radio {
                    justify-content: flex-start
                }

                .fred-plan {
                    text-align: left;
                    font-size: 18px
                }

                .fred-term,
                .fred-price {
                    font-size: 18px;
                    text-align: left
                }

                /* Promo row on mobile */
                .fred-promo-input-row {
                    justify-content: flex-start;
                }
                .fred-promo-wrap {
                    max-width: 100%;
                }
                .fred-promo-input {
                    max-width: none;
                }
            }
        </style>

        <script>
            (function() {
                function normCode(v) {
                    return (v || '').toString().trim().toLowerCase();
                }

                function initFredPlanSelector(root) {
                    if (!root || root.dataset.fredInit === "1") return;
                    root.dataset.fredInit = "1";

                    // Make clicking the row select the radio (except disabled/current)
                    root.querySelectorAll('.fred-row').forEach(function(row) {
                        row.addEventListener('click', function(e) {
                            if (row.classList.contains('is-current')) return;

                            var radio = row.querySelector('input[type="radio"][name="fred_plan"]');
                            if (!radio || radio.disabled) return;

                            radio.checked = true;
                            radio.dispatchEvent(new Event('change', { bubbles: true }));
                        });
                    });

                    var btn = root.querySelector('[data-fred-apply]');
                    if (!btn) return;

                    var promoRadio = root.querySelector('input[name="fred_plan"][value="__PROMO__"]');
                    var promoInput = root.querySelector('[data-fred-promo-input]');
                    var promoError = root.querySelector('[data-fred-promo-error]');

                    function showPromoError(msg) {
                        if (!promoError) return;
                        promoError.textContent = msg || 'Promo code is does not exist.';
                        promoError.classList.add('is-visible');
                    }

                    function clearPromoError() {
                        if (!promoError) return;
                        promoError.textContent = '';
                        promoError.classList.remove('is-visible');
                    }

                    if (promoInput) {
                        promoInput.addEventListener('input', function() {
                            clearPromoError();
                        });

                        promoInput.addEventListener('focus', function() {
                            if (promoRadio && !promoRadio.disabled) promoRadio.checked = true;
                        });

                        promoInput.addEventListener('keydown', function(e) {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                btn.click();
                            }
                        });
                    }

                    btn.addEventListener('click', function() {
                        clearPromoError();

                        var selected = root.querySelector('input[name="fred_plan"]:checked');
                        if (!selected) return;

                        // Promo option
                        if (selected.value === '__PROMO__') {
                            var code = normCode(promoInput ? promoInput.value : '');

                            var mapJson = root.getAttribute('data-fred-promo-map') || '{}';
                            var currentJson = root.getAttribute('data-fred-promo-current') || '{}';

                            var map = {};
                            var current = {};
                            try { map = JSON.parse(mapJson); } catch (e) {}
                            try { current = JSON.parse(currentJson); } catch (e) {}

                            if (!code) {
                                showPromoError('Please enter a promo code.');
                                return;
                            }

                            if (!map[code]) {
                                showPromoError('Promo code is incorrect.');
                                return;
                            }

                            if (current[code]) {
                                showPromoError('You are already registered to this promo plan.');
                                return;
                            }

                            window.location.href = map[code];
                            return;
                        }

                        // Normal plan
                        if (!selected.value) return;
                        window.location.href = selected.value;
                    });

                    // Disable Apply if no selectable plan exists
                    function refreshApplyState() {
                        var anyEnabled = !!root.querySelector('input[name="fred_plan"]:not([disabled])');
                        if (!anyEnabled) {
                            btn.disabled = true;
                            btn.textContent = 'No Available Plans';
                        }
                    }
                    refreshApplyState();
                }

                document.addEventListener('DOMContentLoaded', function() {
                    document.querySelectorAll('.fred-plans').forEach(initFredPlanSelector);
                });
            })();
        </script>
<?php
    }

    // Render HTML
?>
    <div class="fred-plans"
         data-fred-promo-map="<?php echo esc_attr($promo_map_json); ?>"
         data-fred-promo-current="<?php echo esc_attr($promo_current_json); ?>">

        <div class="fred-list" role="radiogroup" aria-label="Select a plan">
            <?php foreach ($plans as $p):
                $is_current = !empty($p['is_current']);
                $checked = (!$is_current && $p['slug'] === $default_slug);
            ?>
                <div class="fred-row <?php echo $is_current ? 'is-current' : ''; ?>" role="radio" aria-disabled="<?php echo $is_current ? 'true' : 'false'; ?>">
                    <span class="fred-col fred-plan"><?php echo esc_html($p['name']); ?></span>
                    <span class="fred-col fred-term"><?php echo esc_html($p['term']); ?></span>
                    <span class="fred-col fred-price"><?php echo esc_html($p['price']); ?></span>
                    <span class="fred-col fred-radio">
                        <input
                            type="radio"
                            name="fred_plan"
                            value="<?php echo esc_attr($p['url']); ?>"
                            <?php echo $checked ? 'checked' : ''; ?>
                            <?php echo $is_current ? 'disabled' : ''; ?>
                            aria-label="<?php echo esc_attr(str_replace("\n", ' ', $p['name'])); ?>">
                        <?php if ($is_current): ?>
                            <span class="fred-current-badge">Current Plan</span>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>

            <!-- Promo option row -->
            <div class="fred-row" role="radio" aria-disabled="false">
                <span class="fred-col" style="grid-column: 1 / -1;">
                    <div class="fred-promo-wrap">
                        <div class="fred-promo-label">Have a promo code?</div>

                        <div class="fred-promo-input-row">
                            <input type="radio" name="fred_plan" value="__PROMO__" aria-label="Use promo code" class="fred-promo-radio">
                            <input
                                type="text"
                                class="fred-promo-input"
                                data-fred-promo-input
                                placeholder="Enter promo code"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false">
                        </div>

                        <div class="fred-promo-error" data-fred-promo-error role="alert" aria-live="polite"></div>
                    </div>
                </span>
            </div>
        </div>

        <div class="fred-actions">
            <button type="button" class="fred-apply" data-fred-apply>Apply</button>
        </div>
    </div>
<?php

    return ob_get_clean();
});
