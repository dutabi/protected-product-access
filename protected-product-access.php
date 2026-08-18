<?php
/**
 * Plugin Name: Protected Product Access
 * Description: Restrict WooCommerce product detail access by referer domain and optional URL params. Block countries via WooCommerce geolocation. Hidden from public catalogs.
 * Version: 1.2.1
 * Author: Dutabi
 * Author URI: https://dutabi.com
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * Text Domain: protected-product-access
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PPA_VERSION', '1.2.1' );
define( 'PPA_FILE', __FILE__ );
define( 'PPA_PATH', plugin_dir_path( __FILE__ ) );
define( 'PPA_URL', plugin_dir_url( __FILE__ ) );

require_once PPA_PATH . 'includes/class-presets.php';
require_once PPA_PATH . 'includes/class-settings.php';
require_once PPA_PATH . 'includes/class-access.php';
require_once PPA_PATH . 'includes/class-visibility.php';
require_once PPA_PATH . 'includes/class-country-block.php';
require_once PPA_PATH . 'includes/class-plugin.php';

register_activation_hook(
	PPA_FILE,
	static function () {
		PPA_Settings::ensure_secret();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		PPA_Plugin::instance()->init();
	}
);
