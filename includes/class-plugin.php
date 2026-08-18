<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Plugin {

	private static ?self $instance = null;

	private PPA_Settings $settings;
	private PPA_Access $access;
	private PPA_Visibility $visibility;
	private PPA_Country_Block $country_block;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->settings      = new PPA_Settings();
		$this->access        = new PPA_Access();
		$this->visibility    = new PPA_Visibility();
		$this->country_block = new PPA_Country_Block();
	}

	public function init(): void {
		if ( ! $this->woocommerce_active() ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce' ) );

			return;
		}

		PPA_Settings::ensure_secret();
		$this->settings->hooks();
		$this->country_block->hooks();
		$this->access->hooks();
		$this->visibility->hooks();
	}

	public function missing_woocommerce(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'Protected Product Access cần WooCommerce.', 'protected-product-access' );
		echo '</p></div>';
	}

	private function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}
}
