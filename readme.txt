=== Chiwawa SMS ===
Contributors: chiwawahost
Tags: sms, bulk sms, woocommerce sms, notifications, tanzania sms
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Send single or bulk SMS, schedule campaigns, view delivery logs, and automate WooCommerce order SMS alerts using your ChiwawaHost SMS API key.

== Description ==
Chiwawa SMS connects any WordPress or WooCommerce website directly to your ChiwawaHost Bulk SMS account.

Features:
* Send single, bulk, or scheduled SMS from the WordPress dashboard
* Live credit balance & approved Sender IDs synced from your ChiwawaHost account
* Live GSM-7 / Unicode character & segment counter
* One-click import of WordPress / WooCommerce customer phone numbers
* Automatic WooCommerce order status SMS notifications (`processing`, `completed`, `on-hold`, etc.)
* Delivery log viewer with status filters
* Developer helper function: `chiwawa_send_sms($to, $message, $sender = '')`

== Installation ==
1. Upload `chiwawa-sms.zip` in WordPress Admin → **Plugins → Add New → Upload Plugin**, and activate **Chiwawa SMS**.
2. Log in to your ChiwawaHost account → **Chiwawa SMS → Developer API** and generate an API Key (`cw_live_...`).
3. In WordPress Admin, go to **Chiwawa SMS → Settings**, paste your **API Key** and **API Base URL**, click **Save Settings**, and click **Test API Connection**.
