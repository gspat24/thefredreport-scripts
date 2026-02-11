<?php

/**
 * Plugin Name: MemberPress Saved Queries (Admin)
 * Description: Admin-only member query builder with saved searches, load, delete, search, and CSV export. Source of truth = MemberPress Subscriptions + Transactions (includes transaction-only members). Supports within_past.
 * Version: 2.1.0
 */

if (!defined('ABSPATH')) exit;

class Mepr_Saved_Queries_Admin
{
    const OPT_KEY = 'mepr_saved_queries_admin_v2';

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_post_mepr_sq_save', [__CLASS__, 'handle_save']);
        add_action('admin_post_mepr_sq_delete', [__CLASS__, 'handle_delete']);
        add_action('admin_post_mepr_sq_export', [__CLASS__, 'handle_export']);
        add_action('admin_head', [__CLASS__, 'admin_head_assets']);
    }

    /** ===== Admin Menu ===== */
    public static function admin_menu()
    {
        if (class_exists('MeprAppCtrl')) {
            add_submenu_page(
                'memberpress',
                'Saved Searches',
                'Saved Searches',
                'manage_options',
                'mepr-saved-queries',
                [__CLASS__, 'render_page']
            );
        } else {
            add_management_page(
                'Saved Searches',
                'Saved Searches',
                'manage_options',
                'mepr-saved-queries',
                [__CLASS__, 'render_page']
            );
        }
    }

    /** ===== Storage ===== */
    private static function get_queries()
    {
        $q = get_option(self::OPT_KEY, []);
        return is_array($q) ? $q : [];
    }

    private static function put_queries($queries)
    {
        update_option(self::OPT_KEY, $queries, false);
    }

    private static function new_id()
    {
        return 'q_' . wp_generate_uuid4();
    }

    /** ===== Helpers ===== */
    private static function is_on_plugin_page()
    {
        return is_admin()
            && isset($_GET['page'])
            && $_GET['page'] === 'mepr-saved-queries';
    }

    private static function get_memberpress_groups()
    {
        $posts = get_posts([
            'post_type'   => 'memberpressgroup',
            'numberposts' => -1,
            'post_status' => 'publish',
            'orderby'     => 'title',
            'order'       => 'ASC',
        ]);

        $opts = [];
        foreach ($posts as $p) {
            $opts[] = ['id' => (int)$p->ID, 'label' => $p->post_title];
        }
        return $opts;
    }

    private static function debug_group_storage($gid)
    {
        $gid = absint($gid);
        if (!$gid) return;

        $meta = get_post_meta($gid);
        echo '<pre style="background:#fff;border:1px solid #ccc;padding:10px;white-space:pre-wrap;">';
        echo "Group post_type: " . esc_html(get_post_type($gid)) . "\n";
        echo "Group title: " . esc_html(get_the_title($gid)) . "\n\n";
        echo "All meta keys:\n";
        foreach ($meta as $k => $v) {
            echo "- {$k}\n";
        }
        echo "\nSample meta values (first 1):\n";
        foreach ($meta as $k => $v) {
            echo "{$k} => " . esc_html(print_r($v[0] ?? null, true)) . "\n\n";
        }
        echo '</pre>';
    }

    private static function debug_mp_post_types()
    {
        global $wpdb;
        $rows = $wpdb->get_results("
    SELECT post_type, COUNT(*) c
    FROM {$wpdb->posts}
    WHERE post_type LIKE '%mepr%' OR post_type LIKE '%memberpress%' OR post_type LIKE '%mp-%'
    GROUP BY post_type
    ORDER BY c DESC
  ", ARRAY_A);

        echo '<pre style="background:#fff;border:1px solid #ccc;padding:10px;white-space:pre-wrap;">';
        echo "Candidate post types:\n" . esc_html(print_r($rows, true));
        echo '</pre>';
    }



    /**
     * Given selected group IDs, return ALL Membership/Product IDs that belong to those groups.
     * MemberPress stores the group’s memberships in post meta 'mepr_group_products' (most installs).
     * We also fallback to 'mepr_group_memberships' just in case.
     */
    private static function group_ids_to_product_ids($group_ids)
    {
        global $wpdb;

        $group_ids = array_values(array_filter(array_map('absint', (array)$group_ids)));
        if (empty($group_ids)) return [];

        $product_ids = [];

        // Membership post types seen in the wild
        $membership_post_types = ['memberpressproduct', 'mp-membership', 'mepr-product', 'memberpress_product'];

        // A) Child posts approach
        $child_posts = get_posts([
            'post_type'      => $membership_post_types,
            'post_status'    => ['publish', 'private', 'draft'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'post_parent__in' => $group_ids,
        ]);
        foreach ((array)$child_posts as $pid) {
            $pid = absint($pid);
            if ($pid) $product_ids[] = $pid;
        }

        // B) Older group-meta list approach
        foreach ($group_ids as $gid) {
            foreach (['mepr_group_products', 'mepr_group_memberships', '_mepr_group_products', '_mepr_group_memberships'] as $k) {
                $ids = get_post_meta($gid, $k, true);
                if (empty($ids)) continue;

                if (is_string($ids)) $ids = preg_split('/\s*,\s*/', $ids, -1, PREG_SPLIT_NO_EMPTY);
                if (is_array($ids)) {
                    $flat = [];
                    array_walk_recursive($ids, function ($v) use (&$flat) {
                        $flat[] = $v;
                    });
                    foreach ($flat as $pid) {
                        $pid = absint($pid);
                        if ($pid) $product_ids[] = $pid;
                    }
                } else {
                    $pid = absint($ids);
                    if ($pid) $product_ids[] = $pid;
                }
            }
        }

        // If we already found products, return now
        $product_ids = array_values(array_unique(array_filter(array_map('absint', $product_ids))));
        if (!empty($product_ids)) return $product_ids;

        // C) NEW: Membership meta points back to group id (your install likely uses this)
        // Try common meta key names first
        $common_keys = [
            '_mepr_group_id',
            'mepr_group_id',
            '_memberpress_group',
            'memberpress_group',
            '_mepr_membership_group',
            'mepr_membership_group',
            '_mepr_group',
            'mepr_group',
        ];

        foreach ($common_keys as $mk) {
            $q = get_posts([
                'post_type'      => $membership_post_types,
                'post_status'    => ['publish', 'private', 'draft'],
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => [
                    [
                        'key'     => $mk,
                        'value'   => $group_ids,
                        'compare' => 'IN',
                    ]
                ],
            ]);
            foreach ((array)$q as $pid) {
                $pid = absint($pid);
                if ($pid) $product_ids[] = $pid;
            }
            if (!empty($product_ids)) break;
        }

        // D) If still empty, brute-force: find any postmeta rows where meta_value equals the group id
        // and meta_key contains "group" + post is a membership post_type
        if (empty($product_ids)) {
            $in = implode(',', array_map('absint', $group_ids));
            $sql = "
      SELECT DISTINCT pm.post_id
      FROM {$wpdb->postmeta} pm
      INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
      WHERE p.post_type IN ('" . implode("','", array_map('esc_sql', $membership_post_types)) . "')
        AND pm.meta_value IN ({$in})
        AND pm.meta_key LIKE '%group%'
      LIMIT 5000
    ";
            $ids = $wpdb->get_col($sql);
            foreach ((array)$ids as $pid) {
                $pid = absint($pid);
                if ($pid) $product_ids[] = $pid;
            }
        }

        $product_ids = array_values(array_unique(array_filter(array_map('absint', $product_ids))));
        return $product_ids;
    }



    private static function get_subscription_statuses()
    {
        global $wpdb;
        $subs_table = $wpdb->prefix . 'mepr_subscriptions';
        $rows = $wpdb->get_col("SELECT DISTINCT status FROM {$subs_table} ORDER BY status ASC");
        $rows = array_values(array_filter(array_map('strval', (array)$rows)));
        if (empty($rows)) $rows = ['active', 'cancelled', 'suspended', 'pending'];
        return $rows;
    }

    private static function normalize_rules($rules)
    {
        if (!is_array($rules)) return [];
        $out = [];
        foreach ($rules as $r) {
            if (!is_array($r)) continue;
            $field = isset($r['field']) ? sanitize_key($r['field']) : '';
            $op    = isset($r['op']) ? sanitize_key($r['op']) : '';
            $value = $r['value'] ?? null;
            if (!$field || !$op) continue;
            $out[] = ['field' => $field, 'op' => $op, 'value' => $value];
        }
        return $out;
    }

    private static function interval_to_mysql($n, $unit)
    {
        $n = max(1, (int)$n);
        $unit = strtolower((string)$unit);
        if (!in_array($unit, ['day', 'week', 'month', 'year'], true)) $unit = 'day';
        return [$n, strtoupper($unit)];
    }

    /** ===== Computed expiry for subscriptions (fallback only) ===== */
    private static function computed_expires_sql($alias = 's0')
    {
        // MariaDB-safe: CASE returns full DATE_ADD expression per unit (unit cannot be dynamic)
        return "
      CASE
        WHEN {$alias}.limit_cycles = 1
         AND {$alias}.limit_cycles_action = 'expire'
         AND {$alias}.limit_cycles_num IS NOT NULL
         AND {$alias}.limit_cycles_num > 0
         AND {$alias}.period IS NOT NULL
         AND {$alias}.period > 0
        THEN
          CASE
            WHEN LOWER({$alias}.period_type) IN ('day','days') THEN
              DATE_ADD({$alias}.created_at, INTERVAL ({$alias}.limit_cycles_num * {$alias}.period) DAY)
            WHEN LOWER({$alias}.period_type) IN ('week','weeks') THEN
              DATE_ADD({$alias}.created_at, INTERVAL ({$alias}.limit_cycles_num * {$alias}.period) WEEK)
            WHEN LOWER({$alias}.period_type) IN ('month','months') THEN
              DATE_ADD({$alias}.created_at, INTERVAL ({$alias}.limit_cycles_num * {$alias}.period) MONTH)
            WHEN LOWER({$alias}.period_type) IN ('year','years') THEN
              DATE_ADD({$alias}.created_at, INTERVAL ({$alias}.limit_cycles_num * {$alias}.period) YEAR)
            ELSE
              DATE_ADD({$alias}.created_at, INTERVAL ({$alias}.limit_cycles_num * {$alias}.period) MONTH)
          END
        ELSE NULL
      END
    ";
    }

    /** ===== Admin Head Assets (CSS + Inline JS) ===== */
    public static function admin_head_assets()
    {
        if (!self::is_on_plugin_page()) return;

        $queries = self::get_queries();
        $load_id = isset($_GET['load']) ? sanitize_text_field($_GET['load']) : '';
        $loaded  = ($load_id && isset($queries[$load_id])) ? $queries[$load_id] : null;

        $config = [
            'loaded' => $loaded,
            'fields' => [
                // NOTE: name searches display_name + login + nicename
                'name'           => ['Name', 'text',   ['contains', 'is', 'is_not']],
                'email'          => ['Email', 'text',  ['contains', 'is', 'is_not']],
                'product_id' => ['Member Group', 'product', ['in', 'not_in', 'is', 'is_not']],
                'sub_status'     => ['Member Status (Subscription)', 'status', ['is', 'is_not']],
                'member_joined'  => ['Member Joined', 'date', ['within', 'within_past', 'before', 'after']],
                'member_expires' => ['Member Expires', 'date', ['within', 'within_past', 'before', 'after']],
                'last_txn'       => ['Last Transaction Date', 'date', ['within', 'within_past', 'before', 'after']],
                'amount'         => ['Last Transaction Amount', 'number', ['is', 'gt', 'gte', 'lt', 'lte']],
                'txn_status'     => ['Last Transaction Status', 'text', ['is', 'is_not', 'contains']],
            ],
            'productOptions' => self::get_memberpress_groups(),
            'statusOptions'  => self::get_subscription_statuses(),
        ];
?>
        <style>
            #mepr-sq-builder .mepr-sq-val select[multiple] { min-width: 320px; }
            #mepr-sq-builder .mepr-sq-val input[type="text"],
            #mepr-sq-builder .mepr-sq-val input[type="date"],
            #mepr-sq-builder .mepr-sq-val input[type="number"] { min-width: 320px; }

            .mepr-sq-toolbar {
                display: flex;
                gap: 10px;
                align-items: center;
                flex-wrap: wrap;
                margin: 12px 0;
            }
            .mepr-sq-toolbar .button { height: 34px; }

            /* Single column sections */
            .mepr-sq-section {
                background: #fff;
                border: 1px solid #dcdcde;
                border-radius: 6px;
                padding: 14px;
                margin: 14px 0;
            }
            .mepr-sq-section h2 {
                margin: 0 0 12px;
                padding: 0;
            }

            #mepr-sq-saved-panel {
                display: none;
                margin-top: 12px;
            }

            .mepr-sq-muted {
                color: #666;
                font-size: 12px;
                margin-top: 6px;
            }

            /* Make results table readable */
            .mepr-sq-results-wrap {
                overflow: auto;
                max-width: 100%;
            }
            </style>


        <script>
            window.MEPR_SQ = <?php echo wp_json_encode($config); ?>;
            (function() {
                function escHtml(s) {
                    return String(s).replace(/[&<>"']/g, m => ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    } [m]));
                }

                document.addEventListener('DOMContentLoaded', function() {
                    const tbody = document.querySelector('#mepr-sq-builder tbody');
                    if (!tbody) return;

                    const rulesInput = document.getElementById('mepr-sq-rules-json');
                    const saveRulesInput = document.getElementById('mepr-sq-save-rules-json');
                    const addBtn = document.getElementById('mepr-sq-add-rule');
                    const openSavedBtn = document.getElementById('mepr-sq-open-saved');
                    const savedPanel = document.getElementById('mepr-sq-saved-panel');

                    const FIELDS = window.MEPR_SQ.fields || {};
                    const productOptions = window.MEPR_SQ.productOptions || [];
                    const statusOptions = window.MEPR_SQ.statusOptions || [];

                    function fieldSelectHtml(selected) {
                        let html = `<select class="mepr-sq-field">`;
                        Object.keys(FIELDS).forEach(k => {
                            html += `<option value="${escHtml(k)}" ${k===selected?'selected':''}>${escHtml(FIELDS[k][0])}</option>`;
                        });
                        html += `</select>`;
                        return html;
                    }

                    function operatorSelectHtml(field, selected) {
                        const ops = (FIELDS[field] && FIELDS[field][2]) ? FIELDS[field][2] : ['contains'];
                        let html = `<select class="mepr-sq-op">`;
                        ops.forEach(op => {
                            const label = op.replace(/_/g, ' ');
                            html += `<option value="${escHtml(op)}" ${op===selected?'selected':''}>${escHtml(label)}</option>`;
                        });
                        html += `</select>`;
                        return html;
                    }

                    function withinInputHtml(val) {
                        const n = (val && typeof val === 'object' && val.n) ? parseInt(val.n, 10) : 1;
                        const unit = (val && typeof val === 'object' && val.unit) ? String(val.unit) : 'year';
                        return `
        <input class="mepr-sq-within-n" type="number" min="1" value="${isFinite(n)?n:1}" style="width:90px;" />
        <select class="mepr-sq-within-unit">
          ${['day','week','month','year'].map(u => `<option value="${u}" ${u===unit?'selected':''}>${u}</option>`).join('')}
        </select>
      `;
                    }

                    function valueInputHtml(field, op, val) {
                        const type = (FIELDS[field] && FIELDS[field][1]) ? FIELDS[field][1] : 'text';

                        if (type === 'status') {
                            let html = `<select class="mepr-sq-val">`;
                            statusOptions.forEach(s => {
                                html += `<option value="${escHtml(s)}" ${String(s)===String(val)?'selected':''}>${escHtml(s)}</option>`;
                            });
                            html += `</select>`;
                            return html;
                        }

                        if (type === 'product') {
                            const selected = Array.isArray(val) ? val.map(String) : (val ? [String(val)] : []);
                            let html = `<select class="mepr-sq-val" multiple size="4" style="min-width:320px;">`;
                            productOptions.forEach(p => {
                                const pid = String(p.id);
                                html += `<option value="${escHtml(pid)}" ${selected.includes(pid)?'selected':''}>${escHtml(p.label)}</option>`;
                            });
                            html += `</select>`;
                            return html;
                        }

                        if (type === 'date') {
                            if (op === 'within' || op === 'within_past') return withinInputHtml(val);
                            const v = val ? String(val) : '';
                            return `<input class="mepr-sq-val" type="date" value="${escHtml(v)}" />`;
                        }

                        if (type === 'number') {
                            const v = (val === null || val === undefined) ? '' : String(val);
                            return `<input class="mepr-sq-val" type="number" step="0.01" value="${escHtml(v)}" />`;
                        }

                        const v = val ? String(val) : '';
                        return `<input class="mepr-sq-val" type="text" value="${escHtml(v)}" />`;
                    }

                    function addRule(rule) {
                        const field = rule && rule.field ? rule.field : Object.keys(FIELDS)[0];
                        const op = rule && rule.op ? rule.op : (FIELDS[field] && FIELDS[field][2] ? FIELDS[field][2][0] : 'contains');
                        const value = rule ? rule.value : '';

                        const tr = document.createElement('tr');
                        tr.innerHTML = `
        <td>${fieldSelectHtml(field)}</td>
        <td class="mepr-sq-op-cell">${operatorSelectHtml(field, op)}</td>
        <td class="mepr-sq-val"></td>
        <td><button type="button" class="button mepr-sq-remove">Remove</button></td>
      `;
                        tr.querySelector('.mepr-sq-val').innerHTML = valueInputHtml(field, op, value);
                        tbody.appendChild(tr);
                    }

                    function readRules() {
                        const rules = [];
                        tbody.querySelectorAll('tr').forEach(tr => {
                            const field = tr.querySelector('.mepr-sq-field')?.value;
                            const op = tr.querySelector('.mepr-sq-op')?.value;
                            if (!field || !op) return;

                            const type = (FIELDS[field] && FIELDS[field][1]) ? FIELDS[field][1] : 'text';
                            let value = null;

                            if (type === 'product') {
                                const sel = tr.querySelector('select.mepr-sq-val');
                                const vals = sel ? Array.from(sel.selectedOptions).map(o => parseInt(o.value, 10)).filter(n => isFinite(n)) : [];
                                value = vals;
                            } else if (type === 'date' && (op === 'within' || op === 'within_past')) {
                                const n = parseInt(tr.querySelector('.mepr-sq-within-n')?.value || '1', 10);
                                const unit = tr.querySelector('.mepr-sq-within-unit')?.value || 'year';
                                value = {
                                    n: isFinite(n) ? n : 1,
                                    unit: unit
                                };
                            } else {
                                const v = tr.querySelector('input.mepr-sq-val')?.value ||
                                    tr.querySelector('select.mepr-sq-val')?.value ||
                                    tr.querySelector('.mepr-sq-val input')?.value ||
                                    tr.querySelector('.mepr-sq-val select')?.value ||
                                    '';
                                value = v;
                            }

                            rules.push({
                                field,
                                op,
                                value
                            });
                        });
                        return rules;
                    }

                    function syncHidden() {
                        const json = JSON.stringify(readRules());
                        if (rulesInput) rulesInput.value = json;
                        if (saveRulesInput) saveRulesInput.value = json;
                    }

                    addBtn?.addEventListener('click', function() {
                        addRule();
                        syncHidden();
                    });

                    tbody.addEventListener('click', function(e) {
                        if (e.target && e.target.classList.contains('mepr-sq-remove')) {
                            e.preventDefault();
                            e.target.closest('tr')?.remove();
                            syncHidden();
                        }
                    });

                    tbody.addEventListener('change', function(e) {
                        const tr = e.target.closest('tr');
                        if (!tr) return;

                        if (e.target.classList.contains('mepr-sq-field')) {
                            const field = tr.querySelector('.mepr-sq-field').value;
                            tr.querySelector('.mepr-sq-op-cell').innerHTML = operatorSelectHtml(field, null);
                            const op = tr.querySelector('.mepr-sq-op').value;
                            tr.querySelector('.mepr-sq-val').innerHTML = valueInputHtml(field, op, '');
                            syncHidden();
                            return;
                        }

                        if (e.target.classList.contains('mepr-sq-op')) {
                            const field = tr.querySelector('.mepr-sq-field').value;
                            const op = tr.querySelector('.mepr-sq-op').value;
                            tr.querySelector('.mepr-sq-val').innerHTML = valueInputHtml(field, op, '');
                            syncHidden();
                            return;
                        }

                        syncHidden();
                    });

                    tbody.addEventListener('input', function() {
                        syncHidden();
                    });

                    openSavedBtn?.addEventListener('click', function() {
                        if (!savedPanel) return;
                        savedPanel.style.display = (!savedPanel.style.display || savedPanel.style.display === 'none') ? 'block' : 'none';
                    });

                    tbody.innerHTML = '';
                    if (window.MEPR_SQ.loaded && Array.isArray(window.MEPR_SQ.loaded.rules) && window.MEPR_SQ.loaded.rules.length) {
                        window.MEPR_SQ.loaded.rules.forEach(r => addRule(r));
                    } else {
                        addRule();
                    }
                    syncHidden();
                });
            })();
        </script>
<?php
    }

    /** ===== Render Page ===== */
    public static function render_page()
    {
        if (!current_user_can('manage_options')) wp_die('Not allowed.');

        $queries = self::get_queries();
        $load_id = isset($_GET['load']) ? sanitize_text_field($_GET['load']) : '';
        $do      = isset($_GET['do']) ? sanitize_key($_GET['do']) : '';
        $rules_json = isset($_GET['rules_json']) ? wp_unslash($_GET['rules_json']) : '';

        $active_rules = [];
        $active_name  = '';

        if ($load_id && isset($queries[$load_id]) && empty($rules_json)) {
            $active_rules = self::normalize_rules($queries[$load_id]['rules'] ?? []);
            $active_name  = $queries[$load_id]['name'] ?? '';
        } elseif (!empty($rules_json)) {
            // robust decode
            $raw = wp_unslash($rules_json);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) $decoded = json_decode(rawurldecode($raw), true);
            if (!is_array($decoded)) $decoded = json_decode(trim($raw, "\"'"), true);
            $active_rules = self::normalize_rules(is_array($decoded) ? $decoded : []);
            $active_name  = $load_id && isset($queries[$load_id]) ? ($queries[$load_id]['name'] ?? '') : '';
        }

        $did_search = ($do === 'search');
        $results = $did_search ? self::run_member_query_by_rules($active_rules) : [];

        if (!empty($_GET['msg'])) {
            $msg = sanitize_text_field($_GET['msg']);
            echo '<div class="notice notice-success"><p>' . esc_html($msg) . '</p></div>';
        }

        echo '<div class="wrap">';
        echo '<h1>Member Search</h1>';

        if (!empty($_GET['msg'])) {
        $msg = sanitize_text_field($_GET['msg']);
        echo '<div class="notice notice-success"><p>' . esc_html($msg) . '</p></div>';
        }

        $base = admin_url('admin.php?page=mepr-saved-queries');
        $action_url = admin_url('admin.php');

        /** ===== Section: Build Search ===== */
        echo '<div class="mepr-sq-section">';
        echo '<h2>Build Search</h2>';

        echo '<form method="get" action="' . esc_url($action_url) . '">';
        echo '<input type="hidden" name="page" value="mepr-saved-queries" />';
        echo '<input type="hidden" name="do" value="search" />';
        if ($load_id) echo '<input type="hidden" name="load" value="' . esc_attr($load_id) . '" />';

        echo '<table class="widefat striped" id="mepr-sq-builder">';
        echo '<thead><tr><th style="width:240px;">Search by</th><th style="width:160px;">Operator</th><th>Value</th><th style="width:110px;">Remove</th></tr></thead>';
        echo '<tbody></tbody></table>';

        echo '<div class="mepr-sq-toolbar">';
        echo '<button type="button" class="button" id="mepr-sq-add-rule">Add</button>';
        echo '<button type="submit" class="button button-primary">Search</button>';
        echo '<a class="button" href="' . esc_url($base) . '">New Search</a>';
        echo '<button type="button" class="button" id="mepr-sq-open-saved">Saved Searches</button>';
        echo '</div>';

        echo '<input type="hidden" name="rules_json" id="mepr-sq-rules-json" value="" />';
        echo '<p class="mepr-sq-muted"><strong>within</strong> = next N units. <strong>within past</strong> = previous N units ending now.</p>';
        echo '</form>';

        echo '</div>';

        /** ===== Section: Results ===== */
        echo '<div class="mepr-sq-section">';
        echo '<h2>Results</h2>';

        if ($did_search) {
        $title = $active_name ? ('Search: ' . $active_name) : 'Search results';
        echo '<p><strong>' . esc_html($title) . '</strong></p>';

        // Total entries (you asked for this)
        echo '<p><strong>Total entries:</strong> ' . esc_html(count($results)) . '</p>';

        $export_url = admin_url('admin-post.php?action=mepr_sq_export');
        $export_url = add_query_arg([
            'load' => $load_id ? $load_id : '',
            'rules_json' => rawurlencode(wp_json_encode($active_rules)),
        ], $export_url);
        $export_url = wp_nonce_url($export_url, 'mepr_sq_export');

        echo '<p><a class="button button-primary" href="' . esc_url($export_url) . '">Export CSV</a></p>';

        echo '<div class="mepr-sq-results-wrap">';
        self::render_results_table($results);
        echo '</div>';
        } else {
        echo '<p class="mepr-sq-muted">Build filters above, click <strong>Search</strong>, then export as CSV.</p>';
        }

        echo '</div>';

        /** ===== Section: Save Search ===== */
        echo '<div class="mepr-sq-section">';
        echo '<h2>Save This Search</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mepr_sq_save" />';
        wp_nonce_field('mepr_sq_save');
        echo '<input type="text" name="name" class="regular-text" placeholder="Saved search name" required style="max-width:420px;" /> ';
        echo '<input type="hidden" name="id" value="' . esc_attr($load_id) . '" />';
        echo '<input type="hidden" name="rules_json" id="mepr-sq-save-rules-json" value="" />';
        echo '<button class="button button-primary" type="submit">Save Search</button> ';
        echo '<span class="mepr-sq-muted">If you loaded a saved search, Save will update it.</span>';
        echo '</form>';
        echo '</div>';

        /** ===== Section: Saved Searches (collapsible) ===== */
        echo '<div class="mepr-sq-section">';
        echo '<h2 style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0;">';
        echo '<span>Saved Searches</span>';
        echo '</h2>';

        echo '<div id="mepr-sq-saved-panel">';
        self::render_list($queries);
        echo '</div>';

        echo '</div>';

        echo '</div>'; // wrap

        echo '</div>';
    }

    private static function render_list($queries)
    {
        $base = admin_url('admin.php?page=mepr-saved-queries');

        echo '<table class="widefat striped">';
        echo '<thead><tr><th>Query Name</th><th style="width:120px;">Load</th><th style="width:120px;">Delete</th></tr></thead><tbody>';

        if (empty($queries)) {
            echo '<tr><td colspan="3">No saved searches yet.</td></tr>';
        } else {
            foreach ($queries as $id => $q) {
                $load_url = $base . '&load=' . rawurlencode($id);
                $del_url  = admin_url('admin-post.php?action=mepr_sq_delete&id=' . rawurlencode($id));
                $del_url  = wp_nonce_url($del_url, 'mepr_sq_delete_' . $id);

                echo '<tr>';
                echo '<td>' . esc_html($q['name'] ?? '(untitled)') . '</td>';
                echo '<td><a href="' . esc_url($load_url) . '">Load</a></td>';
                echo '<td><a href="' . esc_url($del_url) . '" onclick="return confirm(\'Delete this saved search?\')">Delete</a></td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
    }

    /** ===== CRUD ===== */
    public static function handle_save()
    {
        if (!current_user_can('manage_options')) wp_die('Not allowed.');
        check_admin_referer('mepr_sq_save');

        $queries = self::get_queries();

        $incoming_id = !empty($_POST['id']) ? sanitize_text_field($_POST['id']) : '';
        $id = ($incoming_id && isset($queries[$incoming_id])) ? $incoming_id : self::new_id();

        $rules_json = isset($_POST['rules_json']) ? wp_unslash($_POST['rules_json']) : '[]';
        $decoded = json_decode($rules_json, true);
        if (!is_array($decoded)) $decoded = json_decode(rawurldecode($rules_json), true);

        $queries[$id] = [
            'id'    => $id,
            'name'  => sanitize_text_field($_POST['name'] ?? ''),
            'rules' => self::normalize_rules(is_array($decoded) ? $decoded : []),
        ];

        self::put_queries($queries);

        wp_redirect(admin_url('admin.php?page=mepr-saved-queries&load=' . rawurlencode($id) . '&msg=' . rawurlencode('Saved')));
        exit;
    }

    public static function handle_delete()
    {
        if (!current_user_can('manage_options')) wp_die('Not allowed.');
        $id = isset($_GET['id']) ? sanitize_text_field($_GET['id']) : '';
        if (!$id) wp_die('Missing id');
        check_admin_referer('mepr_sq_delete_' . $id);

        $queries = self::get_queries();
        unset($queries[$id]);
        self::put_queries($queries);

        wp_redirect(admin_url('admin.php?page=mepr-saved-queries&msg=' . rawurlencode('Deleted')));
        exit;
    }

    /** ===== Filters ===== */
    private static function apply_text_filter(&$where, &$params, $col, $op, $value, $wpdb)
    {
        $val = is_array($value) ? '' : trim((string)$value);
        if ($val === '' && $op !== 'is' && $op !== 'is_not') return;

        switch ($op) {
            case 'contains': {
                    $v = strtolower(trim($val));
                    $where[] = "LOWER({$col}) LIKE %s";
                    $params[] = '%' . $wpdb->esc_like($v) . '%';
                    break;
                }
            case 'is':
                $where[] = "{$col} = %s";
                $params[] = $val;
                break;
            case 'is_not':
                $where[] = "({$col} <> %s OR {$col} IS NULL)";
                $params[] = $val;
                break;
            default: {
                    $v = strtolower(trim($val));
                    $where[] = "LOWER({$col}) LIKE %s";
                    $params[] = '%' . $wpdb->esc_like($v) . '%';
                    break;
                }
        }
    }

    private static function apply_text_filter_multi(&$where, &$params, $cols, $op, $value, $wpdb)
    {
        $val = is_array($value) ? '' : trim((string)$value);
        if ($val === '' && $op !== 'is' && $op !== 'is_not') return;
        $cols = array_values(array_filter((array)$cols));
        if (empty($cols)) return;

        if ($op === 'contains') {
            $v = strtolower(trim($val));
            $parts = [];
            foreach ($cols as $c) {
                $parts[] = "LOWER($c) LIKE %s";
                $params[] = '%' . $wpdb->esc_like($v) . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
            return;
        }

        if ($op === 'is') {
            $parts = [];
            foreach ($cols as $c) {
                $parts[] = "$c = %s";
                $params[] = $val;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
            return;
        }

        if ($op === 'is_not') {
            $parts = [];
            foreach ($cols as $c) {
                $parts[] = "($c <> %s OR $c IS NULL)";
                $params[] = $val;
            }
            $where[] = '(' . implode(' AND ', $parts) . ')';
            return;
        }

        // fallback contains
        $v = strtolower(trim($val));
        $parts = [];
        foreach ($cols as $c) {
            $parts[] = "LOWER($c) LIKE %s";
            $params[] = '%' . $wpdb->esc_like($v) . '%';
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    private static function apply_in_filter(&$where, &$params, $col, $op, $value)
    {
        $vals = [];
        if (is_array($value)) {
            $vals = array_values(array_filter(array_map('absint', $value)));
        } else {
            $v = absint($value);
            if ($v) $vals = [$v];
        }
        if (empty($vals)) return;

        // If multiple selected and operator is is/is_not, treat as IN/NOT IN
        if (count($vals) > 1 && $op === 'is') $op = 'in';
        if (count($vals) > 1 && $op === 'is_not') $op = 'not_in';

        $placeholders = implode(',', array_fill(0, count($vals), '%d'));

        switch ($op) {
            case 'not_in':
                $where[] = "{$col} NOT IN ({$placeholders})";
                foreach ($vals as $v) $params[] = $v;
                break;

            case 'is':
                $where[] = "{$col} = %d";
                $params[] = $vals[0];
                break;

            case 'is_not':
                $where[] = "{$col} <> %d";
                $params[] = $vals[0];
                break;

            case 'in':
            default:
                $where[] = "{$col} IN ({$placeholders})";
                foreach ($vals as $v) $params[] = $v;
                break;
        }
    }


    private static function apply_date_filter(&$where, &$params, $col, $op, $value)
    {
        switch ($op) {
            case 'within': {
                    $n = 1;
                    $unit = 'YEAR';
                    if (is_array($value)) [$n, $unit] = self::interval_to_mysql($value['n'] ?? 1, $value['unit'] ?? 'year');
                    $where[] = "({$col} IS NOT NULL AND {$col} >= NOW() AND {$col} <= DATE_ADD(NOW(), INTERVAL {$n} {$unit}))";
                    break;
                }
            case 'within_past': {
                    $n = 1;
                    $unit = 'YEAR';
                    if (is_array($value)) [$n, $unit] = self::interval_to_mysql($value['n'] ?? 1, $value['unit'] ?? 'year');
                    $where[] = "({$col} IS NOT NULL AND {$col} >= DATE_SUB(NOW(), INTERVAL {$n} {$unit}) AND {$col} <= NOW())";
                    break;
                }
            case 'before': {
                    $d = is_array($value) ? '' : trim((string)$value);
                    if ($d === '') return;
                    $where[] = "({$col} IS NOT NULL AND {$col} < %s)";
                    $params[] = $d . ' 23:59:59';
                    break;
                }
            case 'after': {
                    $d = is_array($value) ? '' : trim((string)$value);
                    if ($d === '') return;
                    $where[] = "({$col} IS NOT NULL AND {$col} > %s)";
                    $params[] = $d . ' 00:00:00';
                    break;
                }
        }
    }

    private static function apply_number_filter(&$where, &$params, $col, $op, $value)
    {
        if ($value === null || $value === '') return;
        $num = (float)$value;
        switch ($op) {
            case 'is':
                $where[] = "{$col} = %f";
                $params[] = $num;
                break;
            case 'gt':
                $where[] = "{$col} > %f";
                $params[] = $num;
                break;
            case 'gte':
                $where[] = "{$col} >= %f";
                $params[] = $num;
                break;
            case 'lt':
                $where[] = "{$col} < %f";
                $params[] = $num;
                break;
            case 'lte':
                $where[] = "{$col} <= %f";
                $params[] = $num;
                break;
            default:
                $where[] = "{$col} = %f";
                $params[] = $num;
                break;
        }
    }

    /** ===== Query Runner (Subscriptions + Transaction-only) ===== */
    private static function run_member_query_by_rules($rules)
    {
        global $wpdb;

        $subs_table  = $wpdb->prefix . 'mepr_subscriptions';
        $txn_table   = $wpdb->prefix . 'mepr_transactions';
        $users_table = $wpdb->users;

        // Latest transaction per subscription (includes expires_at)
        $latest_txn_sql = "
        SELECT t1.*
        FROM {$txn_table} t1
        INNER JOIN (
            SELECT subscription_id, MAX(created_at) AS max_created_at
            FROM {$txn_table}
            WHERE subscription_id IS NOT NULL AND subscription_id <> 0
            GROUP BY subscription_id
        ) t2
        ON t1.subscription_id = t2.subscription_id
        AND t1.created_at = t2.max_created_at
        ";

        // Fallback computed expiry for subscription row (only if no txn expires_at)
        $expires_expr = self::computed_expires_sql('s0');

        // Optional memberships table (captures access that exists without subscription/transaction)
        $memberships_table = $wpdb->prefix . 'mepr_memberships';
        $has_memberships_table = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $memberships_table)) === $memberships_table);

        $membership_only_union = '';
        if ($has_memberships_table) {
            // IMPORTANT:
            // - We exclude any user+product that already has a subscription row OR any transaction row
            //   so we don't duplicate “subscription” / “transaction_only” sources.
            // - Column names assumed: user_id, product_id, created_at, expires_at, status.
            //   (These are standard for MemberPress installs.)
            $membership_only_union = "
              UNION ALL
              (
                SELECT
                  'membership_only' AS source_type,
                  NULL AS subscription_id,
                  m.user_id AS user_id,
                  m.product_id AS product_id,
                  COALESCE(NULLIF(m.status,''), 'membership_only') AS subscription_status,
                  m.created_at AS started_at,
                  m.expires_at AS expires_at,
                  NULL AS last_txn_at,
                  NULL AS last_txn_amount,
                  NULL AS last_txn_status
                FROM {$memberships_table} m
                WHERE NOT EXISTS (
                  SELECT 1 FROM {$subs_table} s
                  WHERE s.user_id = m.user_id AND s.product_id = m.product_id
                )
                AND NOT EXISTS (
                  SELECT 1 FROM {$txn_table} t
                  WHERE t.user_id = m.user_id AND t.product_id = m.product_id
                )
              )
            ";
        }

        // ACCESS TABLE:
        // A) subscriptions + their latest txn (if any)
        // B) transaction-only rows (subscription_id is null/0)
        // C) membership-only rows (no subscription + no transaction)
        $access_sql = "
            (
                SELECT
                'subscription' AS source_type,
                s0.subscr_id AS subscription_ref,
                lt.id AS last_txn_id,
                s0.gateway AS payment_gateway,
                s0.user_id AS user_id,
                s0.product_id AS product_id,
                s0.status AS subscription_status,
                s0.status AS effective_status,
                s0.created_at AS started_at,
                COALESCE(
                    lt.expires_at,
                    CASE
                    WHEN s0.limit_cycles = 1
                    AND s0.limit_cycles_action = 'expire'
                    AND s0.limit_cycles_num IS NOT NULL
                    AND s0.limit_cycles_num > 0
                    AND s0.period IS NOT NULL
                    AND s0.period > 0
                    THEN
                        CASE
                        WHEN LOWER(s0.period_type) IN ('day','days') THEN
                            DATE_ADD(s0.created_at, INTERVAL (s0.limit_cycles_num * s0.period) DAY)
                        WHEN LOWER(s0.period_type) IN ('week','weeks') THEN
                            DATE_ADD(s0.created_at, INTERVAL (s0.limit_cycles_num * s0.period) WEEK)
                        WHEN LOWER(s0.period_type) IN ('month','months') THEN
                            DATE_ADD(s0.created_at, INTERVAL (s0.limit_cycles_num * s0.period) MONTH)
                        WHEN LOWER(s0.period_type) IN ('year','years') THEN
                            DATE_ADD(s0.created_at, INTERVAL (s0.limit_cycles_num * s0.period) YEAR)
                        ELSE
                            DATE_ADD(s0.created_at, INTERVAL (s0.limit_cycles_num * s0.period) MONTH)
                        END
                    ELSE NULL
                    END
                ) AS expires_at,
                lt.created_at AS last_txn_at,
                lt.amount AS last_txn_amount,
                lt.status AS last_txn_status
                FROM wp_mepr_subscriptions s0
                LEFT JOIN ( {$latest_txn_sql} ) lt ON lt.subscription_id = s0.id
            )
            UNION ALL
            (
                SELECT
                'transaction_only' AS source_type,
                NULL AS subscription_ref,
                t.id AS last_txn_id,
                t.gateway AS payment_gateway,
                t.user_id AS user_id,
                t.product_id AS product_id,
                'transaction_only' AS subscription_status,
                CASE
                    WHEN t.expires_at IS NULL OR t.expires_at >= NOW()
                    THEN 'active'
                    ELSE 'expired'
                END AS effective_status,
                t.created_at AS started_at,
                t.expires_at AS expires_at,
                t.created_at AS last_txn_at,
                t.amount AS last_txn_amount,
                t.status AS last_txn_status
                FROM wp_mepr_transactions t
                WHERE (t.subscription_id IS NULL OR t.subscription_id = 0)
            )
            UNION ALL
            (
                SELECT
                'orphaned_transaction' AS source_type,
                NULL AS subscription_ref,
                t.id AS last_txn_id,
                t.gateway AS payment_gateway,
                t.user_id AS user_id,
                t.product_id AS product_id,
                'orphaned_transaction' AS subscription_status,
                CASE
                    WHEN t.expires_at IS NULL OR t.expires_at >= NOW()
                    THEN 'active'
                    ELSE 'expired'
                END AS effective_status,
                t.created_at AS started_at,
                t.expires_at AS expires_at,
                t.created_at AS last_txn_at,
                t.amount AS last_txn_amount,
                t.status AS last_txn_status
                FROM wp_mepr_transactions t
                LEFT JOIN wp_mepr_subscriptions s ON s.id = t.subscription_id
                WHERE t.subscription_id IS NOT NULL
                AND t.subscription_id <> 0
                AND s.id IS NULL
            )
            ";

        $where = [];
        $params = [];

        foreach ((array)$rules as $r) {
            $field = $r['field'] ?? '';
            $op    = $r['op'] ?? '';
            $value = $r['value'] ?? null;

            switch ($field) {
                case 'email':
                    self::apply_text_filter($where, $params, "u.user_email", $op, $value, $wpdb);
                    break;

                case 'name':
                    // Search the 3 real wp_users name-related columns
                    self::apply_text_filter_multi(
                        $where,
                        $params,
                        ["u.display_name", "u.user_login", "u.user_nicename"],
                        $op,
                        $value,
                        $wpdb
                    );
                    break;

                case 'product_id':
                    // UI selects GROUP IDs, but DB filters need PRODUCT IDs
                    $group_ids   = is_array($value) ? $value : [$value];
                    $product_ids = self::group_ids_to_product_ids($group_ids);

                    // Debug (only when you add &debug_groups=1 to the URL)
                    if (isset($_GET['debug_groups']) && current_user_can('manage_options')) {
                        echo '<pre style="background:#fff;border:1px solid #ccc;padding:10px;white-space:pre-wrap;">';
                        echo "Group IDs:\n" . esc_html(print_r($group_ids, true)) . "\n\n";
                        echo "Mapped Product IDs:\n" . esc_html(print_r($product_ids, true)) . "\n";
                        echo '</pre>';

                        $first_gid = absint(is_array($group_ids) ? ($group_ids[0] ?? 0) : $group_ids);
                        self::debug_group_storage($first_gid);
                        self::debug_mp_post_types();
                    }

                    // If a group has no mapped products, force zero results to avoid “match everything”
                    if (empty($product_ids)) {
                        $where[] = "1=0";
                        break;
                    }

                    self::apply_in_filter($where, $params, "a.product_id", $op, $product_ids);
                    break;


                case 'sub_status':
                    self::apply_text_filter($where, $params, "a.effective_status", $op, $value, $wpdb);
                    break;

                case 'member_joined':
                    self::apply_date_filter($where, $params, "a.started_at", $op, $value);
                    break;

                case 'member_expires':
                    self::apply_date_filter($where, $params, "a.expires_at", $op, $value);
                    break;

                case 'last_txn':
                    self::apply_date_filter($where, $params, "a.last_txn_at", $op, $value);
                    break;

                case 'amount':
                    self::apply_number_filter($where, $params, "a.last_txn_amount", $op, $value);
                    break;

                case 'txn_status':
                    self::apply_text_filter($where, $params, "a.last_txn_status", $op, $value, $wpdb);
                    break;
            }
        }

        $where_sql = '';
        if (!empty($where)) $where_sql = 'WHERE ' . implode(' AND ', $where);

        $limit = 50000;

        $sql = "
            SELECT
                a.source_type,
                a.subscription_ref,
                a.last_txn_id,
                a.payment_gateway,
                a.user_id,
                a.product_id,
                a.subscription_status,
                a.started_at,
                a.expires_at,
                a.last_txn_at,
                a.last_txn_amount,
                a.last_txn_status,
                u.user_email,
                u.user_login,
                u.user_nicename,
                u.display_name,
                u.user_registered
            FROM ( {$access_sql} ) a
            INNER JOIN {$users_table} u ON u.ID = a.user_id
            {$where_sql}
            ORDER BY u.user_registered DESC, a.started_at DESC
            LIMIT %d
            ";


        $params[] = $limit;
        $prepared = $wpdb->prepare($sql, $params);
        $prepared = $wpdb->remove_placeholder_escape($prepared);

        if (isset($_GET['debug_sql']) && current_user_can('manage_options')) {
            echo '<pre style="background:#fff;border:1px solid #ccc;padding:10px;overflow:auto;">';
            echo esc_html($prepared);
            echo '</pre>';
        }

        $rows_raw = $wpdb->get_results($prepared, ARRAY_A);

        $rows = [];
        foreach ((array)$rows_raw as $r) {
            $product_title = get_the_title((int)$r['product_id']);
            $rows[] = [
                'user_id'    => (int)$r['user_id'],
                'name'       => $r['display_name'] ?: $r['user_login'],
                'email'      => $r['user_email'],
                'subscription_id' => $r['subscription_ref'] ?? '',
                'transaction_id'  => $r['last_txn_id'] ?? '',
                'payment_gateway' => $r['payment_gateway'] ?? '',
                'membership' => $product_title ? $product_title : ('Product #' . (int)$r['product_id']),
                'status'     => $r['subscription_status'],
                'registered' => $r['user_registered'] ?: '',
                'started'    => $r['started_at'] ?: '',
                'expires'    => $r['expires_at'] ?: '',
                'last_txn'   => $r['last_txn_at'] ?: '',
                'last_txn_amount' => $r['last_txn_amount'] ?? '',
                'last_txn_status' => $r['last_txn_status'] ?? '',
                'source'     => $r['source_type'],
            ];
        }

        return $rows;
    }

    private static function render_results_table($rows)
    {
        echo '<p><strong>Total entries:</strong> ' . esc_html(count($rows)) . '</p>';
        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>User ID</th><th>Name</th><th>Email</th><th>Subscription ID</th><th>Transaction ID</th><th>Gateway</th><th>Membership</th><th>Status</th><th>Registered</th><th>Started</th><th>Expires</th><th>Last Txn</th><th>Last Amount</th><th>Last Txn Status</th><th>Source</th>';
        echo '</tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="12">No results.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo '<tr>';
                echo '<td>' . esc_html($r['user_id']) . '</td>';
                echo '<td>' . esc_html($r['name']) . '</td>';
                echo '<td>' . esc_html($r['email']) . '</td>';
                echo '<td>' . esc_html($r['subscription_id'] ?? '') . '</td>';
                echo '<td>' . esc_html($r['transaction_id'] ?? '') . '</td>';
                echo '<td>' . esc_html($r['payment_gateway'] ?? '') . '</td>';
                echo '<td>' . esc_html($r['membership']) . '</td>';
                echo '<td>' . esc_html($r['status']) . '</td>';
                echo '<td>' . esc_html($r['registered']) . '</td>';
                echo '<td>' . esc_html($r['started']) . '</td>';
                echo '<td>' . esc_html($r['expires']) . '</td>';
                echo '<td>' . esc_html($r['last_txn']) . '</td>';
                echo '<td>' . esc_html($r['last_txn_amount']) . '</td>';
                echo '<td>' . esc_html($r['last_txn_status']) . '</td>';
                echo '<td>' . esc_html($r['source']) . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
    }

    /** ===== Export CSV ===== */
    public static function handle_export()
    {
        if (!current_user_can('manage_options')) wp_die('Not allowed.');
        check_admin_referer('mepr_sq_export');

        $rules = [];
        $rules_json = isset($_GET['rules_json']) ? wp_unslash($_GET['rules_json']) : '';
        if (!empty($rules_json)) {
            $raw = rawurldecode($rules_json);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) $decoded = json_decode(wp_unslash($rules_json), true);
            $rules = self::normalize_rules(is_array($decoded) ? $decoded : []);
        }

        $load_id = isset($_GET['load']) ? sanitize_text_field($_GET['load']) : '';
        if (empty($rules) && $load_id) {
            $queries = self::get_queries();
            if (isset($queries[$load_id])) $rules = self::normalize_rules($queries[$load_id]['rules'] ?? []);
        }

        $rows = self::run_member_query_by_rules($rules);

        $filename = sanitize_file_name('members-' . date('Y-m-d') . '.csv');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'user_id',
            'name',
            'email',
            'subscription_id',
            'transaction_id',
            'payment_gateway',
            'membership',
            'status',
            'registered',
            'started',
            'expires',
            'last_txn',
            'last_txn_amount',
            'last_txn_status',
            'source'
        ]);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['user_id'],
                $r['name'],
                $r['email'],
                $r['subscription_id'] ?? '',
                $r['transaction_id'] ?? '',
                $r['payment_gateway'] ?? '',
                $r['membership'],
                $r['status'],
                $r['registered'],
                $r['started'],
                $r['expires'],
                $r['last_txn'],
                $r['last_txn_amount'],
                $r['last_txn_status'],
                $r['source'],
            ]);
        }

        fclose($out);
        exit;
    }
}

Mepr_Saved_Queries_Admin::init();
