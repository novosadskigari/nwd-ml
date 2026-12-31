<?php
/**
 * Plugin Name: NWD ML - Multilingual CMS Suite
 * Plugin URI:  https://www.niceworkdone.com
 * Description: Lightweight, high-performance multilingual CMS suite for WordPress (Core CMS, String Translation, Translation Management, Media Translation, Sticky Links, CMS Nav) with automatic WPML migration and zero database bloat.
 * Version:     1.0.0
 * Author:      Nice Work Done
 * Author URI:  https://www.niceworkdone.com
 * Text Domain: nwd-ml
 * Requires PHP: 7.4
 * Requires at least: 5.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NWD_ML_VERSION', '1.0.0' );
define( 'NWD_ML_FILE', __FILE__ );
define( 'NWD_ML_DIR', plugin_dir_path( __FILE__ ) );
define( 'NWD_ML_URL', plugin_dir_url( __FILE__ ) );

require_once NWD_ML_DIR . 'includes/class-nwd-ml-db.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-router.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-switcher.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-strings.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-sticky-links.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-media.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-cms-nav.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-tm.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-migrator.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-compat.php';
require_once NWD_ML_DIR . 'includes/class-nwd-ml-admin.php';

final class NWD_ML {

	/** @var NWD_ML|null */
	private static $instance = null;

	/** @var NWD_ML_DB */
	public $db;

	/** @var NWD_ML_Router */
	public $router;

	/** @var NWD_ML_Switcher */
	public $switcher;

	/** @var NWD_ML_Strings */
	public $strings;

	/** @var NWD_ML_Sticky_Links */
	public $sticky_links;

	/** @var NWD_ML_Media */
	public $media;

	/** @var NWD_ML_CMS_Nav */
	public $cms_nav;

	/** @var NWD_ML_TM */
	public $tm;

	/** @var NWD_ML_Migrator */
	public $migrator;

	/** @var NWD_ML_Admin */
	public $admin;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->db           = new NWD_ML_DB();
		$this->migrator     = new NWD_ML_Migrator( $this->db );
		$this->router       = new NWD_ML_Router( $this->db );
		$this->switcher     = new NWD_ML_Switcher( $this->db, $this->router );
		$this->strings      = new NWD_ML_Strings( $this->db, $this->router );
		$this->sticky_links = new NWD_ML_Sticky_Links( $this->db, $this->router );
		$this->media        = new NWD_ML_Media( $this->db, $this->router );
		$this->cms_nav      = new NWD_ML_CMS_Nav( $this->db, $this->router );
		$this->tm           = new NWD_ML_TM( $this->db, $this->router );
		$this->admin        = new NWD_ML_Admin( $this );

		// Early language detection before WP parses the request.
		$this->router->init();

		// Boot modules on plugins_loaded.
		add_action( 'plugins_loaded', array( $this, 'boot_modules' ), 5 );
	}

	public function boot_modules(): void {
		// Ensure tables exist and auto-migrate if WPML tables are present and not yet migrated.
		if ( ! get_option( 'nwd_ml_db_version' ) ) {
			$this->db->install_tables();
		}
		if ( ! get_option( 'nwd_ml_migrated_from_wpml' ) && $this->migrator->has_wpml_tables() ) {
			$this->migrator->migrate_all();
		}

		$this->switcher->init();
		$this->strings->init();
		$this->sticky_links->init();
		$this->media->init();
		$this->cms_nav->init();
		$this->tm->init();

		// Register WPML compatibility layer only when legacy WPML is NOT active.
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			NWD_ML_Compat::init( $this );
		}

		if ( is_admin() ) {
			$this->admin->init();
		}
	}

	public static function activate(): void {
		$ml = self::instance();
		$ml->db->install_tables();
		if ( $ml->migrator->has_wpml_tables() ) {
			$ml->migrator->migrate_all();
		} else {
			$ml->db->seed_default_languages();
		}
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}

register_activation_hook( __FILE__, array( 'NWD_ML', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NWD_ML', 'deactivate' ) );

function nwd_ml(): NWD_ML {
	return NWD_ML::instance();
}

// Initialize immediately on plugin load so URL routing runs before WP::parse_request().
nwd_ml();
