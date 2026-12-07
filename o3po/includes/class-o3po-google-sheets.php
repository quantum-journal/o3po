<?php

require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-utility.php';

/**
 * Encapsulates the interface with Google Sheets.
 *
 * @link       https://quantum-journal.org/o3po/
 * @since      0.6.0
 *
 * @package    O3PO
 * @subpackage O3PO/includes
 */

/**
 * Encapsulates the interface with Google Sheets.
 *
 * Provides read-only access to a private Google Sheet via a Google service
 * account without depending on any external library. The OAuth2 JWT bearer
 * flow is implemented with PHP's openssl extension and the WordPress HTTP API.
 *
 * @since      0.6.0
 * @package    O3PO
 * @subpackage O3PO/includes
 * @author     Christian Gogolin <o3po@quantum-journal.org>
 */
class O3PO_GoogleSheets {

        /**
         * Url at which access tokens are requested.
         *
         * @since 0.6.0
         */
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

        /**
         * OAuth2 scope requested for the access token (read-only).
         *
         * @since 0.6.0
         */
    const SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

        /**
         * Base url of the Google Sheets API.
         *
         * @since 0.6.0
         */
    const SHEETS_API_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

        /**
         * Prefix of the transient in which the access token is cached.
         *
         * @since 0.6.0
         */
    const TOKEN_TRANSIENT_PREFIX = 'o3po_google_sheets_token_';

        /**
         * Prefix of the transient in which the result of the last connection test is passed to the settings page.
         *
         * @since 0.6.0
         */
    const TEST_RESULT_TRANSIENT_PREFIX = 'o3po_google_sheets_test_result_';

        /**
         * Name of the admin-post action that runs the connection test.
         *
         * @since 0.6.0
         */
    const TEST_ACTION = 'o3po_google_sheets_test';

        /**
         * Name of the admin-post action that reads the sheet into the database.
         *
         * @since 0.6.0
         */
    const REFRESH_ACTION = 'o3po_google_sheets_refresh';

        /**
         * Name of the option in which the numbers of handled papers are stored.
         *
         * @since 0.6.0
         */
    const STORED_COUNTS_OPTION = 'o3po_google_sheets_handled_papers';

        /**
         * Name of the settings tab (section) of the Google Sheets settings.
         *
         * @since 0.6.0
         */
    const SETTINGS_SECTION = 'google_sheets_settings';

        /**
         * Whether the user ticked the box to remove the stored service account key.
         *
         * Set while validating the settings input by the remove checkbox
         * (which must be specified before the key field) and consumed by
         * the validation of the key field.
         *
         * @since  0.6.0
         * @access private
         * @var    boolean $remove_service_account_requested
         */
    private static $remove_service_account_requested = false;

        /**
         * Encode data as base64url without padding as required for JWTs.
         *
         * @since  0.6.0
         * @access public
         * @param  string $data Data to encode.
         * @return string The base64url encoded data.
         */
    public static function base64url_encode( $data ) {

        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

        /**
         * Extract and validate the credentials from the JSON key file of a service account.
         *
         * @since  0.6.0
         * @access public
         * @param  string $json Contents of the JSON key file downloaded from Google.
         * @return array|WP_Error Array with the keys 'client_email' and 'private_key', or a WP_Error.
         */
    public static function parse_service_account_json( $json ) {

        $data = json_decode(trim((string) $json), true);
        if(!is_array($data))
            return new WP_Error('invalid_json', 'The service account key is not valid JSON.');

        if(empty($data['client_email']) or !is_string($data['client_email']) or filter_var($data['client_email'], FILTER_VALIDATE_EMAIL) === false)
            return new WP_Error('missing_client_email', 'The service account key does not contain a valid "client_email".');

        if(empty($data['private_key']) or !is_string($data['private_key']))
            return new WP_Error('missing_private_key', 'The service account key does not contain a "private_key".');

        if(!function_exists('openssl_pkey_get_private'))
            return new WP_Error('openssl_missing', 'The PHP openssl extension is required to use Google Sheets.');

        $key = openssl_pkey_get_private($data['private_key']);
        if($key === false)
            return new WP_Error('invalid_private_key', 'The "private_key" of the service account key cannot be read by openssl.');
        if(PHP_VERSION_ID < 80000)
            openssl_pkey_free($key);

        return array('client_email' => $data['client_email'], 'private_key' => $data['private_key']);
    }

        /**
         * Create a signed JWT assertion requesting read-only access to Google Sheets.
         *
         * @since  0.6.0
         * @access public
         * @param  array $credentials Array with the keys 'client_email' and 'private_key'.
         * @param  int|null $now      Current unix time (default is time()).
         * @return string|WP_Error The JWT, or a WP_Error if signing failed.
         */
    public static function create_signed_jwt( $credentials, $now=null ) {

        if($now === null)
            $now = time();

        $header = static::base64url_encode(json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
        $claim_set = static::base64url_encode(json_encode(array(
            'iss' => $credentials['client_email'],
            'scope' => static::SCOPE,
            'aud' => static::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
                                                              )));
        $signing_input = $header . '.' . $claim_set;

        $signature = '';
        if(!openssl_sign($signing_input, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256))
            return new WP_Error('signing_failed', 'Signing the JWT with the private key of the service account failed.');

        return $signing_input . '.' . static::base64url_encode($signature);
    }

        /**
         * Extract a human readable error message from a response of a Google API.
         *
         * @since  0.6.0
         * @access private
         * @param  array  $response    Response of the WordPress HTTP API.
         * @param  string $description Description of what was attempted.
         * @return WP_Error The error including the message reported by Google.
         */
    private static function error_from_response( $response, $description ) {

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if(isset($body['error']['message']))
            $message = $body['error']['message'];
        elseif(isset($body['error_description']))
            $message = $body['error_description'];
        elseif(isset($body['error']) and is_string($body['error']))
            $message = $body['error'];
        else
            $message = 'Unexpected response.';

        return new WP_Error('http_' . $code, $description . ' failed with HTTP status ' . $code . ': ' . $message);
    }

        /**
         * Exchange a signed JWT for an access token.
         *
         * @since  0.6.0
         * @access private
         * @param  array $credentials Array with the keys 'client_email' and 'private_key'.
         * @return array|WP_Error Array with the keys 'access_token' and 'expires_in', or a WP_Error.
         */
    private static function request_access_token( $credentials ) {

        $jwt = static::create_signed_jwt($credentials);
        if(is_wp_error($jwt))
            return $jwt;

        $response = wp_remote_post(static::TOKEN_URL, array(
            'timeout' => 15,
            'body' => array(
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
                            ),
                                                          ));
        if(is_wp_error($response))
            return $response;
        if(wp_remote_retrieve_response_code($response) !== 200)
            return static::error_from_response($response, 'Requesting a Google access token');

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if(!is_array($body) or empty($body['access_token']))
            return new WP_Error('no_access_token', 'The response of Google did not contain an access token.');

        return array(
            'access_token' => $body['access_token'],
            'expires_in' => isset($body['expires_in']) ? (int) $body['expires_in'] : 3600,
                     );
    }

        /**
         * Get an access token, preferably from the cache.
         *
         * Tokens are cached in a transient that depends on the credentials, such
         * that changing the credentials does not reuse a token of the old ones.
         *
         * @since  0.6.0
         * @access public
         * @param  array   $credentials   Array with the keys 'client_email' and 'private_key'.
         * @param  boolean $force_refresh Whether to ignore a cached token.
         * @return string|WP_Error The access token, or a WP_Error.
         */
    public static function get_access_token( $credentials, $force_refresh=false ) {

        $transient = static::TOKEN_TRANSIENT_PREFIX . substr(hash('sha256', $credentials['client_email'] . "\n" . $credentials['private_key']), 0, 32);

        if(!$force_refresh)
        {
            $token = get_transient($transient);
            if(!empty($token) and is_string($token))
                return $token;
        }

        $result = static::request_access_token($credentials);
        if(is_wp_error($result))
            return $result;

        $lifetime = min(55 * MINUTE_IN_SECONDS, max(60, $result['expires_in'] - 60));
        set_transient($transient, $result['access_token'], $lifetime);

        return $result['access_token'];
    }

        /**
         * Read the values of a range of a Google Sheet.
         *
         * @since  0.6.0
         * @access public
         * @param  string $spreadsheet_id Id of the spreadsheet (the part of its url between /d/ and /edit).
         * @param  string $range          Range in A1 notation, e.g., Sheet1!A1:Z100.
         * @param  array  $credentials    Array with the keys 'client_email' and 'private_key'.
         * @return array|WP_Error Rows (arrays of strings) of the range. Trailing empty cells and rows are omitted by Google. Or a WP_Error.
         */
    public static function get_values( $spreadsheet_id, $range, $credentials ) {

        if(empty($spreadsheet_id))
            return new WP_Error('no_spreadsheet_id', 'No spreadsheet ID given.');
        if(empty($range))
            return new WP_Error('no_range', 'No range given.');

        $url = static::SHEETS_API_URL . rawurlencode($spreadsheet_id) . '/values/' . rawurlencode($range) . '?valueRenderOption=UNFORMATTED_VALUE';

        for($attempt = 0; $attempt < 2; $attempt++)
        {
            $token = static::get_access_token($credentials, $attempt > 0);
            if(is_wp_error($token))
                return $token;

            $response = wp_remote_get($url, array(
                'timeout' => 15,
                'headers' => array('Authorization' => 'Bearer ' . $token),
                                                  ));
            if(is_wp_error($response))
                return $response;

            if(wp_remote_retrieve_response_code($response) === 401 and $attempt === 0)
                continue; // A cached token may have been revoked.

            break;
        }

        if(wp_remote_retrieve_response_code($response) !== 200)
            return static::error_from_response($response, 'Reading the Google Sheet');

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if(!is_array($body))
            return new WP_Error('invalid_response', 'The response of the Google Sheets API could not be decoded.');

        return isset($body['values']) && is_array($body['values']) ? $body['values'] : array();
    }

        /**
         * Read the values of the Google Sheet configured in the settings.
         *
         * @since  0.6.0
         * @access public
         * @param  string|null $range Range to read, overriding the configured default range.
         * @return array|WP_Error Rows of the range, or a WP_Error.
         */
    public static function get_configured_values( $range=null ) {

        $settings = O3PO_Settings::instance();

        $credentials = static::parse_service_account_json($settings->get_field_value('google_sheets_service_account_json'));
        if(is_wp_error($credentials))
            return new WP_Error('no_credentials', 'No valid service account key is configured. ' . $credentials->get_error_message());

        if(empty($range))
            $range = $settings->get_field_value('google_sheets_default_range');

        return static::get_values($settings->get_field_value('google_sheets_spreadsheet_id'), $range, $credentials);
    }

        /**
         * Extract the uuid of an editor from a cell.
         *
         * The cell may contain just the uuid or, e.g., a link to the page of the editor.
         *
         * @since  0.6.0
         * @access public
         * @param  mixed $cell Content of a cell.
         * @return string|null The lower case uuid, or null if the cell does not contain one.
         */
    public static function extract_uuidv4( $cell ) {

        if(!is_string($cell) or preg_match_all('#(?<![0-9a-f])[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(?![0-9a-f])#iu', $cell, $matches) < 1)
            return null;

        foreach($matches[0] as $candidate)
            if(O3PO_Utility::valid_uuidv4($candidate))
                return strtolower($candidate);

        return null;
    }

        /**
         * Extract the number of handled papers per editor from the rows of the sheet.
         *
         * The first row is taken to be the header. The column with the editor
         * is the one that contains the most uuids (alone or as part of a link),
         * and the number of handled papers is read from the first other column
         * that contains non-negative integers. All other columns are ignored, so
         * that users can add columns, e.g., with the names of the editors.
         * Rows without an uuid or without a number in these columns are skipped,
         * as are further rows for an editor that already occurred.
         *
         * @since  0.6.0
         * @access public
         * @param  array $values Rows as returned by get_values().
         * @return array|WP_Error Array with the keys 'counts' (dictionary from uuid to the number of handled papers), 'header' (header of the column the numbers were read from), 'rows_read', 'rows_skipped' and 'skipped' (list of the ignored rows with the keys 'row' (number in the range, the header being row 1), 'uuid' (or null) and 'reason'), or a WP_Error if the columns could not be identified.
         */
    public static function parse_handled_papers( $values ) {

        $values = array_values((array) $values);
        if(count($values) < 2)
            return new WP_Error('no_data_rows', 'The sheet does not contain any data rows below the header row.');

        $header = array_values((array) array_shift($values));
        $values = array_map(function( $row ) { return array_values((array) $row); }, $values);

        $is_count = function( $cell ) { return is_scalar($cell) and !is_bool($cell) and preg_match('#^\s*[0-9]+\s*$#u', (string) $cell) === 1; };

        $uuid_matches = array();
        foreach($values as $row)
            foreach($row as $i => $cell)
                if(static::extract_uuidv4($cell) !== null)
                    $uuid_matches[$i] = (isset($uuid_matches[$i]) ? $uuid_matches[$i] : 0) + 1;
        if(empty($uuid_matches))
            return new WP_Error('no_uuid_column', 'Could not find a column with editor uuids or links to editor pages.');
        arsort($uuid_matches);
        $max_matches = reset($uuid_matches);
        $uuid_column = min(array_keys($uuid_matches, $max_matches));

        $count_column = null;
        $max_columns = max(array_map('count', $values));
        for($i = 0; $i < $max_columns and $count_column === null; $i++)
            if($i !== $uuid_column)
                foreach($values as $row)
                    if(isset($row[$i]) and $is_count($row[$i]))
                    {
                        $count_column = $i;
                        break;
                    }
        if($count_column === null)
            return new WP_Error('no_count_column', 'Could not find a column with the number of handled papers.');

        $counts = array();
        $skipped = array();
        foreach($values as $index => $row)
        {
            $uuid = isset($row[$uuid_column]) ? static::extract_uuidv4($row[$uuid_column]) : null;
            if($uuid === null or !isset($row[$count_column]) or !$is_count($row[$count_column]) or isset($counts[$uuid]))
            {
                if(!empty(array_filter($row, function( $cell ) { return is_scalar($cell) and trim((string) $cell) !== ''; })))
                    $skipped[] = array(
                        'row' => $index + 2, // 1-based and the header is row 1
                        'uuid' => $uuid,
                        'reason' => $uuid === null ? 'no editor uuid' : (isset($counts[$uuid]) ? 'duplicate uuid' : 'no number'),
                                       );
                continue;
            }
            $counts[$uuid] = (int) trim($row[$count_column]);
        }

        if(empty($counts))
            return new WP_Error('no_valid_rows', 'The sheet does not contain any complete editor/count rows.');

        return array(
            'counts' => $counts,
            'header' => isset($header[$count_column]) ? trim((string) $header[$count_column]) : '',
            'rows_read' => count($counts),
            'rows_skipped' => count($skipped),
            'skipped' => $skipped,
                     );
    }

        /**
         * Describe skipped rows in a human readable way.
         *
         * @since  0.6.0
         * @access public
         * @param  array $skipped List of skipped rows as returned by parse_handled_papers().
         * @param  int   $limit   Maximum number of rows to list.
         * @return string The description, empty if no rows were skipped.
         */
    public static function describe_skipped_rows( $skipped, $limit=25 ) {

        $parts = array();
        foreach(array_slice((array) $skipped, 0, $limit) as $entry)
            $parts[] = 'row ' . $entry['row'] . ' (' . (empty($entry['uuid']) ? '' : 'uuid ' . $entry['uuid'] . ', ') . $entry['reason'] . ')';
        if(count((array) $skipped) > $limit)
            $parts[] = 'and ' . (count($skipped) - $limit) . ' more';

        return implode('; ', $parts);
    }

        /**
         * Read the number of handled papers per editor from the configured sheet.
         *
         * @since  0.6.0
         * @access public
         * @param  string|null $range Range to read, overriding the configured default range.
         * @return array|WP_Error See parse_handled_papers(), or a WP_Error.
         */
    public static function get_handled_papers( $range=null ) {

        $values = static::get_configured_values($range);
        if(is_wp_error($values))
            return $values;

        return static::parse_handled_papers($values);
    }

        /**
         * Read the sheet and store the number of handled papers per editor in the database.
         *
         * Only entries with an uuid and a number are stored. If the sheet cannot
         * be read the previously stored data is kept. If no service account
         * and spreadsheet are configured any stored data is removed.
         *
         * @since  0.6.0
         * @access public
         * @return array|WP_Error The result of parse_handled_papers() or a WP_Error.
         */
    public static function refresh_stored_handled_papers() {

        if(is_wp_error(static::get_stored_credentials()) or empty(O3PO_Settings::instance()->get_field_value('google_sheets_spreadsheet_id')))
        {
            delete_option(static::STORED_COUNTS_OPTION);
            return new WP_Error('o3po_google_sheets_not_configured', 'No service account key and spreadsheet ID are configured.');
        }

        $result = static::get_handled_papers();
        if(is_wp_error($result))
            return $result;

        update_option(static::STORED_COUNTS_OPTION, array('counts' => $result['counts'], 'header' => $result['header'], 'skipped' => $result['skipped'], 'updated' => time()), false);

        return $result;
    }

        /**
         * Get the time at which the stored numbers were fetched.
         *
         * @since  0.6.0
         * @access public
         * @return int|null Unix time, or null if nothing is stored.
         */
    public static function get_stored_handled_papers_date() {

        $stored = get_option(static::STORED_COUNTS_OPTION, array());

        return is_array($stored) && isset($stored['updated']) ? (int) $stored['updated'] : null;
    }

        /**
         * Get the stored number of papers handled by an editor.
         *
         * @since  0.6.0
         * @access public
         * @param  string $uuidv4 The uuid of the editor.
         * @return int|null The number of handled papers, or null if the editor has no entry.
         */
    public static function get_stored_handled_papers_count( $uuidv4 ) {

        $settings = O3PO_Settings::instance();
        if(empty($settings->get_field_value('google_sheets_service_account_json')) or empty($settings->get_field_value('google_sheets_spreadsheet_id')))
            return null;

        $stored = get_option(static::STORED_COUNTS_OPTION, array());
        if(!is_string($uuidv4) or !is_array($stored) or !isset($stored['counts'][strtolower($uuidv4)]))
            return null;

        return (int) $stored['counts'][strtolower($uuidv4)];
    }

        /**
         * Handle the request of the update button on the settings page.
         *
         * To be added to the 'admin_post_o3po_google_sheets_refresh' action.
         *
         * @since  0.6.0
         * @access public
         */
    public static function handle_refresh_request() {

        if(!current_user_can('manage_options'))
            wp_die('You are not allowed to do this.', 403);
        check_admin_referer(static::REFRESH_ACTION, static::REFRESH_ACTION . '_nonce');

        $result = static::refresh_stored_handled_papers();
        if(is_wp_error($result))
            $message = array('success' => false, 'message' => $result->get_error_message());
        else
            $message = array('success' => true, 'message' => 'Stored the number of handled papers of ' . count($result['counts']) . ' editor' . (count($result['counts']) === 1 ? '' : 's') . '.');
        set_transient(static::TEST_RESULT_TRANSIENT_PREFIX . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS);

        if(isset($_POST['o3po_return_to_dashboard']))
            wp_safe_redirect(admin_url('index.php'));
        else
            wp_safe_redirect(add_query_arg(array('page' => O3PO_Settings::instance()->get_plugin_name() . '-settings', 'tab' => static::SETTINGS_SECTION), admin_url('options-general.php')));
        exit;
    }

        /**
         * Add the dashboard widget, if a service account and spreadsheet are configured.
         *
         * To be added to the 'wp_dashboard_setup' action.
         *
         * @since  0.6.0
         * @access public
         */
    public static function wp_dashboard_setup() {

        if(!current_user_can('manage_options') or empty(O3PO_Settings::instance()->get_field_value('google_sheets_service_account_json')) or empty(O3PO_Settings::instance()->get_field_value('google_sheets_spreadsheet_id')))
            return;

        wp_add_dashboard_widget('o3po_google_sheets_dashboard_widget', esc_html(O3PO_Settings::instance()->get_plugin_pretty_name() . ' editor data from Google Sheet'), array('O3PO_GoogleSheets', 'render_dashboard_widget'));
    }

        /**
         * Render the note about the rows ignored when the stored data was fetched.
         *
         * @since  0.6.0
         * @access private
         * @param  array $stored The stored data.
         * @return string HTML, empty if no rows were ignored.
         */
    private static function render_skipped_rows( $stored ) {

        if(empty($stored['skipped']))
            return '';

        return '<p>' . esc_html(count($stored['skipped'])) . ' incomplete or duplicate row' . (count($stored['skipped']) === 1 ? ' was' : 's were') . ' ignored: ' . esc_html(static::describe_skipped_rows($stored['skipped'])) . '</p>';
    }

        /**
         * Render the dashboard widget.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_dashboard_widget() {

        $transient = static::TEST_RESULT_TRANSIENT_PREFIX . get_current_user_id();
        $result = get_transient($transient);
        if(is_array($result) and isset($result['success']) and isset($result['message']))
        {
            delete_transient($transient);
            echo '<p style="font-weight:bold;color:' . ($result['success'] ? '#007017' : '#b32d2e') . ';">' . esc_html($result['message']) . '</p>';
        }

        $stored = get_option(static::STORED_COUNTS_OPTION, array());
        if(is_array($stored) and isset($stored['counts']) and isset($stored['updated']))
            echo '<p>Data for ' . esc_html(count($stored['counts'])) . ' editor' . (count($stored['counts']) === 1 ? '' : 's') . ' was fetched on ' . esc_html(gmdate('Y-m-d H:i', $stored['updated'])) . ' UTC.</p>' . static::render_skipped_rows($stored);
        else
            echo '<p>No data has been fetched yet.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php?action=' . static::REFRESH_ACTION)) . '">';
        wp_nonce_field(static::REFRESH_ACTION, static::REFRESH_ACTION . '_nonce');
        echo '<input type="hidden" name="o3po_return_to_dashboard" value="1" />';
        echo '<button type="submit" class="button">Refresh</button>';
        echo '</form>';
    }

        /**
         * Test the connection using the saved settings.
         *
         * @since  0.6.0
         * @access public
         * @return array Array with the keys 'success' (boolean) and 'message' (string).
         */
    public static function test_connection() {

        $result = static::get_handled_papers();
        if(is_wp_error($result))
            return array('success' => false, 'message' => $result->get_error_message());

        return array(
            'success' => true,
            'message' => 'Connection successful. Successfully read ' . $result['rows_read'] . ' data row' . ($result['rows_read'] === 1 ? '' : 's') . ($result['rows_skipped'] > 0 ? ' (' . $result['rows_skipped'] . ' incomplete or duplicate row' . ($result['rows_skipped'] === 1 ? '' : 's') . ' ignored: ' . static::describe_skipped_rows($result['skipped']) . ')' : '') . '. The number of handled papers was read from the column with the header "' . $result['header'] . '".',
                     );
    }

        /**
         * Handle the request of the connection test button on the settings page.
         *
         * To be added to the 'admin_post_o3po_google_sheets_test' action.
         *
         * @since  0.6.0
         * @access public
         */
    public static function handle_test_request() {

        if(!current_user_can('manage_options'))
            wp_die('You are not allowed to do this.', 403);
        check_admin_referer(static::TEST_ACTION, static::TEST_ACTION . '_nonce');

        set_transient(static::TEST_RESULT_TRANSIENT_PREFIX . get_current_user_id(), static::test_connection(), 5 * MINUTE_IN_SECONDS);

        wp_safe_redirect(add_query_arg(array('page' => O3PO_Settings::instance()->get_plugin_name() . '-settings', 'tab' => static::SETTINGS_SECTION), admin_url('options-general.php')));
        exit;
    }

        /**
         * Specify the Google Sheets settings.
         *
         * @since  0.6.0
         * @access public
         * @param  O3PO_Settings $settings Settings object.
         */
    public static function specify_settings( $settings ) {

        $section = static::SETTINGS_SECTION;
        $settings->specify_section($section, 'Google Sheets', array('O3PO_GoogleSheets', 'render_settings'), $section);
        // The remove checkbox must come before the key field, see $remove_service_account_requested.
        $settings->specify_field('google_sheets_remove_service_account', 'Stored service account key', array('O3PO_GoogleSheets', 'render_stored_service_account_setting'), $section, $section, array(), array('O3PO_GoogleSheets', 'validate_remove_service_account'), 'unchecked');
        $settings->specify_field('google_sheets_service_account_json', 'Service account JSON key', array('O3PO_GoogleSheets', 'render_service_account_json_setting'), $section, $section, array(), array('O3PO_GoogleSheets', 'validate_service_account_json'), '');
        $settings->specify_field('google_sheets_spreadsheet_id', 'Spreadsheet ID', array('O3PO_GoogleSheets', 'render_spreadsheet_id_setting'), $section, $section, array(), array('O3PO_GoogleSheets', 'validate_spreadsheet_id'), '');
        $settings->specify_field('google_sheets_default_range', 'Default range', array('O3PO_GoogleSheets', 'render_default_range_setting'), $section, $section, array(), array('O3PO_GoogleSheets', 'validate_range'), 'Sheet1!A:Z');
        $settings->specify_field('google_sheets_connection_test', 'Connection test', array('O3PO_GoogleSheets', 'render_connection_test_setting'), $section, $section, array(), null, '');
    }

        /**
         * Render the head of the Google Sheets settings part.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_settings() {

        echo '<p>Configure how ' . esc_html(O3PO_Settings::instance()->get_plugin_name()) . ' reads additional information from a private <a href="https://sheets.google.com/">Google Sheet</a> via a Google service account.</p>';
        echo '<h4>Setup instructions</h4>';
        echo '<ol>';
        echo '<li>Go to the <a href="https://console.cloud.google.com/">Google Cloud Console</a> and create a project.</li>';
        echo '<li>Navigate to <strong>APIs &amp; Services &gt; Library</strong>, search for <strong>Google Sheets API</strong>, and click <strong>Enable</strong>.</li>';
        echo '<li>Go to <strong>IAM &amp; Admin &gt; Service Accounts</strong>, click <strong>Create Service Account</strong>, give it a name, and click <strong>Done</strong>.</li>';
        echo '<li>Open the newly created service account, go to the <strong>Keys</strong> tab, click <strong>Add Key &gt; Create new key &gt; JSON</strong>, and download the file.</li>';
        echo '<li>Open the target Google Sheet, click <strong>Share</strong>, and invite the <code>client_email</code> found inside the JSON file (e.g., <code>name@project-id.iam.gserviceaccount.com</code>) as a <strong>Viewer</strong>.</li>';
        echo '<li>Paste the contents of the downloaded JSON file and the Spreadsheet ID into the fields below and save the settings.</li>';
        echo '</ol>';
    }

        /**
         * Get the credentials stored in the settings.
         *
         * @since  0.6.0
         * @access private
         * @return array|WP_Error Array with the keys 'client_email' and 'private_key', or a WP_Error.
         */
    private static function get_stored_credentials() {

        return static::parse_service_account_json(O3PO_Settings::instance()->get_field_value('google_sheets_service_account_json'));
    }

        /**
         * Render the status of the stored service account key and the box to remove it.
         *
         * The key itself is never sent back to the browser.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_stored_service_account_setting() {

        $credentials = static::get_stored_credentials();
        if(is_wp_error($credentials))
        {
            echo '<p>No service account key is stored.</p>';
            echo '<input type="hidden" name="' . esc_attr(O3PO_Settings::instance()->get_plugin_name()) . '-settings[google_sheets_remove_service_account]" value="unchecked">';
        }
        else
        {
            echo '<p>A key for the service account <code>' . esc_html($credentials['client_email']) . '</code> is stored. Its private key is not displayed.</p>';
            O3PO_Settings::instance()->render_checkbox_field('google_sheets_remove_service_account', 'Remove the stored key when saving');
        }
    }

        /**
         * Render the setting for the service account key.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_service_account_json_setting() {

        $settings = O3PO_Settings::instance();
        $has_key = !is_wp_error(static::get_stored_credentials());

        echo '<textarea class="regular-text ltr" rows="8" style="width:100%;max-width:40em;font-family:monospace;" autocomplete="off" spellcheck="false" id="' . esc_attr($settings->get_plugin_name()) . '-settings-google_sheets_service_account_json" name="' . esc_attr($settings->get_plugin_name()) . '-settings[google_sheets_service_account_json]" placeholder="' . esc_attr($has_key ? 'Leave empty to keep the stored key, or paste a new JSON key file to replace it.' : 'Paste the contents of the JSON key file here.') . '"></textarea>';
        echo '<p>(Only the <code>client_email</code> and <code>private_key</code> are kept. The key is not shown again after saving.)</p>';
    }

        /**
         * Render the setting for the spreadsheet id.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_spreadsheet_id_setting() {

        O3PO_Settings::instance()->render_single_line_field('google_sheets_spreadsheet_id', null, 'off');
        echo '<p>(The part of the url of the sheet between <code>/spreadsheets/d/</code> and <code>/edit</code>. Pasting the full url also works.)</p>';
    }

        /**
         * Render the setting for the default range.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_default_range_setting() {

        O3PO_Settings::instance()->render_single_line_field('google_sheets_default_range', 'Sheet1!A:Z');
        echo '<p>(The part of the sheet to read: the name of the tab, an exclamation mark, and the columns, e.g., <code>Sheet1!A:Z</code>. Whole columns are read, so rows that are added later are picked up automatically; a fixed range like <code>Sheet1!A1:Z100</code> would stop after row 100. The first row must be the header. One column must contain the editor uuids or links to editor pages, and the first other column containing numbers is read as the number of handled papers. Other columns and rows without a uuid or number are ignored.)</p>';
    }

        /**
         * Render the connection test button and the result of the last test.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_connection_test_setting() {

        $transient = static::TEST_RESULT_TRANSIENT_PREFIX . get_current_user_id();
        $result = get_transient($transient);
        if(is_array($result) and isset($result['success']) and isset($result['message']))
        {
            delete_transient($transient);
            echo '<p style="font-weight:bold;color:' . ($result['success'] ? '#007017' : '#b32d2e') . ';">' . esc_html($result['message']) . '</p>';
        }

        // The buttons belong to forms printed in the footer: the surrounding settings form submits
        // its own 'action' field (and nonce), which would hijack requests to admin-post.php.
        add_action('admin_footer', array('O3PO_GoogleSheets', 'render_action_forms'));
        echo '<button type="submit" class="button" id="' . esc_attr(O3PO_Settings::instance()->get_plugin_name()) . '-settings-google_sheets_connection_test" form="o3po-google-sheets-' . esc_attr(static::TEST_ACTION) . '-form">Test connection</button> ';
        echo '<button type="submit" class="button" form="o3po-google-sheets-' . esc_attr(static::REFRESH_ACTION) . '-form">Update stored data now</button>';
        $stored = get_option(static::STORED_COUNTS_OPTION, array());
        if(is_array($stored) and isset($stored['counts']) and isset($stored['updated']))
            echo '<p>Currently stored: ' . esc_html(count($stored['counts'])) . ' editor(s), last updated ' . esc_html(gmdate('Y-m-d H:i', $stored['updated'])) . ' UTC.</p>' . static::render_skipped_rows($stored);
        echo '<p>(Reads the default range with the <em>saved</em> settings and reports how many rows could be used, without showing the content. Save your changes first.)</p>';
    }

        /**
         * Print the forms submitted by the buttons of the settings tab.
         *
         * To be added to the 'admin_footer' action.
         *
         * @since  0.6.0
         * @access public
         */
    public static function render_action_forms() {

        foreach(array(static::TEST_ACTION, static::REFRESH_ACTION) as $action)
        {
            echo '<form id="o3po-google-sheets-' . esc_attr($action) . '-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="' . esc_attr($action) . '" />';
            wp_nonce_field($action, $action . '_nonce');
            echo '</form>';
        }
    }

        /**
         * Record whether the stored service account key is to be removed.
         *
         * The box itself is not persisted.
         *
         * @since  0.6.0
         * @access public
         * @param  string $id    The field this was input to.
         * @param  string $input User input.
         * @return string Always 'unchecked'.
         */
    public static function validate_remove_service_account( $id, $input ) {

        static::$remove_service_account_requested = ($input === 'checked');

        return 'unchecked';
    }

        /**
         * Validate the service account key.
         *
         * Empty input keeps the stored key, invalid input is rejected.
         * Only the client email and private key are stored.
         *
         * @since  0.6.0
         * @access public
         * @param  string $id    The field this was input to.
         * @param  string $input User input.
         * @return string JSON encoded credentials.
         */
    public static function validate_service_account_json( $id, $input ) {

        $remove = static::$remove_service_account_requested;
        static::$remove_service_account_requested = false;

        $settings = O3PO_Settings::instance();
        $input = trim($input);

        if($input === '')
        {
            if($remove)
            {
                add_settings_error($id, 'service-account-removed', 'The stored Google service account key was removed.', 'updated');
                return '';
            }
            return $settings->get_field_value($id);
        }

        $credentials = static::parse_service_account_json($input);
        if(is_wp_error($credentials))
        {
            add_settings_error($id, 'service-account-invalid', $credentials->get_error_message() . ' The stored key was left unchanged.', 'error');
            return $settings->get_field_value($id);
        }

        return json_encode($credentials);
    }

        /**
         * Validate the spreadsheet id.
         *
         * Accepts the id or the full url of the sheet.
         *
         * @since  0.6.0
         * @access public
         * @param  string $id    The field this was input to.
         * @param  string $input User input.
         * @return string The spreadsheet id, or the stored value if the input was invalid.
         */
    public static function validate_spreadsheet_id( $id, $input ) {

        $input = trim($input);
        if($input === '')
            return '';

        if(preg_match('#/spreadsheets/d/([A-Za-z0-9_-]+)#u', $input, $matches) === 1)
            return $matches[1];
        if(preg_match('#^[A-Za-z0-9_-]+$#u', $input) === 1)
            return $input;

        add_settings_error($id, 'spreadsheet-id-invalid', "The spreadsheet ID '" . esc_html($input) . "' contains illegal characters. Field reset.", 'error');
        return O3PO_Settings::instance()->get_field_value($id);
    }

        /**
         * Validate the default range.
         *
         * @since  0.6.0
         * @access public
         * @param  string $id    The field this was input to.
         * @param  string $input User input.
         * @return string The trimmed range.
         */
    public static function validate_range( $id, $input ) {

        return trim(strip_tags($input));
    }

}
