<?php

require_once dirname( __FILE__ ) . '/../o3po/includes/class-o3po-google-sheets.php';
require_once dirname( __FILE__ ) . '/O3PO_SettingsTest.php';

class O3PO_GoogleSheetsTest extends O3PO_TestCase
{

    private $private_key_pem;
    private $public_key_pem;
    private $credentials;

    protected function setUp(): void {

        global $fake_http_responses, $fake_http_requests, $get_transient_returns, $set_transient_calls;

        $key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
        openssl_pkey_export($key, $this->private_key_pem);
        $this->public_key_pem = openssl_pkey_get_details($key)['key'];
        $this->credentials = array('client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $this->private_key_pem);

        $fake_http_responses = array();
        $fake_http_requests = array();
        $get_transient_returns = false;
        $set_transient_calls = array();
    }

    protected function tearDown(): void {

        global $fake_http_responses, $get_transient_returns, $options;

        $fake_http_responses = array();
        $get_transient_returns = false;
        unset($options['o3po-settings']['google_sheets_service_account_json']);
    }

    private function token_response( $token='token123' ) {

        return array('response' => array('code' => 200), 'body' => json_encode(array('access_token' => $token, 'expires_in' => 3600)));
    }

    private function values_response( $values ) {

        return array('response' => array('code' => 200), 'body' => json_encode(array('range' => 'Sheet1!A1:C3', 'majorDimension' => 'ROWS', 'values' => $values)));
    }

    private function error_response( $code, $body ) {

        return array('response' => array('code' => $code), 'body' => json_encode($body));
    }

    public function test_base64url_encode() {

        $this->assertSame('-_8', O3PO_GoogleSheets::base64url_encode("\xfb\xff"));
    }

    public function test_create_signed_jwt() {

        $jwt = O3PO_GoogleSheets::create_signed_jwt($this->credentials, 1000);

        list($header, $claims, $signature) = explode('.', $jwt);
        $this->assertSame(array('alg' => 'RS256', 'typ' => 'JWT'), json_decode(base64_decode(strtr($header, '-_', '+/')), true));
        $this->assertSame(array(
            'iss' => 'reader@project.iam.gserviceaccount.com',
            'scope' => 'https://www.googleapis.com/auth/spreadsheets.readonly',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => 1000,
            'exp' => 4600,
                          ), json_decode(base64_decode(strtr($claims, '-_', '+/')), true));
        $this->assertSame(1, openssl_verify($header . '.' . $claims, base64_decode(strtr($signature, '-_', '+/')), $this->public_key_pem, OPENSSL_ALGO_SHA256));
    }

    public function test_parse_service_account_json() {

        $parsed = O3PO_GoogleSheets::parse_service_account_json(json_encode(array('type' => 'service_account', 'client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $this->private_key_pem, 'project_id' => 'x')));
        $this->assertSame($this->credentials, $parsed);

        foreach(array(
                    'not json',
                    json_encode(array('private_key' => $this->private_key_pem)),
                    json_encode(array('client_email' => 'not an email', 'private_key' => $this->private_key_pem)),
                    json_encode(array('client_email' => 'reader@project.iam.gserviceaccount.com')),
                    json_encode(array('client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => 'garbage')),
                ) as $invalid)
            $this->assertInstanceOf(WP_Error::class, O3PO_GoogleSheets::parse_service_account_json($invalid), $invalid);
    }

    public function test_get_values_requests_token_then_reads_range() {

        global $fake_http_responses, $fake_http_requests, $set_transient_calls;

        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->token_response('abc');
        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/'] = $this->values_response(array(array('uuid', 'note'), array('1', 'x')));

        $values = O3PO_GoogleSheets::get_values('sheet-id_1', 'My Sheet!A1:Z100', $this->credentials);

        $this->assertSame(array(array('uuid', 'note'), array('1', 'x')), $values);
        $this->assertCount(2, $fake_http_requests);
        $this->assertSame('POST', $fake_http_requests[0]['method']);
        $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $fake_http_requests[0]['args']['body']['grant_type']);
        $this->assertCount(3, explode('.', $fake_http_requests[0]['args']['body']['assertion']));
        $this->assertSame('GET', $fake_http_requests[1]['method']);
        $this->assertSame('https://sheets.googleapis.com/v4/spreadsheets/sheet-id_1/values/My%20Sheet%21A1%3AZ100?valueRenderOption=UNFORMATTED_VALUE', $fake_http_requests[1]['url']);
        $this->assertSame('Bearer abc', $fake_http_requests[1]['args']['headers']['Authorization']);
        $this->assertCount(1, $set_transient_calls);
        $this->assertSame('abc', $set_transient_calls[0][1]);
        $this->assertSame(55 * 60, $set_transient_calls[0][2]);
    }

    public function test_get_values_uses_cached_token() {

        global $fake_http_responses, $fake_http_requests, $get_transient_returns;

        $get_transient_returns = 'cached';
        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/'] = $this->values_response(array());

        $this->assertSame(array(), O3PO_GoogleSheets::get_values('id', 'Sheet1', $this->credentials));
        $this->assertCount(1, $fake_http_requests);
        $this->assertSame('Bearer cached', $fake_http_requests[0]['args']['headers']['Authorization']);
    }

    public function test_get_values_refreshes_rejected_cached_token_once() {

        global $fake_http_responses, $fake_http_requests, $get_transient_returns;

        $get_transient_returns = 'revoked';
        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->token_response('fresh');
        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/'] = function( $method, $url, $args ) {
            return $args['headers']['Authorization'] === 'Bearer fresh' ? $this->values_response(array(array('a'))) : $this->error_response(401, array('error' => array('message' => 'Invalid Credentials')));
        };

        $this->assertSame(array(array('a')), O3PO_GoogleSheets::get_values('id', 'Sheet1', $this->credentials));
        $this->assertCount(3, $fake_http_requests);
    }

    public function test_get_values_reports_google_errors() {

        global $fake_http_responses;

        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->error_response(400, array('error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'));
        $result = O3PO_GoogleSheets::get_values('id', 'Sheet1', $this->credentials);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertStringContains('Invalid JWT Signature.', $result->get_error_message());

        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->token_response();
        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/'] = $this->error_response(403, array('error' => array('code' => 403, 'message' => 'The caller does not have permission')));
        $result = O3PO_GoogleSheets::get_values('id', 'Sheet1', $this->credentials);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertStringContains('403', $result->get_error_message());
        $this->assertStringContains('The caller does not have permission', $result->get_error_message());

        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/'] = new WP_Error('http_request_failed', 'timeout');
        $this->assertSame('timeout', O3PO_GoogleSheets::get_values('id', 'Sheet1', $this->credentials)->get_error_message());

        $this->assertInstanceOf(WP_Error::class, O3PO_GoogleSheets::get_values('', 'Sheet1', $this->credentials));
        $this->assertInstanceOf(WP_Error::class, O3PO_GoogleSheets::get_values('id', '', $this->credentials));
    }

    public function test_extract_uuidv4_only_accepts_valid_uuidv4s() {

        $uuid = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        $this->assertSame($uuid, O3PO_GoogleSheets::extract_uuidv4($uuid));
        $this->assertSame($uuid, O3PO_GoogleSheets::extract_uuidv4('https://example.org/editor/' . strtoupper($uuid) . '/'));
        $this->assertNull(O3PO_GoogleSheets::extract_uuidv4('3f1c2a4e-5b6d-1c7e-8f90-a1b2c3d4e5f6')); // version 1
        $this->assertNull(O3PO_GoogleSheets::extract_uuidv4('3f1c2a4e-5b6d-4c7e-0f90-a1b2c3d4e5f6')); // invalid variant
        $this->assertNull(O3PO_GoogleSheets::extract_uuidv4('x' . $uuid . '0'));
        $this->assertNull(O3PO_GoogleSheets::extract_uuidv4(12));
        $this->assertSame($uuid, O3PO_GoogleSheets::extract_uuidv4('3f1c2a4e-5b6d-1c7e-8f90-a1b2c3d4e5f6 ' . $uuid));
    }

    public function test_parse_handled_papers() {

        $a = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        $b = '0a1b2c3d-4e5f-4a6b-9c7d-8e9f0a1b2c3d';
        $c = '11111111-2222-4333-8444-555555555555';

        $result = O3PO_GoogleSheets::parse_handled_papers(array(
            array('Name', 'Editor page', 'Comment', 'Handled papers', 'Other count'),
            array('Alice', 'https://example.org/editor/' . strtoupper($a) . '/', 'n/a', ' 12 ', '7'),
            array('Bob', $b, '', '0'),
            array('No link', '', '', '5'),
            array('Carol', 'https://example.org/editor/not-a-uuid/', '', '5'),
            array('Dan', $c, '', 'many'),
            array('Dan again', $c),
            array('Alice duplicate', $a, '', '99'),
            array(),
            array('', '', '', ''),
            array('Eve', $c, '', '4'),
                                                                ));

        $this->assertSame(array($a => 12, $b => 0, $c => 4), $result['counts']);
        $this->assertSame('Handled papers', $result['header']);
        $this->assertSame(3, $result['rows_read']);
        $this->assertSame(5, $result['rows_skipped']);
        $this->assertSame(array(
            array('row' => 4, 'uuid' => null, 'reason' => 'no editor uuid'),
            array('row' => 5, 'uuid' => null, 'reason' => 'no editor uuid'),
            array('row' => 6, 'uuid' => $c, 'reason' => 'no number'),
            array('row' => 7, 'uuid' => $c, 'reason' => 'no number'),
            array('row' => 8, 'uuid' => $a, 'reason' => 'duplicate uuid'),
                          ), $result['skipped']);
        $this->assertSame('row 4 (no editor uuid); row 5 (no editor uuid); and 3 more', O3PO_GoogleSheets::describe_skipped_rows($result['skipped'], 2));
    }

    public function test_parse_handled_papers_with_uuid_after_counts_and_unusual_columns() {

        $a = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        $result = O3PO_GoogleSheets::parse_handled_papers(array(
            array('', 'Papers', 'Editor'),
            array('Alice', '8', $a),
            array('Bob', '3', 'no uuid'),
                                                                ));

        $this->assertSame(array($a => 8), $result['counts']);
        $this->assertSame('Papers', $result['header']);
        $this->assertSame(1, $result['rows_skipped']);
    }

    public function test_parse_handled_papers_errors() {

        $a = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        foreach(array(
                    array(),
                    array(array('Editor', 'Papers')),
                    array(array('Editor', 'Papers'), array('Alice', '5')),
                    array(array('Editor', 'Papers'), array($a, 'five')),
                ) as $values)
            $this->assertInstanceOf(WP_Error::class, O3PO_GoogleSheets::parse_handled_papers($values));
    }

    public function test_service_account_json_validation() {

        global $options;

        O3PO_SettingsTest::get_settings();
        $json = json_encode(array('client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $this->private_key_pem, 'extra' => 'dropped'));

        $stored = O3PO_GoogleSheets::validate_service_account_json('google_sheets_service_account_json', $json);
        $this->assertSame($this->credentials, json_decode($stored, true));
        $options['o3po-settings']['google_sheets_service_account_json'] = $stored;

        $this->assertSame($stored, O3PO_GoogleSheets::validate_service_account_json('google_sheets_service_account_json', ''));
        $this->assertSame($stored, O3PO_GoogleSheets::validate_service_account_json('google_sheets_service_account_json', 'garbage'));

        O3PO_GoogleSheets::validate_remove_service_account('google_sheets_remove_service_account', 'checked');
        $this->assertSame('', O3PO_GoogleSheets::validate_service_account_json('google_sheets_service_account_json', ''));
        // The request to remove applies only once
        $this->assertSame($stored, O3PO_GoogleSheets::validate_service_account_json('google_sheets_service_account_json', ''));
    }

    public function test_spreadsheet_id_validation() {

        O3PO_SettingsTest::get_settings();

        $this->assertSame('1aB-c_D', O3PO_GoogleSheets::validate_spreadsheet_id('google_sheets_spreadsheet_id', ' 1aB-c_D '));
        $this->assertSame('1aB-c_D', O3PO_GoogleSheets::validate_spreadsheet_id('google_sheets_spreadsheet_id', 'https://docs.google.com/spreadsheets/d/1aB-c_D/edit#gid=0'));
        $this->assertSame('', O3PO_GoogleSheets::validate_spreadsheet_id('google_sheets_spreadsheet_id', ''));
        $this->assertSame('', O3PO_GoogleSheets::validate_spreadsheet_id('google_sheets_spreadsheet_id', 'bad id/with<stuff>'));
    }

    public function test_connection_test_and_settings_rendering() {

        global $fake_http_responses, $options;

        $settings = O3PO_SettingsTest::get_settings();

        $result = O3PO_GoogleSheets::test_connection();
        $this->assertFalse($result['success']);
        $this->assertStringContains('No valid service account key', $result['message']);

        $options['o3po-settings']['google_sheets_service_account_json'] = json_encode($this->credentials);
        $options['o3po-settings']['google_sheets_spreadsheet_id'] = 'id';
        $options['o3po-settings']['google_sheets_default_range'] = 'Sheet1!A1:B2';
        $uuid = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->token_response();
        $fake_http_responses['https://sheets.googleapis.com/v4/spreadsheets/id/values/Sheet1%21A1%3AB2'] = $this->values_response(array(array('Editor', 'Papers handled'), array('https://example.org/editor/' . $uuid, '4'), array('incomplete')));
        try
        {
            $result = O3PO_GoogleSheets::test_connection();
            $this->assertTrue($result['success']);
            $this->assertStringContains('Successfully read 1 data row (1 incomplete or duplicate row ignored: row 3 (no editor uuid))', $result['message']);
            $this->assertStringContains('"Papers handled"', $result['message']);

            ob_start();
            O3PO_GoogleSheets::render_stored_service_account_setting();
            O3PO_GoogleSheets::render_service_account_json_setting();
            $html = ob_get_clean();
            $this->assertStringContains('reader@project.iam.gserviceaccount.com', $html);
            $this->assertStringNotContains('BEGIN PRIVATE KEY', $html);
        }
        finally
        {
            unset($options['o3po-settings']['google_sheets_spreadsheet_id'], $options['o3po-settings']['google_sheets_default_range']);
        }
    }

    public function test_refresh_stores_only_complete_entries_and_keeps_data_on_errors() {

        global $fake_http_responses, $options;

        $options['o3po-settings']['google_sheets_service_account_json'] = json_encode($this->credentials);
        $options['o3po-settings']['google_sheets_spreadsheet_id'] = 'id';
        $options['o3po-settings']['google_sheets_default_range'] = 'Sheet1!A1:B4';
        $uuid1 = '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6';
        $uuid2 = '0a1b2c3d-4e5f-4a6b-9c7d-8e9f0a1b2c3d';
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/id/values/Sheet1%21A1%3AB4';
        $fake_http_responses['https://oauth2.googleapis.com/token'] = $this->token_response();
        $fake_http_responses[$url] = $this->values_response(array(array('Editor', 'Papers handled'), array('https://example.org/editor/' . $uuid1, '4'), array($uuid2, '0'), array('', '7'), array('https://example.org/editor/11111111-2222-4333-8444-555555555555', '')));
        try
        {
            $this->assertNull(O3PO_GoogleSheets::get_stored_handled_papers_count($uuid1));

            $this->assertFalse(is_wp_error(O3PO_GoogleSheets::refresh_stored_handled_papers()));
            $this->assertSame(4, O3PO_GoogleSheets::get_stored_handled_papers_count($uuid1));
            $this->assertSame(0, O3PO_GoogleSheets::get_stored_handled_papers_count($uuid2));
            $this->assertNull(O3PO_GoogleSheets::get_stored_handled_papers_count('11111111-2222-4333-8444-555555555555'));
            $this->assertCount(2, $options[O3PO_GoogleSheets::STORED_COUNTS_OPTION]['counts']);

            $fake_http_responses[$url] = $this->error_response(500, array('error' => array('message' => 'boom')));
            $this->assertTrue(is_wp_error(O3PO_GoogleSheets::refresh_stored_handled_papers()));
            $this->assertSame(4, O3PO_GoogleSheets::get_stored_handled_papers_count($uuid1));

            unset($options['o3po-settings']['google_sheets_service_account_json']);
            $this->assertTrue(is_wp_error(O3PO_GoogleSheets::refresh_stored_handled_papers()));
            $this->assertNull(O3PO_GoogleSheets::get_stored_handled_papers_count($uuid1));
        }
        finally
        {
            unset($options['o3po-settings']['google_sheets_spreadsheet_id'], $options['o3po-settings']['google_sheets_default_range'], $options[O3PO_GoogleSheets::STORED_COUNTS_OPTION]);
        }
    }

    public function test_dashboard_widget_shows_count_and_date_of_stored_data() {

        global $options;

        $options[O3PO_GoogleSheets::STORED_COUNTS_OPTION] = array('counts' => array('a' => 1, 'b' => 0), 'header' => 'Papers', 'updated' => 86400, 'skipped' => array(array('row' => 4, 'uuid' => 'u-1', 'reason' => 'no number')));
        try
        {
            ob_start();
            O3PO_GoogleSheets::render_dashboard_widget();
            $html = ob_get_clean();
            $this->assertStringContains('Data for 2 editors was fetched on 1970-01-02 00:00 UTC', $html);
            $this->assertStringContains('1 incomplete or duplicate row was ignored: row 4 (uuid u-1, no number)', $html);
            $this->assertSame('1970-01-02', gmdate('Y-m-d', O3PO_GoogleSheets::get_stored_handled_papers_date()));
            $this->assertStringContains('Refresh', $html);
            $this->assertStringContains('o3po_return_to_dashboard', $html);

            unset($options[O3PO_GoogleSheets::STORED_COUNTS_OPTION]);
            ob_start();
            O3PO_GoogleSheets::render_dashboard_widget();
            $this->assertStringContains('No data has been fetched yet', ob_get_clean());
        }
        finally
        {
            unset($options[O3PO_GoogleSheets::STORED_COUNTS_OPTION]);
        }
    }

    public function test_action_forms_are_separate_from_the_settings_form() {

        ob_start();
        O3PO_GoogleSheets::render_connection_test_setting();
        $buttons = ob_get_clean();
        ob_start();
        O3PO_GoogleSheets::render_action_forms();
        $forms = ob_get_clean();

        foreach(array(O3PO_GoogleSheets::TEST_ACTION, O3PO_GoogleSheets::REFRESH_ACTION) as $action)
        {
            $this->assertStringContains('form="o3po-google-sheets-' . $action . '-form"', $buttons);
            $this->assertStringContains('<form id="o3po-google-sheets-' . $action . '-form"', $forms);
            $this->assertStringContains('name="action" value="' . $action . '"', $forms);
        }
    }

}
