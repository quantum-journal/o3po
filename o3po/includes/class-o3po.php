<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://quantum-journal.org/o3po/
 * @since      0.1.0
 *
 * @package    O3PO
 * @subpackage O3PO/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      0.1.0
 * @package    O3PO
 * @subpackage O3PO/includes
 * @author     Christian Gogolin <o3po@quantum-journal.org>
 */
class O3PO {

        /**
         * The unique identifier of this plugin.
         *
         * @since    0.1.0
         * @access   protected
         * @var      string    $plugin_name    The string used to uniquely identify this plugin.
         */
	protected $plugin_name;

        /**
         * The human readable name of this plugin.
         *
         * @since    0.1.0
         * @access   protected
         * @var      string    $plugin_pretty_name    The human readable name of this plugin.
         */
	protected $plugin_pretty_name;

        /**
         * The current version of the plugin.
         *
         * @since    0.1.0
         * @access   protected
         * @var      string    $version    The current version of the plugin.
         */
	protected $version;

        /**
         * The loader that's responsible for maintaining and registering all hooks that power
         * the plugin.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_Loader    $loader    Maintains and registers all hooks for the plugin.
         */
	protected $loader;

        /**
         * The environment object from which information about the environment this plugin is running in can be obtained.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_Environment    $environment    Provides information about the environment the plugin is running in.
         */
	protected $environment;

        /**
         * The primary journal.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_Journal    $journal    The primary journal.
         */
	protected $journal;

        /**
         * The secondary journal.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_Journal    $journal_secondary    The secondary journal.
         */
	protected $journal_secondary;

        /**
         * The ready to publish storage.
         *
         * @since    0.4.0
         * @access   protected
         * @var      O3PO_Ready2Publish_Storage    $ready2publish_storage    The ready to publish storage.
         */
	protected $ready2publish_storage;

        /**
         * The ready to publish form.
         *
         * @since    0.4.0
         * @access   protected
         * @var      O3PO_Ready2Publish_Form    $ready2publish_form    The ready to publish form.
         */
	protected $ready2publish_form;

        /**
         * The ready to publish dashboard.
         *
         * @since    0.4.0
         * @access   protected
         * @var      O3PO_Ready2Publish_Dashboard    $ready2publish_dashboard    The ready to publish dashboard.
         */
    protected $ready2publish_dashboard;

        /**
         * The primary publication type.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_PrimaryPublicationType    $primary_publication_type    The primary publication type.
         */
	protected $primary_publication_type;

        /**
         * The secondary publication type.
         *
         * @since    0.1.0
         * @access   protected
         * @var      O3PO_SecondaryPublicationType    $secondary_publication_type    The secondary publiction type.
         */
	protected $secondary_publication_type;

        /**
         * Define the core functionality of the plugin.
         *
         * Set the plugin name and the plugin version that can be used throughout the plugin.
         * Load the dependencies, define the locale, and set the hooks for the admin area and
         * the public-facing side of the site.
         *
         * @since    0.1.0
         * @access   public
         * @param    string     $plugin_name          Simplified name of the plugin
         * @param    string     $plugin_pretty_name   Pretty name of the plugin
         * @param    string     $version              Version of the plugin
         */
	public function __construct( $plugin_name, $plugin_pretty_name, $version ) {

		$this->plugin_name = $plugin_name;
        $this->plugin_pretty_name = $plugin_pretty_name;
        $this->version = $version;

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();

	}

        /**
         * Load the required dependencies for this plugin.
         *
         * Include the following files that make up the plugin:
         *
         * - O3PO_Loader. Orchestrates the hooks of the plugin.
         * - O3PO_i18n. Defines internationalization functionality.
         * - O3PO_Admin. Defines all hooks for the admin area.
         * - O3PO_Public. Defines all hooks for the public side of the site.
         * - O3PO_Settings. Manages the settings of the plugin
         * - O3PO_Environment. Provides information about the environment this plugin is running in
         *
         * Create an instance of the loader which will be used to register the hooks
         * with WordPress.
         *
         * @since    0.1.0
         * @access   private
         */
	private function load_dependencies() {

            /**
             * The class responsible for orchestrating the actions and filters of the
             * core plugin.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-loader.php';

            /**
             * The class responsible for defining internationalization functionality
             * of the plugin.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-i18n.php';

            /**
             * The class responsible for defining all actions that occur in the admin area.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-o3po-admin.php';

            /**
             * The class responsible for defining all actions that occur in the public-facing
             * side of the site.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-o3po-public.php';

            /**
             * The class responsible for managing the settings of the plugin.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-settings.php';

            /**
             * The class providing information about and managing interactions
             * with the environment the plugin is running in.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-environment.php';

            /**
             * The class representing journals; also provids the volume pages.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-journal.php';

            /**
             * The class representing ready to publish storages.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-ready2publish-storage.php';

            /**
             * The class representing ready to publish forms.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-o3po-ready2publish-form.php';

            /**
             * The class representing ready to publish dashboard.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-o3po-ready2publish-dashboard.php';

            /**
             * The class providing the primary publication type.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-primary-publication-type.php';

            /**
             * The class providing the secondary publication type.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-secondary-publication-type.php';

            /**
             * The class providing the interface to relevanssi.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-relevanssi.php';

            /**
             * The class providing the people shortcodes.
             */
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-people-shortcodes.php';

            /**
             * The class providing public editor profile pages.
             */
        require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/editor-pages.php';

            /**
             * The class providing access to Google Sheets.
             */
        require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-o3po-google-sheets.php';

        $this->loader = new O3PO_Loader();

        $settings = O3PO_Settings::instance($this->plugin_name, $this->get_plugin_pretty_name(), $this->version, 'O3PO_PublicationType::get_active_publication_type_names'); # configure settings singleton during first initialization

        $this->environment = new O3PO_Environment($settings->get_field_value("production_site_url"));

            //create the journals
        $this->journal = static::setup_primary_journal($settings);
        $this->journal_secondary = static::setup_secondary_journal($settings);

            //create the ready to publish storage
        $this->ready2publish_storage = new O3PO_Ready2PublishStorage($this->plugin_name, $settings->get_field_value("ready2publish_slug") . '-storage');

            //create the ready to publish form
        $this->ready2publish_form = new O3PO_Ready2PublishForm($this->plugin_name, $settings->get_field_value("ready2publish_slug"), $this->environment, $this->ready2publish_storage);

            //create the ready to publish dashboard
        $this->ready2publish_dashboard = new O3PO_Ready2PublishDashboard($this->plugin_name, $this->get_plugin_pretty_name(), $settings->get_field_value("ready2publish_slug") . '-dashboard', "Ready2Publish", $this->ready2publish_storage);

            //create the publication types for each journal
        $this->primary_publication_type = new O3PO_PrimaryPublicationType($this->journal, $this->environment, $this->ready2publish_storage);
        $this->secondary_publication_type = new O3PO_SecondaryPublicationType($this->primary_publication_type->get_publication_type_name(), $this->primary_publication_type->get_publication_type_name_plural(), $this->journal_secondary, $this->environment, $this->ready2publish_storage);

	}

        /**
         * Define the locale for this plugin for internationalization.
         *
         * Uses the O3PO_i18n class in order to set the domain and to register the hook
         * with WordPress.
         *
         * @since    0.1.0
         * @access   private
         */
	private function set_locale() {

		$plugin_i18n = new O3PO_i18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );

	}

        /**
         * Register all of the hooks related to the admin area functionality
         * of the plugin.
         *
         * @since    0.1.0
         * @access   private
         */
	private function define_admin_hooks() {

		$plugin_admin = new O3PO_Admin( $this->get_plugin_name(), $this->get_version(), $this->get_plugin_pretty_name() );
        $settings = O3PO_Settings::instance();

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
		$this->loader->add_action( 'plugin_action_links_' . $this->get_plugin_name() . '/' . $this->get_plugin_name() . '.php', $plugin_admin, 'add_plugin_action_links' );
        $this->loader->add_action( 'admin_head', $plugin_admin, 'enable_mathjax' );
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'add_meta_data_explorer_page_to_menu' );

        $this->loader->add_action( 'admin_menu', $settings, 'add_settings_page_to_menu' );
        $this->loader->add_action( 'admin_init', $settings, 'register_settings' );
        $this->loader->add_action( 'admin_post_' . O3PO_GoogleSheets::TEST_ACTION, Null, 'O3PO_GoogleSheets::handle_test_request' );
        $this->loader->add_action( 'admin_post_' . O3PO_GoogleSheets::REFRESH_ACTION, Null, 'O3PO_GoogleSheets::handle_refresh_request' );

        $this->loader->add_action( 'admin_head', $this->environment, 'modify_css_if_in_test_environment' );
        $this->loader->add_action( 'upload_mimes', $this->environment, 'custom_upload_mimes' );
        $this->loader->add_filter( 'wp_check_filetype_and_ext', $this->environment, 'disable_real_mime_check_for_selected_extensions', 10, 4 );

        $this->loader->add_action( 'load-post.php', Null, 'O3PO_PublicationType::init_metabox' );
        $this->loader->add_action( 'load-post-new.php', Null, 'O3PO_PublicationType::init_metabox' );

        if(!empty($settings->get_field_value('relevanssi_mime_types_to_exclude')))
            $this->loader->add_filter( 'relevanssi_do_not_index', null, 'O3PO_Relevanssi::exclude_mime_types_by_regexp', 10, 2 );

            //add hooks for the publication types
        $this->loader->add_filter('pre_delete_post', $this->primary_publication_type, 'pre_delete_post', 10, 3);
        $this->loader->add_filter('pre_trash_post', $this->primary_publication_type, 'pre_trash_post', 10, 2);
        $this->loader->add_filter('pre_delete_post', $this->secondary_publication_type, 'pre_delete_post', 10, 3);
        $this->loader->add_filter('pre_trash_post', $this->secondary_publication_type, 'pre_trash_post', 10, 2);

	}

        /**
         * Register all of the hooks related to the public-facing functionality
         * of the plugin.
         *
         * @since    0.1.0
         * @access   private
         */
	private function define_public_hooks() {

        $settings = O3PO_Settings::instance();
		$plugin_public = new O3PO_Public( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
		$this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
		$this->loader->add_action('wp_head', $plugin_public, 'add_open_graph_meta_tags_for_social_media');
        $this->loader->add_action('wp_head', $plugin_public, 'enable_mathjax');
        $this->loader->add_action('get_custom_logo', $plugin_public, 'fix_custom_logo_html');

        $this->loader->add_action('parse_query', $plugin_public, 'clean_newline_and_protect_from_search_string');
        if($settings->get_field_value('extended_search_and_navigation')==='checked')
            $this->loader->add_action('loop_start', $plugin_public, 'extended_search_and_navigation_at_loop_start');
        if($settings->get_field_value('search_form_on_search_page')==='checked')
            $this->loader->add_action('loop_start', $plugin_public, 'search_form_at_loop_start_on_search_page');

        $this->loader->add_action('loop_start', $plugin_public, 'secondary_journal_help_text');

        $this->loader->add_action('wp_head', $this->environment, 'modify_css_if_in_test_environment');

        $this->loader->add_action('init', $this->journal, 'add_volumes_endpoint');
        $this->loader->add_action('parse_request', $this->journal, 'handle_volumes_endpoint_request');
        $this->loader->add_filter('loop_start', $this->journal, 'volume_navigation_at_loop_start');
        $this->loader->add_filter('loop_end', $this->journal, 'compress_entries_in_volume_view');
        $this->loader->add_action('template_include', $this->journal, 'volume_endpoint_template');
        $this->loader->add_action('the_posts', $this->journal, 'add_fake_post_to_volume_overview_page');
        if($settings->get_field_value('custom_search_page')==='checked')
        {
            $this->loader->add_filter('get_search_form', $this->journal, 'add_notice_to_search_form');
            $this->loader->add_filter('loop_start', $this->journal, 'add_notice_to_search_results_at_loop_start');
        }

        $this->loader->add_action('init', $this->ready2publish_form, 'init');
        $this->loader->add_action('do_parse_request', $this->ready2publish_form, 'do_parse_request', PHP_INT_MAX, 2 );

        $this->loader->add_action('wp_dashboard_setup', $this->ready2publish_dashboard, 'wp_dashboard_setup');
        $this->loader->add_action('init', $this->ready2publish_dashboard, 'init');
        $this->loader->add_action('do_parse_request', $this->ready2publish_dashboard, 'do_parse_request', PHP_INT_MAX, 3 );
        $this->loader->add_action('add_meta_boxes', $this->ready2publish_dashboard, 'add_metabox');

            //add hooks for the primary publication type...
        $this->loader->add_filter('the_author', $this->primary_publication_type, 'get_the_author', PHP_INT_MAX, 1);
        $this->loader->add_filter('author_link', $this->primary_publication_type, 'get_the_author_posts_link', PHP_INT_MAX, 1);
        $this->loader->add_action('pre_get_posts', $this->primary_publication_type, 'add_custom_post_types_to_query');
        $this->loader->add_action('wp_head', $this->primary_publication_type, 'add_dublin_core_and_highwire_press_meta_tags');
        $this->loader->add_action('wp_head', $this->primary_publication_type, 'the_java_script_single_page');
        $this->loader->add_action('admin_head', $this->primary_publication_type, 'admin_page_extra_css');
        $this->loader->add_filter('request', $this->primary_publication_type, 'add_custom_post_types_to_rss_feed');
        $this->loader->add_filter('the_author', $this->primary_publication_type, 'the_author_feed', PHP_INT_MAX, 1);

            //...and those inherited from publicationtype
        $this->loader->add_action('init', $this->primary_publication_type, 'register_as_custom_post_type' );
        $this->loader->add_action('init', $this->primary_publication_type, 'add_pdf_endpoint' , 0 );
        $this->loader->add_action('parse_request', $this->primary_publication_type, 'handle_pdf_endpoint_request' , 1 );
        $this->loader->add_action('init', $this->primary_publication_type, 'add_web_statement_endpoint' , 0 );
        $this->loader->add_action('parse_request', $this->primary_publication_type, 'handle_web_statement_endpoint_request' , 1 );
        $this->loader->add_action('init', $this->primary_publication_type, 'add_axiv_paper_doi_feed_endpoint' , 0 );
        $this->loader->add_action('parse_request', $this->primary_publication_type, 'handle_arxiv_paper_doi_feed_endpoint_request' , 1 );
        $this->loader->add_filter('the_content', $this->primary_publication_type, 'get_the_content');
        $this->loader->add_filter('get_the_excerpt', $this->primary_publication_type, 'get_the_excerpt', 1) ;//Use get_the_excerpt instead of 'the_excerpt' to also affect get_the_excerpt(). The low priority number is crucial to ensure early execution and prevent (expensive) auto generation of excerpt from content via wp_trim_excerpt() (see default-filters.php in WP)

        # For RSS feed testing the WP caching mechanism can be disabled by commenting in the following
        /* $callback = function() { */
        /*     return 2; */
        /* }; */
        /* add_filter('wp_feed_cache_transient_lifetime', $callback); */

        $this->loader->add_filter('the_content_feed', $this->primary_publication_type, 'get_feed_content', 1); //The low priority number is crucial to ensure early execution and prevent (expensive) auto generation of excerpt from content via wp_trim_excerpt() (see default-filters.php in WP)
        $this->loader->add_filter('the_excerpt_rss', $this->primary_publication_type, 'get_feed_content', 1); //The low priority number is crucial to ensure early execution and prevent (expensive) auto generation of excerpt from content via wp_trim_excerpt() (see default-filters.php in WP)
        $this->loader->add_filter('transition_post_status', $this->primary_publication_type, 'on_transition_post_status', 10, 3);
        if($settings->get_field_value('page_template_for_publication_posts')==='checked')
            $this->loader->add_filter('template_include', $this->primary_publication_type, 'use_page_template');

            //add hooks for the secondary publication type...
        $this->loader->add_filter('the_author', $this->secondary_publication_type, 'get_the_author', PHP_INT_MAX, 1);
        $this->loader->add_filter('author_link', $this->secondary_publication_type, 'get_the_author_posts_link', PHP_INT_MAX, 1);
        $this->loader->add_filter('the_content', $this->secondary_publication_type, 'get_the_content');
        $this->loader->add_filter('get_the_excerpt', $this->secondary_publication_type, 'get_the_excerpt', 1);//Use get_the_excerpt instead of 'the_excerpt' to also affect get_the_excerpt(). The low priority number is crucial to ensure early execution and prevent (expensive) auto generation of excerpt from content via wp_trim_excerpt() (see default-filters.php in WP)
        $this->loader->add_action('init', $this->secondary_publication_type, 'register_as_custom_post_type');
        $this->loader->add_action('pre_get_posts', $this->secondary_publication_type, 'add_custom_post_types_to_query');
        $this->loader->add_action('wp_head', $this->secondary_publication_type, 'add_dublin_core_and_highwire_press_meta_tags');
        $this->loader->add_action('wp_head', $this->secondary_publication_type, 'the_java_script_single_page');
        $this->loader->add_action('admin_head', $this->secondary_publication_type, 'admin_page_extra_css');
        $this->loader->add_filter('request', $this->secondary_publication_type, 'add_custom_post_types_to_rss_feed');
        $this->loader->add_filter('the_author', $this->secondary_publication_type, 'the_author_feed', PHP_INT_MAX, 1);
        $this->loader->add_filter('transition_post_status', $this->secondary_publication_type, 'on_transition_post_status', 10, 3);
        if($settings->get_field_value('page_template_for_publication_posts')==='checked')
            $this->loader->add_filter('template_include', $this->secondary_publication_type, 'use_page_template');

        $this->loader->add_action('init', 'O3PO_PeopleShortcodes', 'add_shortcodes');
        $this->loader->add_action('init', 'O3PO_EditorPages', 'add_editor_endpoint');
        $this->loader->add_action('wp_loaded', 'O3PO_RewriteRules', 'refresh_if_needed');
        $this->loader->add_action('wp_loaded', 'O3PO_GoogleSheets', 'schedule_refresh');
        $this->loader->add_action(O3PO_GoogleSheets::REFRESH_HOOK, 'O3PO_GoogleSheets', 'refresh_stored_handled_papers');
        $this->loader->add_action('template_redirect', 'O3PO_RewriteRules', 'schedule_refresh_on_endpoint_404', 0);
        $this->loader->add_action('parse_request', 'O3PO_EditorPages', 'handle_editor_endpoint_request');
        $this->loader->add_filter('the_posts', 'O3PO_EditorPages', 'add_fake_editor_post_to_query');
        $this->loader->add_filter('template_include', 'O3PO_EditorPages', 'editor_profile_template');
        $this->loader->add_action('loop_start', 'O3PO_EditorPages', 'editor_profile_at_loop_start');
        $this->loader->add_action('save_post', 'O3PO_EditorPages', 'invalidate_handled_papers_cache', 20, 2);
        $this->loader->add_action('before_delete_post', 'O3PO_EditorPages', 'invalidate_handled_papers_cache', 10, 2);
        $this->loader->add_action('transition_post_status', 'O3PO_EditorPages', 'invalidate_handled_papers_on_status_transition', 10, 3);
        $this->loader->add_action('added_post_meta', 'O3PO_EditorPages', 'invalidate_handled_papers_cache_on_meta_change', 10, 4);
        $this->loader->add_action('updated_post_meta', 'O3PO_EditorPages', 'invalidate_handled_papers_cache_on_meta_change', 10, 4);
        $this->loader->add_action('deleted_post_meta', 'O3PO_EditorPages', 'invalidate_handled_papers_cache_on_meta_change', 10, 4);
        $this->loader->add_filter('add_post_metadata', 'O3PO_EditorPages', 'remember_editor_uuid_before_meta_change', 10, 5);
        $this->loader->add_filter('update_post_metadata', 'O3PO_EditorPages', 'remember_editor_uuid_before_update', 10, 5);
        $this->loader->add_filter('delete_post_metadata', 'O3PO_EditorPages', 'remember_editor_uuid_before_meta_change', 10, 5);

	}

        /**
         * Run the loader to execute all of the hooks with WordPress.
         *
         * @since    0.1.0
         */
	public function run() {

		$this->loader->run();
	}

        /**
         * The name of the plugin used to uniquely identify it within the context of
         * WordPress and to define internationalization functionality.
         *
         * @since     0.1.0
         * @return    string    The name of the plugin.
         */
	public function get_plugin_name() {

		return $this->plugin_name;
	}

        /**
         * The pretty name of the plugin
         *
         * @since     0.3.0
         * @return    string    The pretty name of the plugin.
         */
	public function get_plugin_pretty_name() {

		return $this->plugin_pretty_name;
	}

        /**
         * Retrieve the version number of the plugin.
         *
         * @since     0.1.0
         * @return    string    The version number of the plugin.
         */
	public function get_version() {

		return $this->version;
	}


        /**
         * Generate a journal config from a settings object.
         *
         * @since     0.3.0
         * @param     O3PO_Settings  $settings  A settings object.
         * @return    array    Journal config.
         */
    public static function journal_config_from_settings( $settings ) {

        $journal_config_properties = O3PO_Journal::get_journal_config_properties();
        $journal_config = array();
        foreach(array_intersect(array_keys($settings->get_field_defaults(true)), $journal_config_properties) as $journal_config_property){
            $journal_config[$journal_config_property] = $settings->get_field_value($journal_config_property);
        }
        return $journal_config;
    }

        /**
         * Setup the primary journal.
         *
         * @since 0.3.0
         * @access public
         * @param $settings O3PO_Settings Settings object from which to initialize the journal.
         * @return O3PO_Journal Configured journal.
         */
    public static function setup_primary_journal( $settings ) {
        $journal_config = static::journal_config_from_settings($settings);

            //add some properties that are named differently (for a reason) in settings
            /* $journal_config['volumes_endpoint'] = 'volumes'; */
        $journal_config['publication_type_name'] = $settings->get_field_value('primary_publication_type_name');
        $journal_config['publication_type_name_plural'] = $settings->get_field_value('primary_publication_type_name_plural');

            //create the primary journal
        return new O3PO_Journal($journal_config);
    }

        /**
         * Setup the secondary journal.
         *
         * @since 0.3.0
         * @access public
         * @param $settings O3PO_Settings Settings object from which to initialize the journal.
         * @return O3PO_Journal Configured journal.
         */
    public static function setup_secondary_journal( $settings ) {

        $journal_config = static::journal_config_from_settings($settings);
                    //reconfigure for the secondary journal
        $journal_config['journal_title'] = $settings->get_field_value('secondary_journal_title');
        $journal_config['journal_level_doi_suffix'] = $settings->get_field_value('secondary_journal_level_doi_suffix');
        $journal_config['eissn'] = $settings->get_field_value('secondary_journal_eissn');
        $journal_config['volumes_endpoint'] = 'secondary_volumes';
        $journal_config['publication_type_name'] = $settings->get_field_value('secondary_publication_type_name');
        $journal_config['publication_type_name_plural'] = $settings->get_field_value('secondary_publication_type_name_plural');

            //create the secondary journal
        return new O3PO_Journal($journal_config);
    }


}
