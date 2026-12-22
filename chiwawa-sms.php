<?php
/**
 * Plugin Name:       Chiwawa SMS
 * Plugin URI:        https://chiwawahost.com/chiwawasms
 * Description:       Send single or bulk SMS, schedule campaigns, view delivery logs, and automate WooCommerce order SMS notifications using your ChiwawaHost SMS API key.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ChiwawaHost
 * Author URI:        https://chiwawahost.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chiwawa-sms
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CHIWAWA_SMS_VERSION', '1.0.0');
define('CHIWAWA_SMS_PATH', plugin_dir_path(__FILE__));
define('CHIWAWA_SMS_URL', plugin_dir_url(__FILE__));

require_once CHIWAWA_SMS_PATH . 'includes/class-chiwawa-sms-api.php';
require_once CHIWAWA_SMS_PATH . 'includes/class-chiwawa-sms-admin.php';

/**
 * Global helper function for WordPress developers / themes.
 *
 * @param string|array $to
 * @return array|WP_Error
 */
function chiwawa_send_sms($to, string $message, string $sender_name = '', string $channel = 'sms')
{
    $api = new Chiwawa_SMS_API();
    return $api->send_sms($to, $message, $sender_name, false, '', $channel);
}

/**
 * Initialize plugin hooks.
 */
function chiwawa_sms_init(): void
{
    if (is_admin()) {
        new Chiwawa_SMS_Admin();
    }

    // WooCommerce automatic order status SMS notifications
    add_action('woocommerce_order_status_changed', 'chiwawa_sms_on_wc_order_status', 20, 4);
}
add_action('plugins_loaded', 'chiwawa_sms_init');

/**
 * Send automatic SMS to WooCommerce customer when order status changes.
 *
 * @param int      $order_id
 * @param string   $old_status
 * @param string   $new_status
 * @param WC_Order $order
 */
function chiwawa_sms_on_wc_order_status($order_id, $old_status, $new_status, $order): void
{
    $options = get_option('chiwawa_sms_settings', []);
    if (empty($options['wc_enabled']) || empty($options['api_key'])) {
        return;
    }

    $allowed_statuses = $options['wc_statuses'] ?? ['processing', 'completed'];
    if (!is_array($allowed_statuses) || !in_array($new_status, $allowed_statuses, true)) {
        return;
    }

    if (!$order instanceof WC_Order) {
        $order = wc_get_order($order_id);
    }
    if (!$order) {
        return;
    }

    $phone = trim((string) $order->get_billing_phone());
    if ($phone === '') {
        return;
    }

    $template = (string) ($options['wc_template'] ?? 'Hi {first_name}, your order #{order_id} at {site_name} is now {status}. Total: {total}.');
    $message = str_replace(
        ['{order_id}', '{first_name}', '{last_name}', '{status}', '{total}', '{site_name}'],
        [
            (string) $order->get_order_number(),
            (string) $order->get_billing_first_name(),
            (string) $order->get_billing_last_name(),
            ucfirst($new_status),
            wp_strip_all_tags($order->get_formatted_order_total()),
            get_bloginfo('name'),
        ],
        $template
    );

    $sender = trim((string) ($options['default_sender'] ?? ''));
    $api = new Chiwawa_SMS_API();
    $api->send_sms($phone, $message, $sender);
}
