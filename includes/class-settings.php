<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Settings {

	public const OPTION_KEY = 'ppa_settings';
	public const SECRET_KEY = 'ppa_secret';
	public const META_MODE  = '_ppa_mode';

	public static function defaults(): array {
		return array(
			'country_block'     => false,
			'blocked_countries' => array(),
			'category_ids'      => array(),
			'sources'           => array(),
			'params'            => array(),
			'param_logic'       => 'or',
			'allow_revisit'     => false,
			'revisit_days'      => 7,
		);
	}

	public static function get(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_merge( self::defaults(), $stored );
		$settings['country_block']     = (bool) $settings['country_block'];
		$settings['blocked_countries'] = array_values( array_unique( array_filter( array_map( array( self::class, 'sanitize_country' ), (array) $settings['blocked_countries'] ) ) ) );
		$settings['category_ids']      = array_values( array_filter( array_map( 'intval', (array) $settings['category_ids'] ) ) );
		$settings['sources']           = array_values( array_filter( array_map( array( self::class, 'sanitize_domain' ), (array) $settings['sources'] ) ) );
		$settings['params']            = array_values( array_filter( array_map( array( self::class, 'sanitize_param' ), (array) $settings['params'] ) ) );
		$settings['param_logic']       = 'and' === $settings['param_logic'] ? 'and' : 'or';
		$settings['allow_revisit']     = (bool) $settings['allow_revisit'];
		$settings['revisit_days']      = max( 1, min( 365, (int) $settings['revisit_days'] ) );

		return $settings;
	}

	public static function ensure_secret(): string {
		$secret = (string) get_option( self::SECRET_KEY, '' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::SECRET_KEY, $secret, true );
		}

		return $secret;
	}

	public static function secret(): string {
		return self::ensure_secret();
	}

	public static function sanitize_domain( string $raw ): string {
		$raw = strtolower( trim( $raw ) );
		if ( '' === $raw ) {
			return '';
		}

		if ( ! preg_match( '#^https?://#i', $raw ) ) {
			$raw = 'http://' . ltrim( $raw, '/' );
		}

		$host = (string) wp_parse_url( $raw, PHP_URL_HOST );
		$host = strtolower( $host );

		if ( '' === $host ) {
			return '';
		}

		if ( ! preg_match( '/^([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host ) ) {
			return '';
		}

		return $host;
	}

	public static function sanitize_country( $raw ): string {
		$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $raw ) ?? '' );
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) {
			return '';
		}

		$countries = PPA_Country_Block::country_names();
		if ( array() !== $countries && ! isset( $countries[ $code ] ) ) {
			return '';
		}

		return $code;
	}

	public static function sanitize_param( string $raw ): string {
		$raw = strtolower( trim( $raw ) );
		$raw = ltrim( $raw, '?' );
		if ( str_contains( $raw, '=' ) ) {
			$raw = (string) strtok( $raw, '=' );
		}

		if ( ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/', $raw ) ) {
			return '';
		}

		return $raw;
	}

	public static function product_mode( int $product_id ): string {
		$mode = (string) get_post_meta( $product_id, self::META_MODE, true );

		return in_array( $mode, array( 'protect', 'public' ), true ) ? $mode : '';
	}

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'metabox' ) );
		add_action( 'save_post_product', array( $this, 'save_metabox' ), 10, 2 );
	}

	public function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Protected Product Access', 'protected-product-access' ),
			__( 'Product Access', 'protected-product-access' ),
			'manage_woocommerce',
			'ppa-settings',
			array( $this, 'render_page' )
		);
	}

	public function register(): void {
		register_setting(
			'ppa_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	public function sanitize_settings( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$settings = self::defaults();

		$settings['country_block']     = ! empty( $input['country_block'] );
		$settings['blocked_countries'] = array_values( array_unique( array_filter( array_map( array( self::class, 'sanitize_country' ), (array) ( $input['blocked_countries'] ?? array() ) ) ) ) );
		$settings['category_ids']      = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $input['category_ids'] ?? array() ) ) ) ) );
		$settings['sources']           = array_values( array_unique( array_filter( array_map( array( self::class, 'sanitize_domain' ), (array) ( $input['sources'] ?? array() ) ) ) ) );
		$settings['params']            = array_values( array_unique( array_filter( array_map( array( self::class, 'sanitize_param' ), (array) ( $input['params'] ?? array() ) ) ) ) );
		$settings['param_logic']       = ( isset( $input['param_logic'] ) && 'and' === $input['param_logic'] ) ? 'and' : 'or';
		$settings['allow_revisit']     = ! empty( $input['allow_revisit'] );
		$settings['revisit_days']      = max( 1, min( 365, (int) ( $input['revisit_days'] ?? 7 ) ) );

		PPA_Visibility::flush_cache();

		return $settings;
	}

	public function assets( string $hook ): void {
		if ( 'woocommerce_page_ppa-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ppa-admin',
			PPA_URL . 'assets/admin.css',
			array(),
			PPA_VERSION
		);
		wp_enqueue_script(
			'ppa-admin',
			PPA_URL . 'assets/admin.js',
			array(),
			PPA_VERSION,
			true
		);
	}

	public function metabox(): void {
		add_meta_box(
			'ppa_product_mode',
			__( 'Product Access', 'protected-product-access' ),
			array( $this, 'render_metabox' ),
			'product',
			'side'
		);
	}

	public function render_metabox( WP_Post $post ): void {
		wp_nonce_field( 'ppa_save_mode', 'ppa_mode_nonce' );
		$mode = self::product_mode( (int) $post->ID );
		?>
		<p>
			<label for="ppa_mode"><?php esc_html_e( 'Bảo vệ', 'protected-product-access' ); ?></label>
			<select name="ppa_mode" id="ppa_mode" class="widefat">
				<option value="" <?php selected( $mode, '' ); ?>><?php esc_html_e( 'Theo danh mục', 'protected-product-access' ); ?></option>
				<option value="protect" <?php selected( $mode, 'protect' ); ?>><?php esc_html_e( 'Bắt buộc bảo vệ', 'protected-product-access' ); ?></option>
				<option value="public" <?php selected( $mode, 'public' ); ?>><?php esc_html_e( 'Luôn công khai', 'protected-product-access' ); ?></option>
			</select>
		</p>
		<?php
	}

	public function save_metabox( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['ppa_mode_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ppa_mode_nonce'] ) ), 'ppa_save_mode' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$mode = isset( $_POST['ppa_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['ppa_mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'protect', 'public' ), true ) ) {
			delete_post_meta( $post_id, self::META_MODE );
		} else {
			update_post_meta( $post_id, self::META_MODE, $mode );
		}

		PPA_Visibility::flush_cache();
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings   = self::get();
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}

		$sources = $settings['sources'];
		if ( array() === $sources ) {
			$sources = array( '' );
		}
		$params = $settings['params'];
		if ( array() === $params ) {
			$params = array( '' );
		}

		$countries = PPA_Country_Block::country_names();
		$blocked   = $settings['blocked_countries'];
		$key       = self::OPTION_KEY;
		?>
		<div class="wrap ppa-wrap">
			<form method="post" action="options.php" class="ppa-app">
				<?php settings_fields( 'ppa_settings_group' ); ?>
				<?php settings_errors(); ?>

				<header class="ppa-hero">
					<div class="ppa-hero-text">
						<p class="ppa-kicker"><?php esc_html_e( 'WooCommerce', 'protected-product-access' ); ?></p>
						<h1><?php esc_html_e( 'Product Access', 'protected-product-access' ); ?></h1>
						<p class="ppa-lead"><?php esc_html_e( 'Giới hạn trang sản phẩm theo nguồn và param. Chặn cả website theo quốc gia.', 'protected-product-access' ); ?></p>
					</div>
					<button type="submit" class="ppa-save"><?php esc_html_e( 'Lưu thay đổi', 'protected-product-access' ); ?></button>
				</header>

				<?php if ( array() === $settings['sources'] && array() === $settings['params'] ) : ?>
					<div class="ppa-alert is-warn"><?php esc_html_e( 'Chưa có nguồn hoặc param. Sản phẩm thuộc danh mục bảo vệ vẫn xem được chi tiết.', 'protected-product-access' ); ?></div>
				<?php endif; ?>

				<div class="ppa-grid">
					<section class="ppa-card">
						<div class="ppa-card-head">
							<span class="ppa-step">1</span>
							<div>
								<h2><?php esc_html_e( 'Bảo vệ sản phẩm', 'protected-product-access' ); ?></h2>
								<p><?php esc_html_e( 'Chỉ mở PDP khi khách đến từ nguồn đã khai, có param hợp lệ, hoặc đã từng được cấp quyền.', 'protected-product-access' ); ?></p>
							</div>
						</div>

						<div class="ppa-field">
							<div class="ppa-field-label">
								<span><?php esc_html_e( 'Danh mục bảo vệ', 'protected-product-access' ); ?></span>
								<small><?php esc_html_e( 'Sản phẩm trong danh mục này bị ẩn khỏi shop và chỉ mở khi thỏa điều kiện.', 'protected-product-access' ); ?></small>
							</div>
							<div class="ppa-picker">
								<input type="search" id="ppa-category-filter" placeholder="<?php esc_attr_e( 'Tìm danh mục…', 'protected-product-access' ); ?>" autocomplete="off">
								<p class="ppa-count" id="ppa-category-count"></p>
								<div class="ppa-check-list" id="ppa-category-list">
									<?php if ( array() === $categories ) : ?>
										<p class="ppa-empty"><?php esc_html_e( 'Chưa có danh mục sản phẩm.', 'protected-product-access' ); ?></p>
									<?php else : ?>
										<?php foreach ( $categories as $term ) : ?>
											<label class="ppa-check" data-search="<?php echo esc_attr( strtolower( $term->name ) ); ?>">
												<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[category_ids][]" value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $settings['category_ids'], true ) ); ?>>
												<span><?php echo esc_html( $term->name ); ?></span>
											</label>
										<?php endforeach; ?>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<div class="ppa-field">
							<div class="ppa-field-label">
								<span><?php esc_html_e( 'Nguồn (domain)', 'protected-product-access' ); ?></span>
								<small><?php esc_html_e( 'Nhập domain, không dán URL đầy đủ. Bấm chip mẫu để thêm.', 'protected-product-access' ); ?></small>
							</div>
							<div class="ppa-chips">
								<?php foreach ( PPA_Presets::domains() as $domain ) : ?>
									<button type="button" class="ppa-chip ppa-preset" data-domain="<?php echo esc_attr( $domain ); ?>"><?php echo esc_html( $domain ); ?></button>
								<?php endforeach; ?>
							</div>
							<div class="ppa-repeater" id="ppa-sources">
								<?php foreach ( $sources as $source ) : ?>
									<div class="ppa-row">
										<input type="text" name="<?php echo esc_attr( $key ); ?>[sources][]" value="<?php echo esc_attr( $source ); ?>" placeholder="facebook.com">
										<button type="button" class="ppa-icon-btn ppa-remove" aria-label="<?php esc_attr_e( 'Xóa', 'protected-product-access' ); ?>">&times;</button>
									</div>
								<?php endforeach; ?>
							</div>
							<button type="button" class="ppa-ghost" id="ppa-add-source"><?php esc_html_e( '+ Thêm nguồn', 'protected-product-access' ); ?></button>
						</div>

						<div class="ppa-field">
							<div class="ppa-field-label">
								<span><?php esc_html_e( 'Param URL', 'protected-product-access' ); ?></span>
								<small><?php esc_html_e( 'Để trống nếu chỉ cần đúng nguồn. Ví dụ fbid, fbclid, gclid.', 'protected-product-access' ); ?></small>
							</div>
							<div class="ppa-repeater" id="ppa-params">
								<?php foreach ( $params as $param ) : ?>
									<div class="ppa-row">
										<input type="text" name="<?php echo esc_attr( $key ); ?>[params][]" value="<?php echo esc_attr( $param ); ?>" placeholder="fbid">
										<button type="button" class="ppa-icon-btn ppa-remove" aria-label="<?php esc_attr_e( 'Xóa', 'protected-product-access' ); ?>">&times;</button>
									</div>
								<?php endforeach; ?>
							</div>
							<button type="button" class="ppa-ghost" id="ppa-add-param"><?php esc_html_e( '+ Thêm param', 'protected-product-access' ); ?></button>
							<fieldset class="ppa-segment ppa-param-logic" id="ppa-param-logic">
								<label>
									<input type="radio" name="<?php echo esc_attr( $key ); ?>[param_logic]" value="and" <?php checked( $settings['param_logic'], 'and' ); ?>>
									<span><?php esc_html_e( 'Và', 'protected-product-access' ); ?></span>
								</label>
								<label>
									<input type="radio" name="<?php echo esc_attr( $key ); ?>[param_logic]" value="or" <?php checked( $settings['param_logic'], 'or' ); ?>>
									<span><?php esc_html_e( 'Hoặc', 'protected-product-access' ); ?></span>
								</label>
							</fieldset>
						</div>

						<div class="ppa-field ppa-field-inline">
							<div class="ppa-field-label">
								<span><?php esc_html_e( 'Cho phép xem lại', 'protected-product-access' ); ?></span>
								<small><?php esc_html_e( 'Tắt: chỉ trong phiên trình duyệt. Bật: giữ quyền trong số ngày đã chọn.', 'protected-product-access' ); ?></small>
							</div>
							<label class="ppa-switch">
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[allow_revisit]" value="1" id="ppa-allow-revisit" <?php checked( $settings['allow_revisit'] ); ?>>
								<span class="ppa-switch-ui"></span>
							</label>
						</div>
						<div class="ppa-revisit-days" id="ppa-revisit-days">
							<label for="ppa-revisit-days-input"><?php esc_html_e( 'Số ngày được xem lại', 'protected-product-access' ); ?></label>
							<input type="number" id="ppa-revisit-days-input" name="<?php echo esc_attr( $key ); ?>[revisit_days]" value="<?php echo esc_attr( (string) $settings['revisit_days'] ); ?>" min="1" max="365" step="1">
						</div>
					</section>

					<section class="ppa-card">
						<div class="ppa-card-head">
							<span class="ppa-step">2</span>
							<div>
								<h2><?php esc_html_e( 'Chặn quốc gia', 'protected-product-access' ); ?></h2>
								<p><?php esc_html_e( 'Bật rồi chọn một hoặc nhiều quốc gia. /wp-admin không bị chặn.', 'protected-product-access' ); ?></p>
							</div>
							<label class="ppa-switch">
								<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[country_block]" value="1" id="ppa-country-block" <?php checked( $settings['country_block'] ); ?>>
								<span class="ppa-switch-ui"></span>
							</label>
						</div>

						<div class="ppa-country-panel" id="ppa-country-panel">
							<div class="ppa-picker">
								<input type="search" id="ppa-country-filter" placeholder="<?php esc_attr_e( 'Tìm quốc gia…', 'protected-product-access' ); ?>" autocomplete="off">
								<p class="ppa-count" id="ppa-country-count"></p>
								<div class="ppa-check-list" id="ppa-country-list">
									<?php foreach ( $countries as $code => $name ) : ?>
										<label class="ppa-check ppa-country-item" data-search="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>">
											<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[blocked_countries][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $blocked, true ) ); ?>>
											<span><?php echo esc_html( sprintf( '%s (%s)', $name, $code ) ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						</div>
					</section>
				</div>

				<footer class="ppa-footer">
					<button type="submit" class="ppa-save"><?php esc_html_e( 'Lưu thay đổi', 'protected-product-access' ); ?></button>
				</footer>
			</form>
		</div>
		<?php
	}
}
