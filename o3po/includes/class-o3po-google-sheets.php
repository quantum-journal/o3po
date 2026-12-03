<?php

/**
 * Encapsulates the interface with Google Sheets.
 *
 * @link       https://quantum-journal.org/o3po/
 * @since      0.4.1+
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
 * @since      0.4.1+
 * @package    O3PO
 * @subpackage O3PO/includes
 * @author     Christian Gogolin <o3po@quantum-journal.org>
 */
class O3PO_GoogleSheets {

        /**
         * Url at which access tokens are requested.
         *
         * @since 0.4.1+
         */
    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

        /**
         * OAuth2 scope requested for the access token (read-only).
         *
         * @since 0.4.1+
         */
    const SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

        /**
         * Base url of the Google Sheets API.
         *
         * @since 0.4.1+
         */
    const SHEETS_API_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

        /**
         * Prefix of the transient in which the access token is cached.
         *
         * @since 0.4.1+
         */
    const TOKEN_TRANSIENT_PREFIX = 'o3po_google_sheets_token_';

        /**
         * Prefix of the transient in which the result of the last connection test is passed to the settings page.
         *
         * @since 0.4.1+
         */
    const TEST_RESULT_TRANSIENT_PREFIX = 'o3po_google_sheets_test_result_';

        /**
         * Name of the admin-post action that runs the connection test.
         *
         * @since 0.4.1+
         */
    const TEST_ACTION = 'o3po_google_sheets_test';

        /**
         * Name of the settings tab (section) of the Google Sheets settings.
         *
         * @since 0.4.1+
         */
    const SETTINGS_SECTION = 'google_sheets_settings';

        /**
         * Whether the user ticked the box to remove the stored service account key.
         *
         * Set while validating the settings input by the remove checkbox
         * (which must be specified before the key field) and consumed by
         * the validation of the key field.
         *
         * @since  0.4.1+
         * @access private
         * @var    boolean $remove_service_account_requested
         */
    private static $remove_service_account_requested = false;

        /**
         * Encode data as base64url without padding as required for JWTs.
         *
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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

        $url = static::SHEETS_API_URL . rawurlencode($spreadsheet_id) . '/values/' . rawurlencode($range);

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
         * @since  0.4.1+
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
         * Turn rows of cell values into records keyed by the entries of the header row.
         *
         * The first row is the header. Short rows (Google omits trailing empty
         * cells) are padded with empty strings, surplus cells are dropped, and
         * columns with an empty header are ignored. Rows without any content are skipped.
         *
         * @since  0.4.1+
         * @access public
         * @param  array $values Rows as returned by get_values().
         * @return array List of associative arrays.
         */
    public static function values_to_records( $values ) {

        if(empty($values))
            return array();

        $header = array_map(function( $cell ) { return trim((string) $cell); }, array_values(array_shift($values)));

        $records = array();
        foreach($values as $row)
        {
            $row = array_values((array) $row);
            $record = array();
            $has_content = false;
            foreach($header as $i => $column)
            {
                if($column === '')
                    continue;
                $cell = isset($row[$i]) ? (string) $row[$i] : '';
                if(trim($cell) !== '')
                    $has_content = true;
                if(!array_key_exists($column, $record))
                    $record[$column] = $cell;
            }
            if($has_content)
                $records[] = $record;
        }

        return $records;
    }

        /**
         * Group records by the value of one column, e.g., by editor uuid.
         *
         * Records whose value in the column is empty or missing are dropped.
         * Keys are trimmed and lowercased so that they can be compared with uuids.
         *
         * @since  0.4.1+
         * @access public
         * @param  array  $records List of associative arrays as returned by values_to_records().
         * @param  string $column  Name of the column by whose values to group.
         * @return array Dictionary mapping column values to lists of records.
         */
    public static function group_records_by_column( $records, $column ) {

        $grouped = array();
        foreach($records as $record)
        {
            if(!isset($record[$column]))
                continue;
            $key = strtolower(trim($record[$column]));
            if($key === '')
                continue;
            $grouped[$key][] = $record;
        }

        return $grouped;
    }

        /**
         * Test the connection using the saved settings.
         *
         * @since  0.4.1+
         * @access public
         * @return array Array with the keys 'success' (boolean) and 'message' (string).
         */
    public static function test_connection() {

        $values = static::get_configured_values();
        if(is_wp_error($values))
            return array('success' => false, 'message' => $values->get_error_message());

        $rows = count($values);

        return array(
            'success' => true,
            'message' => 'Connection successful. Read ' . $rows . ' non-empty row' . ($rows === 1 ? '' : 's') . ' from the configured range.',
                     );
    }

        /**
         * Handle the request of the connection test button on the settings page.
         *
         * To be added to the 'admin_post_o3po_google_sheets_test' action.
         *
         * @since  0.4.1+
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
         * @since  0.4.1+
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
        $settings->specify_field('google_sheets_default_range', 'Default range', array('O3PO_GoogleSheets', 'render_default_range_setting'), $section, $section, array(), array('O3PO_GoogleSheets', 'validate_range'), '');
        $settings->specify_field('google_sheets_connection_test', 'Connection test', array('O3PO_GoogleSheets', 'render_connection_test_setting'), $section, $section, array(), null, '');
    }

        /**
         * Render the head of the Google Sheets settings part.
         *
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
         * @access public
         */
    public static function render_spreadsheet_id_setting() {

        O3PO_Settings::instance()->render_single_line_field('google_sheets_spreadsheet_id', null, 'off');
        echo '<p>(The part of the url of the sheet between <code>/spreadsheets/d/</code> and <code>/edit</code>. Pasting the full url also works.)</p>';
    }

        /**
         * Render the setting for the default range.
         *
         * @since  0.4.1+
         * @access public
         */
    public static function render_default_range_setting() {

        O3PO_Settings::instance()->render_single_line_field('google_sheets_default_range', 'Sheet1!A1:Z100');
        echo '<p>(The range in A1 notation that is read by default. Start with the name of the sheet/tab.)</p>';
    }

        /**
         * Render the connection test button and the result of the last test.
         *
         * @since  0.4.1+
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

        wp_nonce_field(static::TEST_ACTION, static::TEST_ACTION . '_nonce');
        echo '<button type="submit" class="button" id="' . esc_attr(O3PO_Settings::instance()->get_plugin_name()) . '-settings-google_sheets_connection_test" formnovalidate="formnovalidate" formmethod="post" formaction="' . esc_url(admin_url('admin-post.php?action=' . static::TEST_ACTION)) . '">Test connection</button>';
        echo '<p>(Tests reading the default range with the <em>saved</em> settings. Save your changes first.)</p>';
    }

        /**
         * Record whether the stored service account key is to be removed.
         *
         * The box itself is not persisted.
         *
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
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
         * @since  0.4.1+
         * @access public
         * @param  string $id    The field this was input to.
         * @param  string $input User input.
         * @return string The trimmed range.
         */
    public static function validate_range( $id, $input ) {

        return trim(strip_tags($input));
    }

}
