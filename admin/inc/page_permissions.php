<?php
// ============================================================
// admin/inc/page_permissions.php
// ------------------------------------------------------------
// Single source of truth for admin page -> permission mapping.
//
// Every admin page declares its access requirement BEFORE
// including inc/auth_check.php, which reads this map when the
// page does not set $requiredPermission explicitly.
//
//   $currentPage = 'products';          // set by the page
//   require_once 'inc/auth_check.php';  // permission resolved here
//
// A page absent from the map defaults to requiring
// 'settings.view' so a forgotten page is never silently public.
// ============================================================

if (!function_exists('e')) {
    /**
     * Central HTML-escaping helper.
     *
     * Defined here (rather than in functions.php / sidebar.php) so the
     * auth gatekeeper and the permission maps can escape output even
     * when those files have not been included yet.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!defined('ADMIN_PAGE_PERMISSION_MAP')) {
    define('ADMIN_PAGE_PERMISSION_MAP', [

        // ---------------------------------------------------------
        // Main
        // ---------------------------------------------------------
        'dashboard'    => 'dashboard.view',
        'index'        => 'dashboard.view',

        // ---------------------------------------------------------
        // Catalogue
        // ---------------------------------------------------------
        'products'     => 'products.view',
        'daily_prices' => 'products.view',
        'categories'   => 'categories.view',
        'management'   => 'inventory.view',

        // ---------------------------------------------------------
        // Commerce
        // ---------------------------------------------------------
        'orders'       => 'orders.view',
        'payments'     => 'payments.view',
        'delivery'     => 'delivery.view',
        'refunds'      => 'payments.view',
        'suppliers'       => 'customers.view',
        'b2b'             => 'customers.view',
        'b2b-marketplace' => 'customers.view',
        'inventory'       => 'inventory.view',
        'pricing'      => 'products.view',
        'suggestions'  => 'products.view',
        'payments_dashboard' => 'payments.view',

        // ---------------------------------------------------------
        // People
        // ---------------------------------------------------------
        'users'             => 'customers.view',
        'customers'         => 'customers.view',
        'account_deletions' => 'customers.view',

        // ---------------------------------------------------------
        // Doctor Assist / clinical
        // ---------------------------------------------------------
        'doctors'          => 'doctors.view',
        'patients'         => 'prescriptions.view',
        'consultations'    => 'appointments.view',
        'policies'         => 'pharmacy.view',
        'pharmacy'         => 'pharmacy.view',
        'medical'          => 'medical.view',
        'medical_verification' => 'medical.view',

        // ---------------------------------------------------------
        // Communication
        // ---------------------------------------------------------
        'notification'  => 'notifications.view',
        'notifications' => 'notifications.view',
        'whatsapp'      => 'whatsapp.view',
        'reports'       => 'reports.view',

        // ---------------------------------------------------------
        // System
        // ---------------------------------------------------------
        'admins'       => 'admins.view',   // + hard Super Admin gate in page
        'staff'        => 'admins.view',
        'audit'        => 'audit.view',
        'audit_logs'   => 'audit.view',
        'security'     => 'settings.view',
        'settings'     => 'settings.view',
        'maintenance'  => 'maintenance.view',
// ---------------------------------------------------------
        // Stage 14: Customer Growth & Marketing
        // ---------------------------------------------------------
        'referrals'           => 'customers.view',
        'loyalty'             => 'customers.view',
        'campaigns'           => 'customers.view',
        'campaign_sends'      => 'customers.view',
        'reviews'             => 'products.view',
        'promotions'          => 'products.view',
        'wishlists'           => 'customers.view',
        'coupons'             => 'products.view',
        'coupon_codes'        => 'products.view',
        'cross_sell'          => 'products.view',
        'price_alerts'        => 'customers.view',
        'wallet'              => 'customers.view',
        'wallet_transactions' => 'customers.view',
        'loyalty_tiers'          => 'customers.view',
        'referral_campaigns'     => 'customers.view',
        'customer_segments'      => 'customers.view',
        'marketing_campaigns'    => 'customers.view',
        'customer_segment_members' => 'customers.view',
        'referral_transactions'  => 'customers.view',
        'integration_health' => 'settings.view',

        // ---------------------------------------------------------
        // Stage 16: Omnichannel Experience
        // ---------------------------------------------------------
        'support_threads'  => 'customers.view',
        'support_messages' => 'customers.view',
        'support_handoffs' => 'customers.view',
        'support_feedback' => 'customers.view',
        'channel_consents' => 'customers.view',

        // ---------------------------------------------------------
        // Stage 17: Delivery, Logistics & Fleet
        // ---------------------------------------------------------
        'delivery_partners'         => 'delivery.view',
        'delivery_assignments'      => 'delivery.view',
        'failed_deliveries'         => 'delivery.view',
        'route_plans'               => 'delivery.view',

        // ---------------------------------------------------------
        // Stage 24: AI Enterprise Platform
        // ---------------------------------------------------------
        'ai_enterprise'            => 'settings.view',
        'ai_enterprise_models'     => 'settings.view',
        'ai_enterprise_categories' => 'settings.view',
        'ai_enterprise_agents'     => 'settings.view',
        'ai_enterprise_tools'      => 'settings.view',
        'ai_enterprise_usage'      => 'settings.view',
        'ai_enterprise_settings'   => 'settings.view',
    ]);
}

if (!function_exists('admin_page_permission')) {

    /**
     * Resolve the permission required for an admin page.
     *
     * Fail-CLOSED: a page key that is not in the map resolves to
     * 'settings.view', which the ADMIN role does not hold. A page that
     * forgets to register itself is therefore never reachable by a
     * regular admin instead of silently inheriting dashboard access.
     *
     * @param string $page Page key (usually $currentPage).
     * @return string Permission key, or '' when the page needs none.
     */
    function admin_page_permission(string $page): string
    {
        $map = ADMIN_PAGE_PERMISSION_MAP;

        return $map[$page] ?? 'settings.view';
    }
}

if (!defined('ADMIN_ACTION_OVERRIDES')) {
    /**
     * Action names whose required permission cannot be derived from
     * the generic verb prefix rules.
     *
     *   'page' => [ 'action_name' => 'permission.key' ]
     *
     * An empty permission string means the action is read-only and
     * must never be permission-gated.
     */
    define('ADMIN_ACTION_OVERRIDES', [

        // Inventory page uses generic nouns for its write actions.
        'management' => [
            'generate_code'    => 'inventory.create',
            'add_inventory'    => 'inventory.create',
            'add_banner'       => 'inventory.create',
            'add_coupon'       => 'inventory.create',
            'update_inventory' => 'inventory.edit',
            'update_banner'    => 'inventory.edit',
            'update_coupon'    => 'inventory.edit',
        ],

        // Orders / payments: status transitions are edits, not deletes.
        'orders' => [
            'delete'        => 'orders.edit',
            'update_status' => 'orders.edit',
            'set_status'    => 'orders.edit',
            'cancel'        => 'orders.edit',
        ],
        'payments' => [
            'delete'      => 'payments.edit',
            'set_status'  => 'payments.edit',
            'refund'      => 'payments.approve',
            'approve'     => 'payments.approve',
        ],
        'delivery' => [
            'set_status'    => 'delivery.edit',
            'update_status' => 'delivery.edit',
            'assign'        => 'delivery.edit',
        ],

        // Notifications.
        'notification' => [
            'delete'        => 'notifications.delete',
            'clear_all'     => 'notifications.delete',
            'mark_read'     => 'notifications.edit',
            'mark_all_read' => 'notifications.edit',
            'send'          => 'notifications.create',
        ],

        // Account deletion queue: operational admins with customers.edit can approve/deny.
        'account_deletions' => [
            'approve' => 'customers.edit',
            'deny'    => 'customers.edit',
        ],

        // B2B wholesale & 10K shop marketplace moderation / digest dispatch.
        'b2b' => [
            'review_shop' => 'customers.edit',
            'approve'     => 'customers.edit',
            'reject'      => 'customers.edit',
            'revoke'      => 'customers.edit',
        ],
        'b2b-marketplace' => [
            'review_shop'    => 'customers.edit',
            'review_product' => 'customers.edit',
            'send_digest'    => 'customers.edit',
            'approve'        => 'customers.edit',
            'reject'         => 'customers.edit',
            'revoke'         => 'customers.edit',
            'under_review'   => 'customers.edit',
            'edit'           => 'customers.edit',
        ],

        // Stage 14: Customer Growth & Marketing
        'referrals' => [
            'approve' => 'customers.edit',
            'reject'  => 'customers.edit',
        ],
        'loyalty' => [
            'adjust_points' => 'customers.edit',
            'create_tier'   => 'customers.create',
        ],
        'campaigns' => [
            'create'   => 'customers.create',
            'send'     => 'customers.create',
            'pause'    => 'customers.edit',
            'archive'  => 'customers.edit',
        ],
        'reviews' => [
            'moderate' => 'products.edit',
            'respond'  => 'products.edit',
        ],
        'promotions' => [
            'create'   => 'products.create',
            'activate' => 'products.edit',
            'deactivate' => 'products.edit',
        ],
        'coupons' => [
            'create'  => 'products.create',
            'edit'    => 'products.edit',
            'revoke'  => 'products.edit',
        ],
        'price_alerts' => [
            'notify' => 'customers.create',
        ],
'wallet' => [
            'credit'  => 'customers.edit',
            'debit'   => 'customers.edit',
            'refund'  => 'customers.edit',
        ],

        // Stage 14: Customer Growth & Marketing (new pages)
        'loyalty_tiers' => [
            'create' => 'customers.create',
            'edit'   => 'customers.edit',
            'delete' => 'customers.edit',
        ],
        'referral_campaigns' => [
            'create'  => 'customers.create',
            'edit'    => 'customers.edit',
            'activate' => 'customers.edit',
            'deactivate' => 'customers.edit',
        ],
        'customer_segments' => [
            'create' => 'customers.create',
            'edit'   => 'customers.edit',
            'delete' => 'customers.edit',
        ],
        'marketing_campaigns' => [
            'create' => 'customers.create',
            'edit'   => 'customers.edit',
            'send'   => 'customers.create',
            'pause'  => 'customers.edit',
            'archive' => 'customers.edit',
        ],
        'customer_segment_members' => [
            'add'    => 'customers.create',
            'remove' => 'customers.edit',
        ],
        'referral_transactions' => [
            'create'  => 'customers.create',
            'approve' => 'customers.edit',
            'reject'  => 'customers.edit',
        ],

        // Stage 15: Security, Privacy & Reliability
        'security_events' => [
            'acknowledge' => 'security.edit',
            'resolve'     => 'security.edit',
        ],
        'incidents' => [
            'create'   => 'security.create',
            'update'   => 'security.edit',
            'resolve'  => 'security.edit',
            'close'    => 'security.edit',
        ],
        'privacy_requests' => [
            'process' => 'customers.edit',
            'complete'=> 'customers.edit',
            'reject'  => 'customers.edit',
        ],
        'access_reviews' => [
            'start'   => 'admins.create',
            'complete'=> 'admins.edit',
            'revoke'  => 'admins.edit',
        ],
        'backup_runs' => [
            'trigger' => 'maintenance.create',
            'verify'  => 'maintenance.edit',
        ],
        'integration_health' => [
            'recheck' => 'settings.edit',
        ],

        // Stage 16: Omnichannel Experience
        'support_threads' => [
            'assign'   => 'customers.edit',
            'close'    => 'customers.edit',
            'reopen'   => 'customers.edit',
            'escalate' => 'customers.edit',
        ],
        'support_messages' => [
            'send'     => 'customers.create',
            'internal' => 'customers.edit',
        ],
        'support_handoffs' => [
            'create' => 'customers.create',
            'accept' => 'customers.edit',
        ],
        'channel_consents' => [
            'update' => 'customers.edit',
        ],

        // Stage 17: Delivery, Logistics & Fleet
        'delivery_partners' => [
            'create'   => 'delivery.create',
            'verify'   => 'delivery.approve',
            'suspend'  => 'delivery.edit',
            'reactivate' => 'delivery.edit',
        ],
        'delivery_assignments' => [
            'assign'     => 'delivery.create',
            'reassign'   => 'delivery.edit',
            'cancel'     => 'delivery.edit',
        ],
        'delivery_status_events' => [
            'record' => 'delivery.create',
        ],
        'proof_of_delivery' => [
            'upload'   => 'delivery.create',
            'verify'   => 'delivery.approve',
        ],
        'cod_collection_ledger' => [
            'record'   => 'payments.create',
            'reconcile'=> 'payments.approve',
        ],
        'failed_deliveries' => [
            'record'     => 'delivery.create',
            'resolve'    => 'delivery.edit',
            'schedule_return' => 'delivery.edit',
        ],
        'route_plans' => [
            'create' => 'delivery.create',
            'update' => 'delivery.edit',
            'deactivate' => 'delivery.edit',
        ],
    ]);
}

if (!function_exists('admin_action_permission')) {

    /**
     * Verb prefixes mapped to a permission verb.
     *
     * Used to derive the required permission for an action name such
     * as "delete_banner" (delete) or "save_product" (create).
     */
    function admin_action_verb_map(): array
    {
        return [
            'create'  => 'create',
            'add'     => 'create',
            'new'     => 'create',
            'save'    => 'create',
            'import'  => 'create',
            'update'  => 'edit',
            'edit'    => 'edit',
            'toggle'  => 'edit',
            'set'     => 'edit',
            'change'  => 'edit',
            'assign'  => 'edit',
            'reset'   => 'edit',
            'approve' => 'approve',
            'reject'  => 'approve',
            'verify'  => 'approve',
            'delete'  => 'delete',
            'remove'  => 'delete',
            'clear'   => 'delete',
            'purge'   => 'delete',
            'export'  => 'export',
        ];
    }

    /**
     * Resolve the permission an action name requires.
     *
     * @param string $action e.g. "delete_banner", "save_product"
     * @param string $page   page key, used to resolve the module
     * @return string|null Permission key, or null when the action
     *                      is not a recognised write action.
     */
    function admin_action_permission(string $action, string $page): ?string
    {
        $action = strtolower(trim($action));
        if ($action === '') {
            return null;
        }

        // 1. Explicit override wins.
        [$found, $override] = admin_action_permission_override($action, $page);
        if ($found) {
            return $override;
        }

        $global = admin_page_permission($page);
        $module = strtok($global, '.') ?: $page;
        $verbs  = admin_action_verb_map();

        // 2. Match the longest verb prefix of the action name, so that
        //    "delete_banner" -> delete, "save_product" -> create and
        //    "update_status" -> update.
        $verbs = admin_action_verb_map();

        $parts = explode('_', $action);
        while ($parts) {
            $prefix = implode('_', $parts);
            if (isset($verbs[$prefix])) {
                return "{$module}.{$verbs[$prefix]}";
            }
            if (count($parts) === 1) {
                break;
            }
            array_pop($parts);
        }

        return null;
    }
}

if (!function_exists('admin_action_permission_override')) {

    /**
     * Look up an explicit action -> permission override.
     *
     * @return array{0:bool,1:?string} [found, permission]
     */
    function admin_action_permission_override(string $action, string $page): array
    {
        $overrides = ADMIN_ACTION_OVERRIDES;
        $key = strtolower(trim($action));

        if (isset($overrides[$page][$key])) {
            $permission = (string) $overrides[$page][$key];
            return [true, $permission === '' ? null : $permission];
        }

        return [false, null];
    }
}

if (!function_exists('admin_page_requires_edit_for_post')) {
    /**
     * Pages where ANY non-GET request is a write and therefore needs
     * the module's `edit` permission, regardless of the action name.
     */
    function admin_page_requires_edit_for_post(string $page): bool
    {
        return in_array($page, ['settings', 'maintenance', 'b2b', 'b2b-marketplace'], true);
    }
}

if (!function_exists('admin_page_options')) {

    /**
     * Human-readable label for a page key (used by the Access Denied screen).
     */
    function admin_page_label(string $page): string
    {
        $labels = [
            'dashboard'    => 'Dashboard',
            'products'     => 'Products',
            'categories'   => 'Categories',
            'management'   => 'Inventory',
            'orders'       => 'Orders',
            'payments'     => 'Payments',
            'delivery'     => 'Delivery',
            'users'        => 'Users',
            'customers'    => 'Customers',
            'b2b'          => 'B2B Wholesale',
            'b2b-marketplace' => 'B2B 10K Marketplace',
            'account_deletions' => 'Account Deletion Requests',
            'notification' => 'Notifications',
            'whatsapp'     => 'WhatsApp Command Center',
            'reports'      => 'Reports & Analytics',
            'admins'       => 'Admin Management',
            'audit'        => 'Audit Logs',
            'settings'     => 'Settings',
            'maintenance'  => 'Maintenance',
            'medical_verification' => 'Medical Verification',

            // Stage 14: Customer Growth & Marketing
            'referrals'           => 'Referral Program',
            'loyalty'             => 'Loyalty Program',
            'campaigns'           => 'Marketing Campaigns',
            'campaign_sends'      => 'Campaign Sends',
            'reviews'             => 'Product Reviews',
            'promotions'          => 'Promotions',
            'wishlists'           => 'Wishlists',
            'coupons'             => 'Coupons',
            'coupon_codes'        => 'Coupon Codes',
            'cross_sell'          => 'Cross-sell Rules',
            'price_alerts'        => 'Price Alerts',
            'wallet'              => 'Customer Wallet',
            'wallet_transactions' => 'Wallet Transactions',

            // Stage 15: Security, Privacy & Reliability
            'security_events'    => 'Security Events',
            'incidents'          => 'Incidents',
            'privacy_requests'   => 'Privacy Requests',
            'access_reviews'     => 'Access Reviews',
            'backup_runs'        => 'Backup Runs',
            'integration_health' => 'Integration Health',

            // Stage 16: Omnichannel Experience
            'support_threads'  => 'Support Threads',
            'support_messages' => 'Support Messages',
            'support_handoffs' => 'Support Handoffs',
            'support_feedback' => 'Support Feedback',
            'channel_consents' => 'Channel Consents',

            // Stage 17: Delivery, Logistics & Fleet
            'delivery_partners'         => 'Delivery Partners',
            'delivery_assignments'      => 'Delivery Assignments',
            'delivery_status_events'    => 'Delivery Status Events',
            'proof_of_delivery'         => 'Proof of Delivery',
            'cod_collection_ledger'     => 'COD Collection Ledger',
            'failed_deliveries'         => 'Failed Deliveries',
            'route_plans'               => 'Route Plans',
        ];
        return $labels[$page] ?? ucfirst(str_replace('_', ' ', $page));
    }
}