<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Visibility {

	private const CACHE_KEY = 'ppa_hidden_product_ids';

	private static bool $computing_hidden = false;

	public function hooks(): void {
		add_action( 'pre_get_posts', array( $this, 'exclude_from_query' ), 9 );
		add_action( 'woocommerce_product_query', array( $this, 'exclude_from_query' ), 9 );
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'exclude_from_args' ) );
		add_filter( 'woocommerce_rest_product_query', array( $this, 'exclude_from_args' ) );
		add_filter( 'woocommerce_rest_product_object_query', array( $this, 'exclude_from_args' ) );
		add_filter( 'query_loop_block_query_vars', array( $this, 'exclude_from_block_query' ) );
		add_filter( 'woocommerce_blocks_product_grid_query_args', array( $this, 'exclude_from_args' ) );
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'exclude_from_data_store' ), 10, 2 );
		add_filter( 'woocommerce_related_products', array( $this, 'exclude_ids' ), 10, 1 );
		add_filter( 'woocommerce_product_related_posts_query', array( $this, 'exclude_related_query' ) );
		add_filter( 'woocommerce_product_get_upsell_ids', array( $this, 'exclude_ids' ) );
		add_filter( 'woocommerce_product_get_cross_sell_ids', array( $this, 'exclude_ids' ) );
		add_filter( 'woocommerce_product_variation_get_upsell_ids', array( $this, 'exclude_ids' ) );
		add_filter( 'woocommerce_product_variation_get_cross_sell_ids', array( $this, 'exclude_ids' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'exclude_from_sitemap' ), 10, 2 );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( $this, 'merge_hidden_ids' ) );
		add_filter( 'rank_math/sitemap/exclude_post_ids', array( $this, 'merge_hidden_ids' ) );
		add_action( 'save_post_product', array( self::class, 'flush_cache' ) );
		add_action( 'deleted_post', array( self::class, 'flush_cache' ) );
		add_action( 'edited_product_cat', array( self::class, 'flush_cache' ) );
		add_action( 'set_object_terms', array( $this, 'on_set_terms' ), 10, 4 );
	}

	public function exclude_from_query( WP_Query $query ): void {
		if ( ! $this->should_filter_query( $query ) ) {
			return;
		}

		$hidden = self::hidden_ids();
		if ( array() === $hidden ) {
			return;
		}

		$existing = $query->get( 'post__not_in' );
		$existing = is_array( $existing ) ? $existing : array();
		$query->set( 'post__not_in', array_values( array_unique( array_merge( $existing, $hidden ) ) ) );
	}

	public function exclude_from_block_query( array $args ): array {
		$post_type = $args['post_type'] ?? '';
		if ( is_array( $post_type ) && ! in_array( 'product', $post_type, true ) ) {
			return $args;
		}
		if ( is_string( $post_type ) && '' !== $post_type && 'product' !== $post_type ) {
			return $args;
		}

		return $this->exclude_from_args( $args );
	}

	public function exclude_from_args( array $args ): array {
		if ( PPA_Access::is_staff() ) {
			return $args;
		}

		$hidden = self::hidden_ids();
		if ( array() === $hidden ) {
			return $args;
		}

		$existing           = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
		$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $hidden ) ) );

		return $args;
	}

	public function exclude_from_data_store( array $wp_query_args, array $query_vars ): array {
		unset( $query_vars );
		if ( is_admin() || PPA_Access::is_staff() ) {
			return $wp_query_args;
		}

		return $this->exclude_from_args( $wp_query_args );
	}

	public function exclude_ids( $ids ) {
		if ( ! is_array( $ids ) || PPA_Access::is_staff() ) {
			return $ids;
		}

		$hidden = self::hidden_ids();

		return array_values( array_diff( array_map( 'intval', $ids ), $hidden ) );
	}

	public function exclude_related_query( array $query ): array {
		if ( PPA_Access::is_staff() ) {
			return $query;
		}

		$hidden = self::hidden_ids();
		if ( array() === $hidden ) {
			return $query;
		}

		$existing                 = isset( $query['post__not_in'] ) ? (array) $query['post__not_in'] : array();
		$query['post__not_in']    = array_values( array_unique( array_merge( $existing, $hidden ) ) );

		return $query;
	}

	public function exclude_from_sitemap( array $args, string $post_type ): array {
		if ( 'product' !== $post_type ) {
			return $args;
		}

		return $this->exclude_from_args( $args );
	}

	public function merge_hidden_ids( $ids ): array {
		$ids = is_array( $ids ) ? $ids : array();

		return array_values( array_unique( array_merge( array_map( 'intval', $ids ), self::hidden_ids() ) ) );
	}

	public function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		unset( $object_id, $terms, $tt_ids );
		if ( 'product_cat' === $taxonomy ) {
			self::flush_cache();
		}
	}

	/**
	 * @return list<int>
	 */
	public static function hidden_ids(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return array_map( 'intval', $cached );
		}
		if ( self::$computing_hidden ) {
			return array();
		}

		self::$computing_hidden = true;

		try {
			$settings = PPA_Settings::get();
			$cat_ids  = $settings['category_ids'];
			$ids      = array();
			$query    = array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			);

			if ( array() !== $cat_ids ) {
				$ids = get_posts(
					array_merge(
						$query,
						array(
							'tax_query' => array(
								array(
									'taxonomy'         => 'product_cat',
									'field'            => 'term_id',
									'terms'            => $cat_ids,
									'include_children' => true,
								),
							),
						)
					)
				);
				$ids = array_map( 'intval', $ids );
			}

			$forced = get_posts(
				array_merge(
					$query,
					array(
						'meta_key'   => PPA_Settings::META_MODE,
						'meta_value' => 'protect',
					)
				)
			);
			$ids    = array_merge( $ids, array_map( 'intval', $forced ) );

			$public = get_posts(
				array_merge(
					$query,
					array(
						'meta_key'   => PPA_Settings::META_MODE,
						'meta_value' => 'public',
					)
				)
			);
			$ids    = array_values( array_diff( array_unique( $ids ), array_map( 'intval', $public ) ) );

			set_transient( self::CACHE_KEY, $ids, HOUR_IN_SECONDS );

			return $ids;
		} finally {
			self::$computing_hidden = false;
		}
	}

	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	private function should_filter_query( WP_Query $query ): bool {
		if ( is_admin() ) {
			return false;
		}
		if ( PPA_Access::is_staff() ) {
			return false;
		}
		if ( $query->is_singular() ) {
			return false;
		}
		if ( $this->is_cart_or_checkout() ) {
			return false;
		}

		$post_type = $query->get( 'post_type' );
		if ( is_array( $post_type ) ) {
			return in_array( 'product', $post_type, true );
		}
		if ( 'product' === $post_type ) {
			return true;
		}
		if ( '' === $post_type && ( $query->is_search() || $query->is_post_type_archive( 'product' ) || $query->is_tax( array( 'product_cat', 'product_tag' ) ) ) ) {
			return true;
		}

		return false;
	}

	private function is_cart_or_checkout(): bool {
		if ( ! function_exists( 'is_cart' ) ) {
			return false;
		}

		return is_cart() || is_checkout() || is_account_page();
	}
}
