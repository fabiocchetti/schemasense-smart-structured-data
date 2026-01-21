<?php
/**
 * Plugin Name: SchemaSense – Smart Structured Data
 * Description: Automatically detects Q&A formatted content and generates valid FAQ JSON-LD schema. Particularly useful for LLMs, GEO (Generative Engine Optimization) and SEO.
 * Version: 1.1.5
 * Author: Fabio Biocchetti
 * Author URI: https://visiomultimedia.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: schemasense-smart-structured-data
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SCHSMST_VERSION', '1.1.5' );
define( 'SCHSMST_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCHSMST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SCHSMST_PLUGIN_FILE', __FILE__ );

class SCHSMST_Plugin {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	private function load_dependencies() {
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-faq-detector.php';
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-faq-schema.php';
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-post-handler.php';
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-settings.php';
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-batch-processor.php';
		require_once SCHSMST_PLUGIN_DIR . 'includes/class-schsmst-frontend.php';
	}

	private function init_hooks() {
		SCHSMST_Post_Handler::get_instance();
		SCHSMST_Settings::get_instance();
		SCHSMST_Batch_Processor::get_instance();
		SCHSMST_Frontend::get_instance();
	}
}

function schsmst_activate() {
	if ( false === get_option( 'schsmst_enable_collapsible' ) ) {
		add_option( 'schsmst_enable_collapsible', '0' );
	}
	
	// Clear batch process flags
	delete_option( 'schsmst_batch_processing' );
	delete_option( 'schsmst_batch_offset' );
	delete_option( 'schsmst_batch_total' );
}
register_activation_hook( SCHSMST_PLUGIN_FILE, 'schsmst_activate' );

function schsmst_deactivate() {
	delete_option( 'schsmst_batch_processing' );
	delete_option( 'schsmst_batch_offset' );
	delete_option( 'schsmst_batch_total' );
}
register_deactivation_hook( SCHSMST_PLUGIN_FILE, 'schsmst_deactivate' );

function schsmst_init() {
	return SCHSMST_Plugin::get_instance();
}

schsmst_init();
