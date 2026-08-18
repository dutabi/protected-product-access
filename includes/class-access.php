<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Access {

	public const COOKIE_NAME = 'ppa_g';

	public function hooks(): void {
		add_action( 'template_redirect', array( $this, 'gate_product' ), 1 );
		add_action( 'template_redirect', array( $this, 'no_store_headers' ), 20 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 2 );
	}

	public function gate_product(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product_id = $this->queried_product_id();
		if ( $product_id < 1 ) {
			return;
		}

		if ( $this->can_view( $product_id ) ) {
			return;
		}

		$this->send_404();
	}

	public function no_store_headers(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product_id = $this->queried_product_id();
		if ( $product_id < 1 || ! self::is_protected( $product_id ) ) {
			return;
		}

		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
	}

	public function robots( array $robots ): array {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $robots;
		}

		$product_id = $this->queried_product_id();
		if ( $product_id > 0 && self::is_protected( $product_id ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	public function validate_add_to_cart( bool $passed, $product_id ): bool {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || $this->can_view( $product_id ) ) {
			return $passed;
		}

		wc_add_notice( __( 'Sản phẩm không tồn tại.', 'protected-product-access' ), 'error' );

		return false;
	}

	public function can_view( int $product_id ): bool {
		$product_id = $this->parent_product_id( $product_id );

		if ( ! self::is_protected( $product_id ) ) {
			return true;
		}
		if ( self::is_staff() ) {
			return true;
		}
		if ( $this->has_purchased( $product_id ) ) {
			return true;
		}
		if ( $this->cookie_allows( $product_id ) ) {
			return true;
		}
		if ( $this->request_matches_conditions() ) {
			$this->grant( $product_id );

			return true;
		}

		return false;
	}

	public static function is_staff(): bool {
		return is_user_logged_in() && current_user_can( 'manage_woocommerce' );
	}

	public static function is_protected( int $product_id ): bool {
		$product_id = self::resolve_parent_id( $product_id );
		if ( $product_id < 1 ) {
			return false;
		}

		$mode = PPA_Settings::product_mode( $product_id );
		if ( 'public' === $mode ) {
			return false;
		}
		if ( 'protect' === $mode ) {
			return true;
		}

		$protected_cats = PPA_Settings::get()['category_ids'];
		if ( array() === $protected_cats ) {
			return false;
		}

		$term_ids = wc_get_product_term_ids( $product_id, 'product_cat' );
		foreach ( $term_ids as $term_id ) {
			$term_id = (int) $term_id;
			if ( in_array( $term_id, $protected_cats, true ) ) {
				return true;
			}
			$ancestors = get_ancestors( $term_id, 'product_cat' );
			foreach ( $ancestors as $ancestor ) {
				if ( in_array( (int) $ancestor, $protected_cats, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public function request_matches_conditions(): bool {
		$settings = PPA_Settings::get();
		$sources  = $settings['sources'];
		$params   = $settings['params'];

		if ( array() === $sources && array() === $params ) {
			return true;
		}

		if ( array() !== $sources && ! $this->referer_matches( $sources ) ) {
			return false;
		}

		if ( array() !== $params && ! $this->params_match( $params, $settings['param_logic'] ) ) {
			return false;
		}

		return true;
	}

	private function referer_matches( array $sources ): bool {
		$referer = (string) wp_get_raw_referer();
		if ( '' === $referer ) {
			$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) : '';
		}
		if ( '' === $referer ) {
			return false;
		}

		$host = (string) wp_parse_url( $referer, PHP_URL_HOST );
		$host = strtolower( $host );
		if ( '' === $host ) {
			return false;
		}

		foreach ( $sources as $source ) {
			$source = strtolower( (string) $source );
			if ( $host === $source || str_ends_with( $host, '.' . $source ) ) {
				return true;
			}
		}

		return false;
	}

	private function params_match( array $params, string $logic ): bool {
		$found = 0;
		foreach ( $params as $name ) {
			if ( isset( $_GET[ $name ] ) && '' !== trim( (string) wp_unslash( $_GET[ $name ] ) ) ) {
				++$found;
			}
		}

		if ( 'and' === $logic ) {
			return $found === count( $params );
		}

		return $found > 0;
	}

	private function cookie_allows( int $product_id ): bool {
		$data = $this->read_cookie();
		if ( null === $data ) {
			return false;
		}

		return in_array( $product_id, $data['ids'], true );
	}

	private function grant( int $product_id ): void {
		$settings = PPA_Settings::get();
		$existing = $this->read_cookie();
		$ids      = $existing['ids'] ?? array();
		$ids[]    = $product_id;
		$ids      = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );

		if ( $settings['allow_revisit'] ) {
			$exp    = time() + ( $settings['revisit_days'] * DAY_IN_SECONDS );
			$expire = $exp;
		} else {
			$exp    = time() + DAY_IN_SECONDS;
			$expire = 0;
		}

		$value = $this->encode_cookie( $ids, $exp );
		$this->set_cookie( $value, $expire );
	}

	private function read_cookie(): ?array {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return null;
		}

		$raw = sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE_NAME ] ) );
		if ( ! str_contains( $raw, '.' ) ) {
			return null;
		}

		[ $b64, $sig ] = explode( '.', $raw, 2 );
		$b64           = strtr( $b64, '-_', '+/' );
		$pad           = strlen( $b64 ) % 4;
		if ( $pad > 0 ) {
			$b64 .= str_repeat( '=', 4 - $pad );
		}
		$payload = base64_decode( $b64, true );
		if ( false === $payload ) {
			return null;
		}

		$calc = hash_hmac( 'sha256', $payload, PPA_Settings::secret() );
		if ( ! hash_equals( $calc, $sig ) ) {
			return null;
		}

		$parts = explode( '|', $payload );
		if ( 3 !== count( $parts ) || 'v1' !== $parts[0] ) {
			return null;
		}

		$exp = (int) $parts[2];
		if ( $exp < time() ) {
			return null;
		}

		$ids = array_values( array_filter( array_map( 'intval', explode( ',', $parts[1] ) ) ) );

		return array(
			'ids' => $ids,
			'exp' => $exp,
		);
	}

	private function encode_cookie( array $ids, int $exp ): string {
		$payload = 'v1|' . implode( ',', $ids ) . '|' . $exp;
		$b64     = rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' );
		$sig     = hash_hmac( 'sha256', $payload, PPA_Settings::secret() );

		return $b64 . '.' . $sig;
	}

	private function set_cookie( string $value, int $expire ): void {
		$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$domain = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';

		setcookie(
			self::COOKIE_NAME,
			$value,
			array(
				'expires'  => $expire,
				'path'     => $path,
				'domain'   => $domain,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);

		$_COOKIE[ self::COOKIE_NAME ] = $value;
	}

	private function has_purchased( int $product_id ): bool {
		if ( ! is_user_logged_in() || ! function_exists( 'wc_customer_bought_product' ) ) {
			return false;
		}

		return (bool) wc_customer_bought_product( '', get_current_user_id(), $product_id );
	}

	private function queried_product_id(): int {
		$object = get_queried_object();
		if ( $object instanceof WP_Post && 'product' === $object->post_type ) {
			return (int) $object->ID;
		}

		return $this->parent_product_id( (int) get_queried_object_id() );
	}

	private function parent_product_id( int $product_id ): int {
		return self::resolve_parent_id( $product_id );
	}

	public static function resolve_parent_id( int $product_id ): int {
		if ( $product_id < 1 ) {
			return 0;
		}

		$post = get_post( $product_id );
		if ( ! $post ) {
			return 0;
		}
		if ( 'product_variation' === $post->post_type && $post->post_parent > 0 ) {
			return (int) $post->post_parent;
		}
		if ( 'product' === $post->post_type ) {
			return (int) $post->ID;
		}

		return 0;
	}

	private function send_404(): void {
		global $wp_query;

		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		$template = get_query_template( '404' );
		if ( is_string( $template ) && '' !== $template ) {
			include $template;
		} else {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		exit;
	}
}
