<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes under /wp-json/monoranks/v1, called by MonoRanks with the Application Password the owner approved.
 * Everything except ping needs an administrator. Data travels to MonoRanks separately, with the connector key.
 */
class Rest {

	const NS = 'monoranks/v1';

	public static function register() {
		// Ping is deliberately public: MonoRanks calls it before the site is paired, when it has no credentials yet, to
		// see whether the plugin is installed. It reads nothing and answers with the plugin's own version and whether
		// pairing is possible on this site. Every route that touches the site's data needs an administrator below.
		register_rest_route( self::NS, '/ping', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'ping' ), 'permission_callback' => '__return_true' ) );
		$admin = array( __CLASS__, 'can_manage' );
		register_rest_route( self::NS, '/status', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'status' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/pair', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'pair' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/unpair', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'unpair' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/sync', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'sync' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/apply', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apply' ), 'permission_callback' => $admin ) );
		// The admin app's own routes (cookie + nonce through wp.apiFetch): what the screens read, and what their buttons do.
		register_rest_route( self::NS, '/admin/overview', array( 'methods' => 'GET', 'callback' => array( 'MonoRanks\\Overview', 'data' ), 'permission_callback' => $admin ) );
		register_rest_route( self::NS, '/admin/settings', array( 'methods' => 'GET', 'callback' => array( 'MonoRanks\\Settings', 'data' ), 'permission_callback' => $admin ) );
		// What to do next (Overview's Grow cards) and one post's data (the box in the post editor), both read-only.
		register_rest_route( self::NS, '/admin/grow', array( 'methods' => 'GET', 'callback' => array( 'MonoRanks\\Grow', 'data' ), 'permission_callback' => $admin ) );
		register_rest_route(
			self::NS,
			'/admin/post/(?P<id>\\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'MonoRanks\\PostPanel', 'rest' ),
				'permission_callback' => array( 'MonoRanks\\PostPanel', 'can_read' ),
				'args'                => array( 'id' => array( 'validate_callback' => static function ( $v ) { return is_numeric( $v ) && (int) $v > 0; } ) ),
			)
		);
		foreach ( array( 'apply', 'undo', 'sync', 'connect', 'disconnect', 'delete', 'feature' ) as $action ) {
			register_rest_route( self::NS, '/admin/' . $action, array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'admin_' . $action ), 'permission_callback' => $admin ) );
		}
	}

	/** An action's outcome plus the refreshed screen data, so the app repaints without a second request. */
	private static function admin_result( $code, $screen ) {
		$notice = Admin::notice_for( $code );
		return array( 'ok' => $notice && 'success' === $notice['type'], 'code' => $code, 'notice' => $notice, 'data' => 'settings' === $screen ? Settings::data() : Overview::data() );
	}

	private static function screen( \WP_REST_Request $req ) {
		return 'settings' === $req->get_param( 'screen' ) ? 'settings' : 'overview';
	}

	public static function admin_apply( \WP_REST_Request $req ) {
		return self::admin_result( Actions::apply( sanitize_text_field( (string) $req->get_param( 'fix' ) ) ), 'overview' );
	}

	public static function admin_undo( \WP_REST_Request $req ) {
		$entry = $req->get_param( 'entry' );
		if ( null === $entry || '' === $entry ) {
			return new \WP_Error( 'monoranks_no_entry', 'entry is required', array( 'status' => 400 ) );
		}
		return self::admin_result( Actions::undo( (int) $entry, sanitize_text_field( (string) $req->get_param( 'at' ) ) ), self::screen( $req ) );
	}

	public static function admin_sync( \WP_REST_Request $req ) {
		return self::admin_result( Actions::send_now(), self::screen( $req ) );
	}

	public static function admin_connect( \WP_REST_Request $req ) {
		return self::admin_result( Actions::connect_key( sanitize_text_field( (string) $req->get_param( 'key' ) ), sanitize_text_field( (string) $req->get_param( 'api_base' ) ) ), 'settings' );
	}

	/** Switches one site tool (Features) on or off. */
	public static function admin_feature( \WP_REST_Request $req ) {
		$name = sanitize_key( (string) $req->get_param( 'name' ) );
		if ( ! Features::set( $name, rest_sanitize_boolean( $req->get_param( 'on' ) ) ) ) {
			return new \WP_Error( 'monoranks_bad_feature', 'unknown tool', array( 'status' => 400 ) );
		}
		if ( 'llms' === $name ) {
			Llms::clear();
		}
		return array( 'ok' => true, 'code' => 'saved', 'notice' => null, 'data' => Settings::data() );
	}

	public static function admin_disconnect() {
		return self::admin_result( Actions::disconnect(), 'settings' );
	}

	public static function admin_delete() {
		return self::admin_result( Actions::delete_everything(), 'settings' );
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public static function ping() {
		return array(
			'plugin'        => 'monoranks',
			'version'       => MONORANKS_CONNECTOR_VERSION,
			'app_passwords' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
			'https'         => is_ssl() || 0 === strpos( home_url(), 'https://' ),
			// Whether the plugin holds a MonoRanks key: lets MonoRanks offer Connect again after a Disconnect here.
			'connected'     => Connection::has_key(),
		);
	}

	/** What the plugin reports about itself, both here and when it sends its status with the key. No user data. */
	public static function status_payload() {
		$counts = array();
		foreach ( Content::post_types() as $type ) {
			$c               = wp_count_posts( $type );
			$counts[ $type ] = isset( $c->publish ) ? (int) $c->publish : 0;
		}
		// Archive taxonomies and their terms with posts, the ones sent as content items.
		$taxonomies = array();
		foreach ( Content::taxonomies() as $taxonomy ) {
			$taxonomies[ $taxonomy ] = Content::term_count( array( $taxonomy ) );
		}
		// "term_seo": SEO title and meta description of category, tag and other archive pages can be written.
		$can_write = SeoFields::term_supported() ? array_merge( Writer::FIELDS, array( 'term_seo' ) ) : Writer::FIELDS;
		return array(
			'site_url'        => home_url(),
			'name'            => get_bloginfo( 'name' ),
			'version'         => MONORANKS_CONNECTOR_VERSION,
			'wordpress'       => get_bloginfo( 'version' ),
			'seo_plugin'      => SeoFields::plugin(),
			'seo_plugin_name' => SeoFields::plugin_name(),
			'post_types'      => $counts,
			'taxonomies'      => $taxonomies,
			'can_write'       => $can_write,
		);
	}

	public static function status() {
		$conn = Connection::get();
		$user = wp_get_current_user();
		return array_merge(
			self::status_payload(),
			array(
				'user'         => $user ? $user->user_login : null,
				'paired'       => Connection::has_key(),
				'key_state'    => Connection::has_key() ? ( isset( $conn['key_state'] ) ? $conn['key_state'] : 'ok' ) : 'none',
				'site_id'      => isset( $conn['site_id'] ) ? $conn['site_id'] : null,
				'last_sent_at' => isset( $conn['last_sent_at'] ) ? $conn['last_sent_at'] : null,
			)
		);
	}

	/** MonoRanks hands over the website's connector key right after the owner approved the Application Password. */
	public static function pair( \WP_REST_Request $req ) {
		$base    = Connection::valid_base( $req->get_param( 'api_base' ) );
		$key     = Connection::valid_key( $req->get_param( 'key' ) );
		$site_id = sanitize_text_field( (string) $req->get_param( 'site_id' ) );
		if ( ! $base || ! $key ) {
			return new \WP_Error( 'monoranks_bad_pair', 'api_base (https) and a connector key are required', array( 'status' => 400 ) );
		}
		Connection::update( array( 'api_base' => $base, 'key' => $key, 'site_id' => $site_id, 'via' => 'pairing', 'key_state' => 'ok', 'paired_at' => gmdate( 'c' ), 'paired_by' => wp_get_current_user()->user_login, 'last_error' => null ) );
		Grow::clear_all();
		// Send the content right away, as a pasted key or a one-time code does, without waiting for MonoRanks to ask.
		Sync::start_soon();
		return self::status();
	}

	public static function unpair() {
		Sync::unschedule();
		Connection::clear();
		// As Disconnect in WordPress does: results of a connection that is gone are not kept.
		Insights::clear();
		return array( 'paired' => false );
	}

	public static function sync() {
		return Sync::start();
	}

	public static function apply( \WP_REST_Request $req ) {
		$changes = $req->get_param( 'changes' );
		if ( ! is_array( $changes ) || count( $changes ) > 500 ) {
			return new \WP_Error( 'monoranks_bad_changes', 'changes must be a list of at most 500 items', array( 'status' => 400 ) );
		}
		$actor = sanitize_text_field( (string) $req->get_param( 'actor' ) );
		return array( 'results' => Writer::apply( $changes, $actor ? $actor : 'MonoRanks' ) );
	}
}
