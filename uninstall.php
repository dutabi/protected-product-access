<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ppa_settings' );
delete_option( 'ppa_secret' );
delete_metadata( 'post', 0, '_ppa_mode', '', true );
