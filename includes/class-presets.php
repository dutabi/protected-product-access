<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PPA_Presets {

	/**
	 * @return list<string>
	 */
	public static function domains(): array {
		return array(
			'facebook.com',
			'instagram.com',
			'l.facebook.com',
			'lm.facebook.com',
			'm.facebook.com',
			'google.com',
			'google.com.vn',
			'googleadservices.com',
			'pinterest.com',
			'tiktok.com',
			'youtube.com',
			'bing.com',
		);
	}
}
