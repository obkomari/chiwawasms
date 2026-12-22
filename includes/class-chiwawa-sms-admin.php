<?php

if (!defined('ABSPATH')) {
    exit;
}

class Chiwawa_SMS_Admin
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'register_menus']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets(string $hook_suffix): void
    {
        if ($hook_suffix !== 'toplevel_page_chiwawa-sms') {
            return;
        }

        wp_enqueue_script(
            'chiwawa-sms-admin',
            CHIWAWA_SMS_URL . 'assets/js/admin.js',
            [],
            CHIWAWA_SMS_VERSION,
            true
        );
    }

    public function register_menus(): void
    {
        add_menu_page(
            __('Chiwawa SMS', 'chiwawa-sms'),
            __('Chiwawa SMS', 'chiwawa-sms'),
            'manage_options',
            'chiwawa-sms',
            [$this, 'render_send_page'],
            'dashicons-format-chat',
            56
        );

        add_submenu_page(
            'chiwawa-sms',
            __('Send Bulk SMS', 'chiwawa-sms'),
            __('Send Bulk SMS', 'chiwawa-sms'),
            'manage_options',
            'chiwawa-sms',
            [$this, 'render_send_page']
        );

        add_submenu_page(
            'chiwawa-sms',
            __('Message Logs', 'chiwawa-sms'),
            __('Message Logs', 'chiwawa-sms'),
            'manage_options',
            'chiwawa-sms-logs',
            [$this, 'render_logs_page']
        );

        add_submenu_page(
            'chiwawa-sms',
            __('Settings', 'chiwawa-sms'),
            __('Settings', 'chiwawa-sms'),
            'manage_options',
            'chiwawa-sms-settings',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void
    {
        register_setting('chiwawa_sms_group', 'chiwawa_sms_settings', [$this, 'sanitize_settings']);
    }

    public function sanitize_settings($input): array
    {
        if (!is_array($input)) {
            $input = [];
        }

        $allowed_statuses = ['processing', 'completed', 'on-hold', 'cancelled', 'refunded'];
        $raw_statuses = isset($input['wc_statuses']) && is_array($input['wc_statuses'])
            ? array_map('sanitize_text_field', $input['wc_statuses'])
            : ['processing', 'completed'];

        $clean = [];
        $clean['api_base_url']   = esc_url_raw(trim((string) ($input['api_base_url'] ?? Chiwawa_SMS_API::DEFAULT_BASE_URL)));
        $clean['api_key']        = sanitize_text_field(trim((string) ($input['api_key'] ?? '')));
        $clean['default_sender'] = substr(sanitize_text_field(trim((string) ($input['default_sender'] ?? ''))), 0, 11);
        $clean['wc_enabled']     = !empty($input['wc_enabled']) ? 1 : 0;
        $clean['wc_statuses']    = array_values(array_intersect($raw_statuses, $allowed_statuses));
        $clean['wc_template']    = sanitize_textarea_field((string) ($input['wc_template'] ?? 'Hi {first_name}, your order #{order_id} at {site_name} is now {status}. Total: {total}.'));

        return $clean;
    }

    public function render_send_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option('chiwawa_sms_settings', []);
        $api = new Chiwawa_SMS_API();
        $notice = '';
        $notice_type = 'success';

        // Handle SMS Send POST
        if (
            isset($_SERVER['REQUEST_METHOD'], $_POST['chiwawa_send_nonce'])
            && 'POST' === sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['chiwawa_send_nonce'])), 'chiwawa_send_sms')
        ) {
            $recipients = isset($_POST['recipients']) ? sanitize_textarea_field(wp_unslash($_POST['recipients'])) : '';
            $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
            $sender = isset($_POST['sender_name']) ? sanitize_text_field(wp_unslash($_POST['sender_name'])) : '';
            $channel = isset($_POST['channel']) ? sanitize_text_field(wp_unslash($_POST['channel'])) : 'sms';
            if (!in_array($channel, ['sms', 'whatsapp'], true)) {
                $channel = 'sms';
            }
            $is_scheduled = !empty($_POST['is_scheduled']);
            $scheduled_date = isset($_POST['scheduled_date']) ? sanitize_text_field(wp_unslash($_POST['scheduled_date'])) : '';

            $res = $api->send_sms($recipients, $message, $sender, $is_scheduled, $scheduled_date, $channel);
            if (is_wp_error($res)) {
                $notice = $res->get_error_message();
                $notice_type = 'error';
            } else {
                $queued = (int) ($res['queued'] ?? 0);
                $remaining = (int) ($res['remaining_credits'] ?? 0);
                /* translators: 1: number of queued messages, 2: remaining credit balance */
                $notice = sprintf(__('Queued %1$d message(s) successfully! Remaining balance: %2$s credits.', 'chiwawa-sms'), $queued, number_format($remaining));
                $notice_type = 'success';
            }
        }

        $balance_res = !empty($options['api_key']) ? $api->get_balance() : null;
        $senders_res = !empty($options['api_key']) ? $api->get_senders() : null;

        $wp_phones = [];
        if (
            isset($_GET['load_wp_phones'], $_GET['chiwawa_phones_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['chiwawa_phones_nonce'])), 'chiwawa_load_phones')
        ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $phones = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s) AND meta_value != '' LIMIT %d",
                    'billing_phone',
                    'phone',
                    500
                )
            );
            if (is_array($phones)) {
                $wp_phones = array_filter(array_map('trim', $phones));
            }
        }
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Chiwawa SMS — Send Bulk SMS', 'chiwawa-sms'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=chiwawa-sms-settings')); ?>" class="page-title-action"><?php esc_html_e('API Settings', 'chiwawa-sms'); ?></a>
            <hr class="wp-header-end">

            <?php if (empty($options['api_key'])) : ?>
                <div class="notice notice-warning">
                    <p>
                        <?php esc_html_e('Connect your ChiwawaHost API Key to start sending SMS.', 'chiwawa-sms'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=chiwawa-sms-settings')); ?>" class="button button-small" style="margin-left:8px;"><?php esc_html_e('Configure API Key', 'chiwawa-sms'); ?></a>
                    </p>
                </div>
            <?php endif; ?>

            <?php if ($notice !== '') : ?>
                <div class="notice notice-<?php echo esc_attr($notice_type); ?> is-dismissible">
                    <p><?php echo esc_html($notice); ?></p>
                </div>
            <?php endif; ?>

            <div style="display:flex; gap:16px; flex-wrap:wrap; margin:16px 0;">
                <div style="background:#fff; border:1px solid #dcdcde; border-left:4px solid #9e0b1c; border-radius:6px; padding:14px 20px; min-width:200px;">
                    <div style="font-size:12px; color:#646970; text-transform:uppercase; font-weight:600;"><?php esc_html_e('Available Credits', 'chiwawa-sms'); ?></div>
                    <div style="font-size:24px; font-weight:700; color:#1d2327; margin-top:4px;">
                        <?php
                        if (is_array($balance_res) && isset($balance_res['credits'])) {
                            echo esc_html(number_format((int) $balance_res['credits']));
                        } else {
                            echo '—';
                        }
                        ?>
                    </div>
                </div>
                <div style="background:#fff; border:1px solid #dcdcde; border-radius:6px; padding:14px 20px; min-width:200px;">
                    <div style="font-size:12px; color:#646970; text-transform:uppercase; font-weight:600;"><?php esc_html_e('Total Sent', 'chiwawa-sms'); ?></div>
                    <div style="font-size:24px; font-weight:700; color:#1d2327; margin-top:4px;">
                        <?php
                        if (is_array($balance_res) && isset($balance_res['total_sent'])) {
                            echo esc_html(number_format((int) $balance_res['total_sent']));
                        } else {
                            echo '—';
                        }
                        ?>
                    </div>
                </div>
            </div>

            <div style="background:#fff; border:1px solid #dcdcde; border-radius:8px; padding:24px; max-width:820px;">
                <form method="post">
                    <?php wp_nonce_field('chiwawa_send_sms', 'chiwawa_send_nonce'); ?>

                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="cw-sender"><?php esc_html_e('Sender ID', 'chiwawa-sms'); ?></label></th>
                            <td>
                                <select name="sender_name" id="cw-sender" class="regular-text">
                                    <option value=""><?php echo esc_html(!empty($options['default_sender']) ? $options['default_sender'] : __('Default System Sender', 'chiwawa-sms')); ?></option>
                                    <?php
                                    if (is_array($senders_res) && !empty($senders_res['approved_senders'])) {
                                        foreach ($senders_res['approved_senders'] as $s) {
                                            $sname = (string) ($s['sender_name'] ?? '');
                                            if ($sname !== '') {
                                                printf('<option value="%s" %s>%s</option>', esc_attr($sname), selected($options['default_sender'] ?? '', $sname, false), esc_html($sname));
                                            }
                                        }
                                    }
                                    ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cw-channel"><?php esc_html_e('Channel', 'chiwawa-sms'); ?></label></th>
                            <td>
                                <select name="channel" id="cw-channel">
                                    <option value="sms">SMS</option>
                                    <option value="whatsapp">WhatsApp</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cw-recipients"><?php esc_html_e('Recipients', 'chiwawa-sms'); ?></label></th>
                            <td>
                                <textarea name="recipients" id="cw-recipients" rows="4" class="large-text code" placeholder="255712345678, 0712345679 (comma or newline separated)" required><?php echo esc_textarea(implode("\n", $wp_phones)); ?></textarea>
                                <p class="description">
                                    <?php esc_html_e('Enter phone numbers separated by commas or new lines.', 'chiwawa-sms'); ?>
                                    <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=chiwawa-sms&load_wp_phones=1'), 'chiwawa_load_phones', 'chiwawa_phones_nonce')); ?>" class="button button-small" style="margin-left:6px;"><?php esc_html_e('Load WordPress/WooCommerce Customer Phones', 'chiwawa-sms'); ?></a>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cw-message"><?php esc_html_e('Message', 'chiwawa-sms'); ?></label></th>
                            <td>
                                <textarea name="message" id="cw-message" rows="5" class="large-text" placeholder="<?php esc_attr_e('Type your SMS message here...', 'chiwawa-sms'); ?>" required></textarea>
                                <p class="description" id="cw-counter">GSM-7 &bull; 0 chars &bull; 1 segment</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Schedule', 'chiwawa-sms'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="is_scheduled" id="cw-is-scheduled" value="1">
                                    <?php esc_html_e('Schedule for later', 'chiwawa-sms'); ?>
                                </label>
                                <div id="cw-sched-wrap" style="display:none; margin-top:8px;">
                                    <input type="datetime-local" name="scheduled_date">
                                </div>
                            </td>
                        </tr>
                    </table>

                    <p class="submit">
                        <button type="submit" class="button button-primary button-large" style="background:#9e0b1c; border-color:#9e0b1c;">
                            <?php esc_html_e('Send SMS Now', 'chiwawa-sms'); ?>
                        </button>
                    </p>
                </form>
            </div>
        </div>
        <?php
    }

    public function render_logs_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $page = 1;
        $status = '';
        if (
            isset($_GET['chiwawa_logs_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['chiwawa_logs_nonce'])), 'chiwawa_logs_filter')
        ) {
            $page = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
            $status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
            if (!in_array($status, ['', 'delivered', 'sent', 'pending', 'scheduled', 'failed'], true)) {
                $status = '';
            }
        }
        $api = new Chiwawa_SMS_API();
        $res = $api->get_messages($page, 20, $status);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Chiwawa SMS — Message Logs', 'chiwawa-sms'); ?></h1>

            <form method="get" style="margin:12px 0;">
                <input type="hidden" name="page" value="chiwawa-sms-logs">
                <?php wp_nonce_field('chiwawa_logs_filter', 'chiwawa_logs_nonce', false); ?>
                <select name="status">
                    <option value=""><?php esc_html_e('All Statuses', 'chiwawa-sms'); ?></option>
                    <?php foreach (['delivered', 'sent', 'pending', 'scheduled', 'failed'] as $st) : ?>
                        <option value="<?php echo esc_attr($st); ?>" <?php selected($status, $st); ?>><?php echo esc_html(ucfirst($st)); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button"><?php esc_html_e('Filter', 'chiwawa-sms'); ?></button>
            </form>

            <?php if (is_wp_error($res)) : ?>
                <div class="notice notice-error"><p><?php echo esc_html($res->get_error_message()); ?></p></div>
            <?php else : ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Sender', 'chiwawa-sms'); ?></th>
                            <th><?php esc_html_e('Recipient', 'chiwawa-sms'); ?></th>
                            <th><?php esc_html_e('Message', 'chiwawa-sms'); ?></th>
                            <th style="width:90px;"><?php esc_html_e('Credits', 'chiwawa-sms'); ?></th>
                            <th style="width:110px;"><?php esc_html_e('Status', 'chiwawa-sms'); ?></th>
                            <th style="width:160px;"><?php esc_html_e('Date', 'chiwawa-sms'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($res['list'])) : ?>
                            <tr><td colspan="6"><?php esc_html_e('No messages found.', 'chiwawa-sms'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($res['list'] as $m) : ?>
                                <tr>
                                    <td><strong><?php echo esc_html(($m['sender_name'] ?? '') ?: 'Default'); ?></strong></td>
                                    <td><code><?php echo esc_html($m['recipient'] ?? ''); ?></code></td>
                                    <td><?php echo esc_html($m['content'] ?? ''); ?></td>
                                    <td><?php echo esc_html((string) ($m['credits_used'] ?? 1)); ?></td>
                                    <td><strong><?php echo esc_html($m['status'] ?? ''); ?></strong></td>
                                    <td><?php echo esc_html($m['created_at'] ?? ''); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php
                $total_pages = (int) ($res['pages'] ?? 1);
                if ($total_pages > 1) :
                ?>
                    <div class="tablenav bottom">
                        <div class="tablenav-pages">
                            <?php if ($page > 1) : ?>
                                <a class="button" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['paged' => $page - 1, 'status' => $status]), 'chiwawa_logs_filter', 'chiwawa_logs_nonce')); ?>">&laquo; <?php esc_html_e('Previous', 'chiwawa-sms'); ?></a>
                            <?php endif; ?>
                            <span style="margin:0 8px;">
                                <?php
                                /* translators: 1: current page number, 2: total number of pages */
                                echo esc_html(sprintf(__('Page %1$d of %2$d', 'chiwawa-sms'), absint($page), absint($total_pages)));
                                ?>
                            </span>
                            <?php if ($page < $total_pages) : ?>
                                <a class="button" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['paged' => $page + 1, 'status' => $status]), 'chiwawa_logs_filter', 'chiwawa_logs_nonce')); ?>"><?php esc_html_e('Next', 'chiwawa-sms'); ?> &raquo;</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option('chiwawa_sms_settings', []);
        $test_result = null;
        if (isset($_POST['chiwawa_test_conn']) && check_admin_referer('chiwawa_test_conn_action')) {
            $api = new Chiwawa_SMS_API();
            $test_result = $api->get_balance();
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Chiwawa SMS — API & WooCommerce Settings', 'chiwawa-sms'); ?></h1>

            <?php if ($test_result !== null) : ?>
                <?php if (is_wp_error($test_result)) : ?>
                    <div class="notice notice-error"><p><?php echo esc_html($test_result->get_error_message()); ?></p></div>
                <?php else : ?>
                    <div class="notice notice-success"><p>
                        <?php
                        /* translators: %s: available SMS credit balance */
                        echo esc_html(sprintf(__('Connected to ChiwawaHost SMS API! Available balance: %s credits.', 'chiwawa-sms'), number_format((int) ($test_result['credits'] ?? 0))));
                        ?>
                    </p></div>
                <?php endif; ?>
            <?php endif; ?>

            <form method="post" action="options.php" style="background:#fff; border:1px solid #dcdcde; border-radius:8px; padding:24px; max-width:820px; margin-top:16px;">
                <?php settings_fields('chiwawa_sms_group'); ?>

                <h2><?php esc_html_e('1. ChiwawaHost API Connection', 'chiwawa-sms'); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="cw-api-url"><?php esc_html_e('API Base URL', 'chiwawa-sms'); ?></label></th>
                        <td>
                            <input type="url" name="chiwawa_sms_settings[api_base_url]" id="cw-api-url" class="regular-text code" value="<?php echo esc_attr($options['api_base_url'] ?? Chiwawa_SMS_API::DEFAULT_BASE_URL); ?>">
                            <p class="description"><?php esc_html_e('Copy this from your ChiwawaHost SMS Studio → Developer API tab.', 'chiwawa-sms'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="cw-api-key"><?php esc_html_e('ChiwawaHost API Key', 'chiwawa-sms'); ?></label></th>
                        <td>
                            <input type="password" name="chiwawa_sms_settings[api_key]" id="cw-api-key" class="regular-text code" value="<?php echo esc_attr($options['api_key'] ?? ''); ?>" placeholder="cw_live_...">
                            <p class="description"><?php esc_html_e('Generate an API key in your ChiwawaHost account under Chiwawa SMS → Developer API.', 'chiwawa-sms'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="cw-def-sender"><?php esc_html_e('Default Sender ID', 'chiwawa-sms'); ?></label></th>
                        <td>
                            <input type="text" name="chiwawa_sms_settings[default_sender]" id="cw-def-sender" maxlength="11" class="regular-text" value="<?php echo esc_attr($options['default_sender'] ?? ''); ?>" placeholder="MYBRAND">
                            <p class="description"><?php esc_html_e('Optional approved Sender ID (max 11 characters). Leave blank to use your account default.', 'chiwawa-sms'); ?></p>
                        </td>
                    </tr>
                </table>

                <hr>
                <h2><?php esc_html_e('2. WooCommerce Order SMS Notifications', 'chiwawa-sms'); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Order Alerts', 'chiwawa-sms'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="chiwawa_sms_settings[wc_enabled]" value="1" <?php checked(!empty($options['wc_enabled'])); ?>>
                                <?php esc_html_e('Automatically send SMS to customers when their WooCommerce order status changes', 'chiwawa-sms'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Trigger Statuses', 'chiwawa-sms'); ?></th>
                        <td>
                            <?php
                            $saved_statuses = $options['wc_statuses'] ?? ['processing', 'completed'];
                            foreach (['processing' => 'Processing', 'completed' => 'Completed', 'on-hold' => 'On Hold', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'] as $key => $label) :
                            ?>
                                <label style="display:inline-block; margin-right:14px;">
                                    <input type="checkbox" name="chiwawa_sms_settings[wc_statuses][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $saved_statuses, true)); ?>>
                                    <?php echo esc_html($label); ?>
                                </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="cw-wc-tpl"><?php esc_html_e('SMS Template', 'chiwawa-sms'); ?></label></th>
                        <td>
                            <textarea name="chiwawa_sms_settings[wc_template]" id="cw-wc-tpl" rows="3" class="large-text"><?php echo esc_textarea($options['wc_template'] ?? 'Hi {first_name}, your order #{order_id} at {site_name} is now {status}. Total: {total}.'); ?></textarea>
                            <p class="description"><?php esc_html_e('Available placeholders: {order_id}, {first_name}, {last_name}, {status}, {total}, {site_name}', 'chiwawa-sms'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Settings', 'chiwawa-sms')); ?>
            </form>

            <form method="post" style="margin-top:12px;">
                <?php wp_nonce_field('chiwawa_test_conn_action'); ?>
                <button type="submit" name="chiwawa_test_conn" value="1" class="button button-secondary">
                    <?php esc_html_e('Test API Connection', 'chiwawa-sms'); ?>
                </button>
            </form>
        </div>
        <?php
    }
}
