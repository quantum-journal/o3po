<?php

require_once dirname( __FILE__ ) . '/../o3po/includes/class-o3po-google-sheets.php';
require_once dirname( __FILE__ ) . '/../tests/O3PO_SettingsTest.php';

/**
 * Tests O3PO_GoogleSheets against a real Google Sheet containing fake data.
 *
 * Fails unless the environment variables O3PO_TEST_GOOGLE_SERVICE_ACCOUNT_JSON
 * and O3PO_TEST_GOOGLE_SPREADSHEET_ID are set, to avoid silently skipping it. The optional variable
 * O3PO_TEST_GOOGLE_RANGE overrides the default range 'Sheet1!A:Z'.
 *
 * The sheet must contain at least the following (columns A to D, row 1 is the header).
 * Further rows, columns and rows with other editors may be added freely, as the
 * tests only check that the entries below are found:
 *
 *   Name              | Editor page                                                     | Comment      | Handled papers
 *   Alice             | https://example.org/editor/3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6/ |              | 12
 *   Bob               | 0a1b2c3d-4e5f-4a6b-9c7d-8e9f0a1b2c3d                            | needs review | 0
 *   Carol             | https://example.org/editor/11111111-2222-4333-8444-555555555555/ |              | 7
 *   No link           |                                                                 |              | 5
 *   Frank             | 22222222-3333-4444-8555-666666666666                            |              |
 *   Alice (duplicate) | 3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6                            |              | 99
 */
class O3PO_GoogleSheetsLiveTest extends O3PO_TestCase
{

    private $credentials_json;
    private $spreadsheet_id;
    private $range;

    protected function setUp(): void {

        global $fake_http_responses, $get_transient_returns, $options;

        $this->credentials_json = getenv('O3PO_TEST_GOOGLE_SERVICE_ACCOUNT_JSON');
        $this->spreadsheet_id = getenv('O3PO_TEST_GOOGLE_SPREADSHEET_ID');
        $this->range = getenv('O3PO_TEST_GOOGLE_RANGE') ?: 'Sheet1!A:Z';

        if(empty($this->credentials_json) or empty($this->spreadsheet_id))
            $this->fail('O3PO_TEST_GOOGLE_SERVICE_ACCOUNT_JSON and O3PO_TEST_GOOGLE_SPREADSHEET_ID must be set (as repository secrets in CI), so that this test cannot be silently skipped.');

        O3PO_SettingsTest::get_settings();
        $credentials = O3PO_GoogleSheets::parse_service_account_json($this->credentials_json);
        $this->assertNotInstanceOf(WP_Error::class, $credentials, 'The service account JSON in O3PO_TEST_GOOGLE_SERVICE_ACCOUNT_JSON is not usable.');

        $options['o3po-settings']['google_sheets_service_account_json'] = json_encode($credentials);
        $options['o3po-settings']['google_sheets_spreadsheet_id'] = $this->spreadsheet_id;
        $options['o3po-settings']['google_sheets_default_range'] = $this->range;

        $get_transient_returns = false;
        // Let the requests to Google through to the real network instead of answering them with canned responses.
        $fake_http_responses = array(
            'https://oauth2.googleapis.com/' => array(static::class, 'real_http_request'),
            'https://sheets.googleapis.com/' => array(static::class, 'real_http_request'),
                                     );
    }

    protected function tearDown(): void {

        global $fake_http_responses, $options;

        $fake_http_responses = array();
        unset($options['o3po-settings']['google_sheets_service_account_json'], $options['o3po-settings']['google_sheets_spreadsheet_id'], $options['o3po-settings']['google_sheets_default_range']);
    }

    public static function real_http_request( $method, $url, $args ) {

        $headers = array();
        foreach(isset($args['headers']) ? $args['headers'] : array() as $name => $value)
            $headers[] = $name . ': ' . $value;

        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
                                ));
        if($method === 'POST')
        {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($args['body']));
        }
        $body = curl_exec($curl);
        if($body === false)
            return new WP_Error('http_request_failed', curl_error($curl));

        return array('response' => array('code' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE)), 'body' => $body);
    }

    public function test_read_handled_papers_from_real_sheet() {

        $result = O3PO_GoogleSheets::get_handled_papers();

        $this->assertNotInstanceOf(WP_Error::class, $result, is_wp_error($result) ? $result->get_error_message() : '');
        foreach(array(
            '3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6' => 12,
            '0a1b2c3d-4e5f-4a6b-9c7d-8e9f0a1b2c3d' => 0,
            '11111111-2222-4333-8444-555555555555' => 7,
                ) as $uuid => $count)
            $this->assertSame($count, $result['counts'][$uuid], 'Wrong count for ' . $uuid);
        $this->assertArrayNotHasKey('22222222-3333-4444-8555-666666666666', $result['counts']);
        $this->assertSame('Handled papers', $result['header']);
        $this->assertGreaterThanOrEqual(3, $result['rows_read']);
        $this->assertSame($result['rows_read'], count($result['counts']));
        $this->assertGreaterThanOrEqual(3, $result['rows_skipped']);

        $reasons = array();
        foreach($result['skipped'] as $entry)
            if(!empty($entry['uuid']))
                $reasons[$entry['uuid']][] = $entry['reason'];
        $this->assertContains('no number', $reasons['22222222-3333-4444-8555-666666666666']);
        $this->assertContains('duplicate uuid', $reasons['3f1c2a4e-5b6d-4c7e-8f90-a1b2c3d4e5f6']);
    }

    public function test_connection_test_message_with_real_sheet() {

        $result = O3PO_GoogleSheets::test_connection();

        $this->assertTrue($result['success'], $result['message']);
        $this->assertMatchesRegularExpression('#Successfully read \d+ data rows? \(\d+ incomplete or duplicate rows? ignored: #', $result['message']);
        $this->assertStringContains('"Handled papers"', $result['message']);
    }

    public function test_unknown_spreadsheet_reports_googles_error() {

        $credentials = O3PO_GoogleSheets::parse_service_account_json($this->credentials_json);

        $result = O3PO_GoogleSheets::get_values('doesNotExist0123456789', $this->range, $credentials);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertMatchesRegularExpression('#HTTP status (403|404)#', $result->get_error_message());
    }

}
