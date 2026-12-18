<?php

if (!defined('ABSPATH')) {
    exit;
}

class Chiwawa_SMS_API
{
    public const DEFAULT_BASE_URL = 'https://chiwawahost.com/api/guest/chiwawasms';

    private string $base_url;
    private string $api_key;

    public function __construct(?string $api_key = null, ?string $base_url = null)
    {
        $options = get_option('chiwawa_sms_settings', []);
        $this->api_key = $api_key !== null ? trim($api_key) : trim((string) ($options['api_key'] ?? ''));
        $raw_url = $base_url !== null ? trim($base_url) : trim((string) ($options['api_base_url'] ?? self::DEFAULT_BASE_URL));
        $this->base_url = rtrim($raw_url ?: self::DEFAULT_BASE_URL, '/');
    }

    /**
     * Send single, bulk, or scheduled SMS via POST /v1_send.
     *
     * @param string|array $recipients
     * @return array|WP_Error
     */
    public function send_sms(
        $recipients,
        string $message,
        string $sender_name = '',
        bool $is_scheduled = false,
        string $scheduled_date = '',
        string $channel = 'sms'
    ) {
        $payload = [
            'message' => $message,
            'channel' => $channel ?: 'sms',
        ];

        if (is_array($recipients)) {
            $payload['recipients'] = array_values($recipients);
        } else {
            $payload['recipients'] = (string) $recipients;
        }

        if (trim($sender_name) !== '') {
            $payload['sender_name'] = trim($sender_name);
        }

        if ($is_scheduled && trim($scheduled_date) !== '') {
            $payload['is_scheduled'] = true;
            $payload['scheduled_date'] = trim($scheduled_date);
        }

        return $this->request('POST', '/v1_send', $payload);
    }

    /**
     * Get SMS credit balance via GET /v1_balance.
     *
     * @return array|WP_Error
     */
    public function get_balance()
    {
        return $this->request('GET', '/v1_balance');
    }

    /**
     * List message history via GET /v1_messages.
     *
     * @return array|WP_Error
     */
    public function get_messages(int $page = 1, int $limit = 20, string $status = '')
    {
        $query = ['page' => $page, 'limit' => $limit];
        if ($status !== '') {
            $query['status'] = $status;
        }
        return $this->request('GET', '/v1_messages', $query);
    }

    /**
     * List approved Sender IDs via GET /v1_senders.
     *
     * @return array|WP_Error
     */
    public function get_senders()
    {
        return $this->request('GET', '/v1_senders');
    }

    /**
     * Execute HTTP request against ChiwawaHost SMS API.
     *
     * @return array|WP_Error
     */
    private function request(string $method, string $endpoint, array $data = [])
    {
        if ($this->api_key === '') {
            return new WP_Error('chiwawa_no_key', __('Chiwawa SMS API Key is not configured. Go to Chiwawa SMS → Settings.', 'chiwawa-sms'));
        }

        $url = $this->base_url . $endpoint;
        $args = [
            'method'  => $method,
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'X-API-Key'     => $this->api_key,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
        ];

        if ($method === 'GET' && !empty($data)) {
            $url = add_query_arg($data, $url);
        } elseif ($method !== 'GET') {
            $args['body'] = wp_json_encode($data);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if (!is_array($body)) {
            /* translators: %d: HTTP response status code */
            return new WP_Error('chiwawa_bad_json', sprintf(__('Unexpected response from SMS API (HTTP %d).', 'chiwawa-sms'), $code));
        }

        if (!empty($body['error'])) {
            $msg = is_array($body['error']) ? ($body['error']['message'] ?? __('API request failed.', 'chiwawa-sms')) : (string) $body['error'];
            return new WP_Error('chiwawa_api_error', $msg);
        }

        return $body['result'] ?? $body;
    }
}
