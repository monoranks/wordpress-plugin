<?php
// Unit tests run without WordPress: Brain Monkey stubs the WordPress functions the classes call.
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
define( 'ABSPATH', '/tmp/' );
define( 'MONORANKS_CONNECTOR_VERSION', 'test' );
define( 'MONORANKS_CONNECTOR_FILE', dirname( __DIR__, 2 ) . '/monoranks.php' );
define( 'MONORANKS_API_BASE', 'https://app.monoranks.com' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// The object cache is not there to clear in unit tests; get_option is stubbed per test.
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete() {
		return true;
	}
}

// WordPress's Application Passwords store, faked per user for Settings::app_password().
if ( ! class_exists( 'WP_Application_Passwords' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile
	class WP_Application_Passwords {
		/** @var array<int,array<int,array<string,string>>> */
		public static $by_user = array();
		public static function get_user_application_passwords( $user_id ) {
			return isset( self::$by_user[ $user_id ] ) ? self::$by_user[ $user_id ] : array();
		}
	}
}

// A bare post object for the classes that read a WP_Post's fields.
if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile
	class WP_Post {
		/** @var int */
		public $ID = 0;
		/** @var string */
		public $post_content = '';
	}
}
