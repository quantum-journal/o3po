<?php

/**
 * Class for displaying manuscripts ready to publish on the admin panel.
 *
 * @link       https://quantum-journal.org/o3po/
 * @since      0.4.0
 *
 * @package    O3PO
 * @subpackage O3PO/includes
 */

require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-settings.php';
require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-ready2publish-storage.php';

/**
 * Class for displaying manuscripts ready to publish on the admin panel.
 *
 * @since      0.4.0
 * @package    O3PO
 * @subpackage O3PO/includes
 * @author     Christian Gogolin <o3po@quantum-journal.org>
 */
class O3PO_Ready2PublishDashboard implements O3PO_SettingsSpecifyer {

        /**
         * The slug of this dashboard.
         *
         * @since    0.4.0
         * @access   protected
         * @var      string    $slug    The slug of this dashboard.
         */
    protected $slug;

        /**
         * The name of the plugin.
         *
         * @since    0.4.0
         * @access   protected
         * @var      string    $plugin_name    The name of the plugin.
         */
    protected $plugin_name;

        /**
         * The plugin pretty name
         *
         * @since    0.4.0
         * @access   protected
         * @var      string    $plugin_pretty_name    The pretty name of the plugin.
         */
    protected $plugin_pretty_name;

        /**
         * The title of this dashboard
         *
         * @since    0.4.0
         * @access   protected
         * @var      string    $title    The title of this dashboard.
         */
    protected $title;

        /**
         * The associated post type
         *
         * @since    0.4.0
         * @access   protected
         * @var      string    $associated_post_type    The post type that can be created with this dashboard.
         */
    protected static $associated_post_type = 'paper';

        /**
         * The meta fields to set
         *
         * @since    0.4.0
         * @access   protected
         * @var      array    $meta_fields_to_set_when_inserting_post    The meta fields to set when creating and inserting a post.
         */
    private static $meta_fields_to_set_when_inserting_post = [
        'eprint',
        'title',
        'corresponding_author_email',
        'abstract',
        'author_given_names',
        'author_surnames',
        'author_name_styles',
        'author_orcids',
        'number_award_numbers',
        'award_numbers',
        'funder_names',
        'funder_identifiers',
        'popular_summary',
        'feature_image_caption',
        'dissemination_multimedia',
        'fermats_library'
                                   ];

        /**
         * The storage from where to get manuscript information
         *
         * @since    0.4.0
         * @access   protected
         * @var      O3PO_Ready2Publish_Storage    $storage    The storage from where to get manuscript information.
         */
    private $storage;

        /**
         * Construct this dashboard.
         *
         * @since    0.4.0
         * @access   public
         * @param    string               $plugin_name                 The name of the plugin.
         * @param    string               $plugin_pretty_name          The pretty name of the plugin.
         * @param    string               $slug                        The slug of this dashboard.
         * @param    string               $title                       The title of this dashboard.
         * @param    string               O3PO_Ready2Publish_Storage   The storage from where this dashboard draws manuscript information.
         */
    public function __construct( $plugin_name, $plugin_pretty_name, $slug, $title, $storage ) {

        $this->plugin_name = $plugin_name;
        $this->slug = $slug;
        $this->title = $title;
        $this->plugin_pretty_name = $plugin_pretty_name;
        $this->storage = $storage;

    }

        /**
         * Specifies class specific settings sections and fields.
         *
         * To be called during during O3PO_Settings::configure().
         *
         * @since    0.4.0
         * @access   public
         * @param O3PO_Settings $settings Settings object.
         */
    public static function specify_settings( $settings ) {

        $settings->specify_field('invoice_header_img', 'Invoice header image', array('O3PO_Ready2PublishDashboard', 'render_invoice_header_img_setting'), 'ready2publish_settings', 'ready2publish_settings', array(), array($settings, 'trim_strip_tags'), '');

        $settings->specify_field('invoice_email', 'Invoice email', array('O3PO_Ready2PublishDashboard', 'render_invoice_email_setting'), 'ready2publish_settings', 'ready2publish_settings', array(), array($settings, 'validate_email'), '');

        $settings->specify_field('publisher_vat_number', 'Publisher VAT number', array('O3PO_Ready2PublishDashboard', 'render_publisher_vat_number_setting'), 'ready2publish_settings', 'ready2publish_settings', array(), array($settings, 'trim'), '');

        $settings->specify_field('default_vat_percent', 'Default VAT percent', array('O3PO_Ready2PublishDashboard', 'render_default_vat_percent_setting'), 'ready2publish_settings', 'ready2publish_settings', array(), array($settings, 'validate_non_negative_float'), '20');

        $settings->specify_field('invoice_footer', 'Invoice footer', array('O3PO_Ready2PublishDashboard', 'render_invoice_footer_setting'), 'ready2publish_settings', 'ready2publish_settings', array(), array($settings, 'trim'), '');


    }

        /**
         * Setup the dashboard box
         *
         * To be added to the 'wp_dashboard_setup' action.
         *
         * @since  0.4.0
         * @access public
         */
    public function wp_dashboard_setup() {

        wp_add_dashboard_widget($this->slug, esc_html($this->plugin_pretty_name . " " . $this->title), array($this, 'render_dashboard_widget'));
    }

        /**
         * Nonce action protecting the publish link of a manuscript
         *
         * @access private
         * @param  string|int $id The id of the manuscript
         * @return string
         */
    private static function publish_nonce_action( $id ) {

        return 'o3po-ready2publish-publish-' . $id;
    }

        /**
         * Render a single manuscript entry.
         *
         * @since    0.4.0
         * @access   public
         * @param   int    $id                The id of the manuscript
         * @param   string $action            The action appropriate for this entry, e.g., 'continue' or 'publish'
         * @return string The rendered manuscript list item.
         */
    public function render_manuscript_entry( $id, $action ) {

        $manuscript_info = $this->storage->get_manuscript($id);
        $settings = O3PO_Settings::instance();
        $out = "";
        $out .= '<li><div class="manuscript-ready2publish">';
        $out .= '<a style="display:inline-block;margin-right:5px" target="_blank" href="' . esc_attr($settings->get_field_value('arxiv_url_abs_prefix') . $manuscript_info['eprint']) . '">' . esc_html($manuscript_info['eprint']) . '</a>';
        $out .= '<div style="margin-left:5px">';
        $out .= '<div>Title: ' . esc_html($manuscript_info['title']) . '</div>';
        if(!empty($manuscript_info['ready2publish_comments']))
            $out .= '<div>Author comment: ' . esc_html($manuscript_info['ready2publish_comments']) . '</div>';
        if(!empty($manuscript_info['time_submitted']))
           $out .= '<div>Submitted: ' . gmdate("Y-m-d H:i:s", $manuscript_info['time_submitted']) . " GMT" . '</div>';
        if($manuscript_info['payment_method'] == 'invoice')
            $out .= '<div>Invoice: ' . "An invoice was requested!" . '</div>';
        $out .= '<div style="float:right">';
        $out .= '<span><a class="button-secondary" href="mailto:' . esc_attr($manuscript_info['corresponding_author_email']) . '">Email ' . esc_html($manuscript_info['corresponding_author_email']) . '</a></span>';
        $out .= '<span class=""><a class="button-secondary" target="_blank" href="/' . esc_attr($this->slug . '?action=' . 'show_invoice' . '&id=' . urlencode($id)) . '">' . "Create invoice" .  '</a></span>';
        $out .= '<span class=""><a class="button-secondary" href="/' . esc_attr($this->slug . '?action=' . $action . '&id=' . urlencode($id) . ($action === 'publish' ? '&_wpnonce=' . urlencode(wp_create_nonce(self::publish_nonce_action($id))) : '')) . '">' . ($action === 'continue' ? "Go to post" : "Begin publishing") .  '</a></span>';
        $out .= '</div>';
        $out .= '<div style="clear:both"></div>';
        $out .= '</div>';
        $out .= '</div></li>';

        return $out;
    }

        /**
         * Render the dashboard widget.
         *
         * @since    0.4.0
         * @access   public
         */
    public function render_dashboard_widget() {

        $partially_published_manuscripts = $this->storage->get_manuscripts('partial');
        if(!empty($partially_published_manuscripts))
        {
            echo '<h3>Partially published manuscripts</h3>';
            echo '<ul>';
            reset($partially_published_manuscripts);
            for(end($partially_published_manuscripts); ($id=key($partially_published_manuscripts))!==null; prev($partially_published_manuscripts))
            {
                echo $this->render_manuscript_entry($id, 'continue');
            }
            echo '</ul>';
        }

        $unprocessed_manuscripts = $this->storage->get_manuscripts('unprocessed');
        if(!empty($unprocessed_manuscripts))
        {
            echo '<h3>Manuscripts awaiting publication</h3>';
            echo '<ul>';
            reset($unprocessed_manuscripts);
            for(end($unprocessed_manuscripts); ($id=key($unprocessed_manuscripts))!==null; prev($unprocessed_manuscripts))
            {
                echo $this->render_manuscript_entry($id, 'publish');
            }
            echo '</ul>';
        }

        if(empty($partially_published_manuscripts) and empty($unprocessed_manuscripts))
            echo '<p>No manuscripts awaiting publication.</p>';
    }

        /**
         * Insert a post
         *
         * Inserts a post of the associated post type
         * generated from the manuscript information in storage.
         *
         * @since    0.4.0
         * @access   public
         * @param   int    $id                The id of the manuscript
         * @return int|WP_Error|null The new post ID, an insertion error, or null when insertion is skipped.
         */
    public function insert_post( $id ) {

            // Do nothing if in maintenance mode
        $settings = O3PO_Settings::instance();
        if($settings->get_field_value('maintenance_mode') !== 'unchecked')
            return;

            // Check if the user has permissions to save data
		if(!current_user_can('edit_posts'))
			return;

        $manuscript_info = $this->storage->get_manuscript($id);

        $post_type = static::$associated_post_type;
        $postarr = [
            'post_type' => $post_type,
                    ];
        $post_id = wp_insert_post($postarr, true);
        if(is_wp_error($post_id))
            return $post_id;
        else
        {
            update_post_meta($post_id, $post_type . '_number_authors', count($manuscript_info['author_name_styles']));
            foreach(static::$meta_fields_to_set_when_inserting_post as $field_id)
            {
                if (!array_key_exists($field_id, $manuscript_info))
                    continue;

                if(is_array($manuscript_info[$field_id]))
                {
                    $field_content = array();
                    foreach($manuscript_info[$field_id] as $key => $val)
                        $field_content[$key] = addslashes($val);
                }
                else
                {
                    $field_content = addslashes($manuscript_info[$field_id]);
                }
                update_post_meta($post_id, $post_type . '_' . $field_id,  $field_content);
            }

            update_post_meta($post_id, $post_type . '_ready2publish_storage_id', $id);
                // We also do a few more things that are normally done by the publication type class
            if(!empty($manuscript_info['feature_image_attachment_id']))
                set_post_thumbnail($post_id, $manuscript_info['feature_image_attachment_id']);
            wp_update_post( array('ID' => $post_id, 'post_title' => addslashes($manuscript_info['title']) ));
            update_post_meta( $post_id, $post_type . '_buffer_email', 'checked');

        }

        return $post_id;
    }

        /**
         * Insert and display a post
         *
         * Inserts a post of the associated post type
         * generated from the manuscript information in storage and
         * displays the post edit page.
         *
         * @since    0.4.0
         * @access   public
         * @param   int    $id                The id of the manuscript
         */
    public function insert_and_display_post( $id ) {

        $post_id = $this->insert_post($id);
        $this->display_post( $post_id );

    }

        /**
         * Display a post
         *
         * @since    0.4.0
         * @access   public
         * @param   int    $post_id                The post_id of the post to display
         */
    public function display_post( $post_id ) {

        if(is_wp_error($post_id))
            echo "ERROR: " . esc_html($post_id->get_error_message());
        else
        {
            wp_safe_redirect(admin_url('post.php?post=' . intval($post_id) . '&action=edit'));
            exit;
        }

    }

        /**
         * Adds a rewrite endpoint for the form.
         *
         * To be added to the 'init' action.
         *
         * @since    0.1.0
         * @access   public
         * */
    public function init() {

        add_rewrite_endpoint($this->slug, EP_ROOT);
    }

        /**
         * Parse dashboard requests
         *
         * Parse requests aimed at performing actions on manuscripts
         * such as starting or continuing the publishing process.
         *
         * @since    0.4.0
         * @access   public
         * @param   bool            $bool                Whether or not to parse the request.
         * @param   WP              $wp                  Current WordPress environment instance.
         * @param   array|string    $extra_query_vars    Extra passed query variables.
         * @return bool Whether WordPress should parse the request when it is not handled by this endpoint.
         */
    public function do_parse_request( $bool, $wp, $extra_query_vars ) {

        $home_path = parse_url(home_url(), PHP_URL_PATH);
        $path = trim(preg_replace("#\?.*#", '', preg_replace("#^/?{$home_path}/#", '/', esc_url(add_query_arg(array())))), '/' );

        if($path !== $this->slug)
            return $bool;

        $action = isset($_GET["action"]) ? $_GET["action"] : null;
        $id = isset($_GET["id"]) ? $_GET["id"] : null;

        switch($action)
        {
            case 'publish':
                if(!is_string($id))
                    break;
                if(!isset($_GET['_wpnonce']) or !is_string($_GET['_wpnonce']) or !wp_verify_nonce(wp_unslash($_GET['_wpnonce']), self::publish_nonce_action($id)))
                    echo "This link is invalid or expired. Please go back to the dashboard and try again.";
                else
                    $this->insert_and_display_post($id);
                break;
            case 'continue':
                if(!current_user_can('edit_posts'))
                    break;
                if(is_string($id) and isset($this->storage->get_all_manuscripts()[$id]))
                {
                    $post_eprint = $this->storage->get_manuscript($id)['eprint'];
                    $eprint_without_version = preg_replace('#v[0-9]+$#u', '', $post_eprint);
                    $post_id = $this->storage->post_id_for_eprint($eprint_without_version);
                    $this->display_post($post_id);
                }
                break;
            case 'show_invoice':
                if($id !== null)
                    $this->show_invoice($id);
                break;
            default:
                echo "unsupported action " . esc_html(is_string($action) ? $action : '');
        }
        exit();
    }

        /**
         * Render the setting for the invoice header image.
         *
         * @since    0.4.0
         * @access   public
         */
    public static function render_invoice_header_img_setting() {

        $settings = O3PO_Settings::instance();
        $settings->render_single_line_field('invoice_header_img');
        echo('<p>Path to the image to show in the head of invoices.</p>');
    }

        /**
         * Render the setting for the invoice email.
         *
         * @since    0.4.0
         * @access   public
         */
    public static function render_invoice_email_setting() {

        $settings = O3PO_Settings::instance();
        $settings->render_single_line_field('invoice_email');
        echo('<p>The email address of the publisher displayed on invoices.</p>');
    }

        /**
         * Render the setting for the default vat.
         *
         * @since    0.4.0
         * @access   public
         */
    public static function render_publisher_vat_number_setting() {

        $settings = O3PO_Settings::instance();
        $settings->render_single_line_field('publisher_vat_number');
        echo('<p>The VAT number of the publisher. Is printed on invoices.</p>');
    }

        /**
         * Render the setting for the default vat.
         *
         * @since    0.4.0
         * @access   public
         */
    public static function render_default_vat_percent_setting() {

        $settings = O3PO_Settings::instance();
        $settings->render_single_line_field('default_vat_percent');
        echo('<p>The default VAT for invoices in percent. The VAT can be manually changed on each invoice.</p>');
    }

        /**
         * Render the setting for the invoice header image.
         *
         * @since    0.4.0
         * @access   public
         */
    public static function render_invoice_footer_setting() {

        $settings = O3PO_Settings::instance();
        $settings->render_multi_line_field('invoice_footer');
        echo('<p>Text to put in the footer of invoices. May contain arbitrary html tags.</p>');
    }

        /**
         * Render the setting for the invoice header image.
         *
         * @since    0.4.0
         * @access   public
         * @param    int    $id    The id of the manuscript whose invoice to show.
         */
    public function show_invoice($id)
    {
		if(!current_user_can('edit_posts'))
			return;

        $settings = O3PO_Settings::instance();
        $manuscript = $this->storage->get_manuscript($id);

        $invoice_html = '';
        $invoice_html .= '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">' . "\n";
        $invoice_html .= '<html xmlns="http://www.w3.org/1999/xhtml">' . "\n";
        $invoice_html .= '<head><title></title><style type="text/css">';
        $invoice_html .= '@media print {@page {size: A4;} body {margin:25mm;} input, textarea {border: none !important;box-shadow: none !important;outline: none !important;font-family: inherit;
   font-size: inherit;} a, a:visited {color: blue;}} input:required:invalid {border: 3pt solid red;}';
        $invoice_html .= '</style>';
        $invoice_html .= '<script type="text/x-mathjax-config">
        MathJax.Hub.Config({
              tex2jax: {inlineMath: [[\'$\',\'$\'], [\'\\\\(\',\'\\\\)\']], processEscapes: true},
              TeX: {equationNumbers: {autoNumber: "AMS"}}
            });
        </script>';
        $invoice_html .= '<script type="text/javascript" src="' . esc_attr($settings->get_field_value('mathjax_url')) . '?config=TeX-AMS_CHTML"></script>';
        $invoice_html .= '</head>';
        $invoice_html .= '<body style="font-family:Sans-Serif;font-size:11pt;">';
        $invoice_html .= '<div>';
        $invoice_html .= '<div style="height:45mm;float:left">';
        $invoice_html .= '<img src="' . esc_attr($settings->get_field_value("invoice_header_img")) . '" style="width:6cm;" alt="header image">';
        $invoice_html .= '</div>';
        $invoice_html .= '<div style="width:6cm;float:right;text-align:right">' . "\n";
        $invoice_html .= '<strong>' . esc_html($settings->get_field_value('publisher')) . '</strong><br /><br />';

        foreach(["publisher_street_and_number", "publisher_zip_code_and_city", "publisher_country", "publisher_phone"] as $field)
        {
            if(!empty($settings->get_field_value($field)))
                $invoice_html .= esc_html($settings->get_field_value($field)) . '<br />';
        }
        if(!empty($settings->get_field_value("invoice_email")))
            $invoice_html .= '<a href="mailto:' . esc_attr($settings->get_field_value("invoice_email")) . '">' . esc_html($settings->get_field_value("invoice_email")) . '</a><br />';
        $invoice_html .= '<a href="' . esc_attr(get_site_url()) . '">' . esc_html(get_site_url()) . '</a><br />';
        if(!empty($settings->get_field_value('publisher_vat_number')))
            $invoice_html .= '<br /><strong>' . esc_html($settings->get_field_value('publisher_vat_number')) . '</strong><br />';
        $invoice_html .= '</div>';
        $invoice_html .= '<div style="clear:left"></div>';
        $invoice_html .= '<div>';
        $invoice_html .= '<textarea style="width:85mm;height:40mm;resize: none;">' . esc_html($manuscript['invoice_recipient'] . "\n" . $manuscript['invoice_address'] . (!empty($manuscript['invoice_vat_number']) ? "\nVat-Nr: " . $manuscript['invoice_vat_number'] : '')) . '</textarea>';
        $invoice_html .= '</div>';
        $invoice_html .= '<div style="margin-bottom:2em">';
        $invoice_html .= '<div style="float:left;font-size:16pt;">Invoice Nr. <input required style="font-size:16pt;"></div>';
        $invoice_html .= '<div style="float:right">Invoice date: <strong>' . esc_html(date('Y-m-d')) . '</strong></div>';
        $invoice_html .= '<div style="clear:both"></div>';
        $invoice_html .= '</div>';
        $invoice_html .= '<table style="width:100%;border-collapse: collapse;">
  <colgroup>
    <col span="1" style="width: 15%;">
    <col span="1" style="width: 50%;">
    <col span="1" style="width: 20%;">
    <col span="1" style="width: 15%;">
  </colgroup>
  <tr style="text-align:left;border-bottom: 1pt solid black;">
    <th >Quantity</th>
    <th>Description</th>
    <th style="text-align:right;">Price per item</th>
    <th style="text-align:right;">Total price</th>
  </tr>
  <tr>
    <td style="vertical-align: top;padding-top:1em;padding-bottom:1em">' . '<input style="width:6em;text-align:left" value="' . "1" . '" readonly="readonly">' . '</td>
    <!--<td style="vertical-align: top;padding-top:1em;padding-bottom:1em">Publication fee for article:<br /><textarea style="font-weight: bold;width:100%;resize: none;min-height: 5em;">' . esc_html($manuscript['title']) . '</textarea></td>-->
    <td style="vertical-align: top;padding-top:1em;padding-bottom:1em">Publication fee for article:<br /><strong>' . esc_html($manuscript['title']) . '</strong></td>
    <td style="vertical-align: bottom;text-align:right;padding-top:1em;padding-bottom:1em"><strong>' . '<input id="net-price-per-publication" class="oninput-updates-invoice" style="font-weight: bold;width:6em;text-align:right" value="' . esc_attr($manuscript['payment_amount']) . '">' . '</strong></td>
    <td style="vertical-align: bottom;text-align:right;padding-top:1em;padding-bottom:1em"><strong>' . '<input id="total-net-price" style="font-weight: bold;width:6em;text-align:right" value="' . esc_attr($manuscript['payment_amount']) . '" readonly="readonly">' . '</strong></td>
  </tr>

  <tr>
    <td style="vertical-align: top;padding-top:1em;padding-bottom:1em">' . '<input style="width:6em;text-align:left" value="' . "1" . '" readonly="readonly">' . '</td>
    <td style="vertical-align: top;padding-top:1em;padding-bottom:1em">Value added tax <input required id="vat-percent" class="oninput-updates-invoice" style="width:3em; text-align:right" value="' . $settings->get_field_value('default_vat_percent') . '">%</td>
    <td style="vertical-align: bottom;text-align:right;padding-top:1em;padding-bottom:1em"><strong>' . '<input id="vat-per-item" style="font-weight: bold;width:6em;text-align:right" value="' . "foo" . '" readonly="readonly">' . '</strong></td>
    <td style="vertical-align: bottom;text-align:right;padding-top:1em;padding-bottom:1em"><strong>' . '<input id="vat-total" style="font-weight: bold;width:6em;text-align:right" value="' . "foo" . '" readonly="readonly">' . '</strong></td>
  </tr>


  <tr style="border-top: 1pt solid black;">
    <td></td>
    <td></td>
    <td style="text-align:right;padding-top:1em;padding-bottom:1em"><strong>Total</strong></td>
    <td style="text-align:right;padding-top:1em;padding-bottom:1em">' . '<input id="invoice-total" style="font-weight: bold;width:6em;text-align:right" value="' . esc_attr($manuscript['payment_amount']) . '" readonly="readonly">' . '</td>
  </tr>
</table>';
        $invoice_html .= '<div style="margin-top:2em">' . $settings->get_field_value('invoice_footer') . '</div>';
        $invoice_html .= '</div>';
        $invoice_html .= '<script type="application/javascript">
function updateInvoice() {
  var netPricePerPublication = document.getElementById(\'net-price-per-publication\').value;
  document.getElementById(\'total-net-price\').value = netPricePerPublication;
  var net_price_string = document.getElementById(\'total-net-price\').value;
  var currency_symbol = net_price_string.substring(net_price_string.length - 1, net_price_string.length);
  net_price_string = parseFloat(net_price_string.substring(0, net_price_string.length - 1)).toFixed(2) + currency_symbol;
  document.getElementById(\'net-price-per-publication\').value = net_price_string
  document.getElementById(\'total-net-price\').value = net_price_string;
  var net_price = parseFloat(net_price_string.substring(0, net_price_string.length - 1));
  var vat = document.getElementById(\'vat-percent\').value * 0.01 * net_price;
  var vat_rounded = Math.round((vat + Number.EPSILON) * 100) / 100;
  var vat_rounded_str = vat_rounded.toFixed(2) + currency_symbol;
  document.getElementById(\'vat-per-item\').value = vat_rounded_str;
  document.getElementById(\'vat-total\').value = vat_rounded_str;
  var total = vat_rounded + net_price;
  document.getElementById(\'invoice-total\').value = total.toFixed(2) + currency_symbol;
}
var elements = document.getElementsByClassName(\'oninput-updates-invoice\');
for(var i=0; i<elements.length; i++) {
  elements[i].addEventListener(\'input\', updateInvoice);
  elements[i].addEventListener(\'propertychange\', updateInvoice);
}
document.addEventListener(\'DOMContentLoaded\', updateInvoice);
</script>';
        $invoice_html .= '</body>';
        $invoice_html .= '</html>';

        echo $invoice_html;

    }

        /**
         * Adds the meta box for ready2publish dashboard functionality
         * on the publication type edit page.
         *
         * @since    0.4.0
         * @access   public
         */
    public final function add_metabox() {

        add_meta_box(
            $this->slug . '_metabox',
            esc_html($this->plugin_pretty_name . " " . $this->title),
            array($this, 'render_metabox'),
            static::$associated_post_type,
            'side',
            'default'
                     );

	}

        /**
         * Render the meta box.
         *
         * @since    0.4.0
         * @access   public
         * @param    WP_Post     $post   The post for which to render the metabox.
         * */
    public function render_metabox( $post ) {

        $post_id = $post->ID;
        $post_type = get_post_type($post_id);
        $ready2publish_storage_id = get_post_meta( $post_id, $post_type . '_ready2publish_storage_id', true );
        if(!empty($ready2publish_storage_id))
        {
            $manuscript_info = $this->storage->get_manuscript($ready2publish_storage_id);
            if(!empty($manuscript_info['ready2publish_comments']))
            {
                echo '<div>The authors provided the following comments during submission of the final version:</div>';
                echo '<textarea rows="5" style="width:100%;">' . esc_html($manuscript_info['ready2publish_comments']) . '</textarea>';
            }
            $manuscript_info = $this->storage->get_manuscript($ready2publish_storage_id);
            if(!empty($manuscript_info['dissemination_multimedia']))
            {
                echo '<div>The authors provided the following multi media content that may be interesting to publish in some way via the large editor box at the top:</div>';
                echo '<textarea rows="10" style="width:100%;">' . esc_html($manuscript_info['dissemination_multimedia']) . '</textarea>';
            }
            $out = '';
            $out .= '<div>Quick actions:</div>';
            $out .= '<a class="button-secondary" type="button" href="mailto:' . esc_attr($manuscript_info['corresponding_author_email']) . '">' . "Email corresponding author" . '</a>';
            $out .= '<a class="button-secondary" type="button" target="_blank" href="/' . 'ready2publish-dashboard' . '?action=' . 'show_invoice' . '&id=' . urlencode($ready2publish_storage_id) . '">' . "Create invoice" .  '</a>';
            echo $out;
        }

    }

}
