<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Country_Block {

	public function hooks(): void {
		add_action( 'template_redirect', array( $this, 'block_front' ), 0 );
		add_filter( 'rest_authentication_errors', array( $this, 'block_rest' ) );
	}

	public function block_front(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( $this->is_login_request() ) {
			return;
		}
		if ( ! $this->is_blocked() ) {
			return;
		}

		$this->deny();
	}

	/**
	 * @param WP_Error|null|true $result
	 * @return WP_Error|null|true
	 */
	public function block_rest( $result ) {
		if ( ! empty( $result ) ) {
			return $result;
		}
		if ( PPA_Access::is_staff() ) {
			return $result;
		}
		if ( ! $this->is_blocked() ) {
			return $result;
		}

		return new WP_Error(
			'ppa_country_blocked',
			__( 'Trang web không khả dụng tại quốc gia của bạn.', 'protected-product-access' ),
			array( 'status' => 403 )
		);
	}

	public function is_blocked(): bool {
		$settings = PPA_Settings::get();
		if ( ! $settings['country_block'] ) {
			return false;
		}

		$blocked = $settings['blocked_countries'];
		if ( array() === $blocked ) {
			return false;
		}

		$country = self::visitor_country();
		if ( '' === $country ) {
			return false;
		}

		return in_array( $country, $blocked, true );
	}

	public static function visitor_country(): string {
		if ( ! class_exists( 'WC_Geolocation' ) ) {
			return '';
		}

		$location = WC_Geolocation::geolocate_ip( '', false, false );
		$country  = strtoupper( (string) ( $location['country'] ?? '' ) );

		return preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
	}

	/**
	 * @return array<string, string>
	 */
	public static function country_names(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}

		$countries = WC()->countries->get_countries();

		return is_array( $countries ) ? $countries : array();
	}

	private function is_login_request(): bool {
		global $pagenow;

		if ( isset( $pagenow ) && 'wp-login.php' === $pagenow ) {
			return true;
		}

		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path    = (string) wp_parse_url( $request, PHP_URL_PATH );

		return '' !== $path && str_ends_with( $path, '/wp-login.php' );
	}

	private function deny(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		status_header( 403 );
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );

		wp_die(
			esc_html__( 'Trang web không khả dụng tại quốc gia của bạn.', 'protected-product-access' ),
			esc_html__( 'Không khả dụng', 'protected-product-access' ),
			array( 'response' => 403 )
		);
	}
}
