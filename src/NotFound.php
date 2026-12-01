<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * The 404 log: addresses on this site that answered "not found", grouped by path, with how often and when last. No visitor
 * data is kept: no IP, no user agent, no referrer, no query string. Bounded to MAX paths (the rarest and oldest go first).
 * Sent to MonoRanks once a day; MonoRanks picks the best page of the site to redirect each one to and offers it as a fix,
 * which is written through the normal redirect writer (Redirects) once the owner approves it.
 *
 * Also: when a published post's address changes (its slug or parent), the old address redirects to the new one, as WordPress
 * itself only guesses for posts. Written through Writer, so it shows in Recent changes and can be undone.
 */
class NotFound {

	const OPTION   = 'monoranks_not_found';
	const MAX      = 500;
	const MAX_PATH = 300;

	public static function register() {
		// After redirect_canonical (10), which sends many near-misses to the right page by itself: only real 404s count.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_log' ), 100 );
		add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 );
	}

	/** @return array<string,array{hits:int,first:string,last:string}> */
	public static function all() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function maybe_log() {
		if ( ! function_exists( 'is_404' ) || ! is_404() || ! Features::on( 'not_found' ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		self::record( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- reduced to a clean path in path()
	}

	/** The path of a request, as logged: no query string or fragment, decoded once, trimmed; '' when it cannot be kept. */
	public static function path( $uri ) {
		// "//a" would read as a host name: a request path always starts with one slash.
		$path = wp_parse_url( (string) preg_replace( '#^/{2,}#', '/', (string) $uri ), PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path || '/' !== $path[0] ) {
			return '';
		}
		$path = preg_replace( '/[\x00-\x1F\x7F]/', '', rawurldecode( $path ) );
		$path = preg_replace( '#/{2,}#', '/', (string) $path );
		return mb_substr( (string) $path, 0, self::MAX_PATH );
	}

	/** Counts one hit on a path. Returns false when the path is not kept. */
	public static function record( $uri, $now = null ) {
		$path = self::path( $uri );
		if ( '' === $path || '' !== Redirects::get( $path ) ) {
			return false;
		}
		$at  = gmdate( 'c', null === $now ? time() : (int) $now );
		$log = self::all();
		if ( isset( $log[ $path ] ) ) {
			$log[ $path ]['hits'] = (int) $log[ $path ]['hits'] + 1;
			$log[ $path ]['last'] = $at;
		} else {
			$log[ $path ] = array( 'hits' => 1, 'first' => $at, 'last' => $at );
			$log          = self::trim( $log );
		}
		update_option( self::OPTION, $log, false );
		return true;
	}

	/** Keeps the MAX paths that matter most: the ones seen most, then most recently. */
	public static function trim( array $log ) {
		if ( count( $log ) <= self::MAX ) {
			return $log;
		}
		uasort(
			$log,
			static function ( $a, $b ) {
				return (int) $b['hits'] - (int) $a['hits'] ?: strcmp( (string) $b['last'], (string) $a['last'] );
			}
		);
		return array_slice( $log, 0, self::MAX, true );
	}

	/** A redirect now covers this path (written by MonoRanks or on a slug change): it is no longer a 404. */
	public static function forget( $from ) {
		$path = self::path( $from );
		$log  = self::all();
		if ( '' !== $path && isset( $log[ $path ] ) ) {
			unset( $log[ $path ] );
			update_option( self::OPTION, $log, false );
		}
	}

	/** The rows sent to MonoRanks: path, hits, first and last seen, most hits first. */
	public static function rows() {
		$rows = array();
		foreach ( self::trim( self::all() ) as $path => $r ) {
			$rows[] = array( 'path' => (string) $path, 'hits' => (int) $r['hits'], 'first_seen' => (string) $r['first'], 'last_seen' => (string) $r['last'] );
		}
		return $rows;
	}

	/** Sends the log (daily, with the content sync). The log stays, so counts keep growing; MonoRanks keeps the newest copy. */
	public static function send() {
		if ( ! Features::on( 'not_found' ) ) {
			return null;
		}
		$rows = self::rows();
		return Api::post( '/not-found', array( 'urls' => $rows, 'home' => home_url( '/' ) ), 15 );
	}

	/**
	 * A published post whose address changed keeps working at the old one: a redirect from the old path to the new address.
	 * Skipped for changes MonoRanks itself writes, for posts that were not published before and after, and when the old
	 * path now belongs to another post (a slug was swapped).
	 */
	public static function on_post_updated( $post_id, $after, $before ) {
		if ( Writer::$applying || ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || ! Connection::has_key() ) {
			return;
		}
		if ( 'publish' !== $after->post_status || 'publish' !== $before->post_status || wp_is_post_revision( $after ) ) {
			return;
		}
		if ( ! in_array( $after->post_type, Content::post_types(), true ) || ( $before->post_name === $after->post_name && $before->post_parent === $after->post_parent ) ) {
			return;
		}
		$old = self::old_permalink( $before );
		$new = get_permalink( $after );
		$from = self::path( (string) $old );
		$to_path = self::path( (string) $new );
		if ( '' === $from || '/' === $from || ! $new || untrailingslashit( $from ) === untrailingslashit( $to_path ) ) {
			return;
		}
		// Another post took the old address: that post wins.
		$owner = url_to_postid( home_url( $from ) );
		if ( $owner && (int) $owner !== (int) $post_id ) {
			return;
		}
		Writer::apply( self::slug_changes( $from, $new, Redirects::all() ), __( 'Address change', 'monoranks' ) );
	}

	/**
	 * The redirect changes for one address change: old path → new address; a redirect away from the new path is removed
	 * (the post moved back, which would otherwise loop); redirects that pointed at the old path now point at the new
	 * address, so there is no chain.
	 *
	 * @param array<string,string> $existing Redirects::all()
	 */
	public static function slug_changes( $from, $new, array $existing ) {
		$to_key  = untrailingslashit( self::path( $new ) );
		$from_key = untrailingslashit( $from );
		$changes = array();
		if ( isset( $existing[ $to_key ] ) ) {
			$changes[] = array( 'id' => 'slug-change', 'field' => 'redirect', 'from' => $to_key, 'value' => '', 'expected' => $existing[ $to_key ] );
		}
		$changes[] = array( 'id' => 'slug-change', 'field' => 'redirect', 'from' => $from, 'value' => $new, 'expected' => isset( $existing[ $from_key ] ) ? $existing[ $from_key ] : '' );
		foreach ( $existing as $src => $target ) {
			if ( (string) $src !== $to_key && (string) $src !== $from_key && untrailingslashit( self::path( (string) $target ) ) === $from_key ) {
				$changes[] = array( 'id' => 'slug-change', 'field' => 'redirect', 'from' => (string) $src, 'value' => $new, 'expected' => $target );
			}
		}
		return $changes;
	}

	/** The address the post had before the change: its permalink computed from the old post object. */
	private static function old_permalink( \WP_Post $before ) {
		$link = get_permalink( $before );
		return is_string( $link ) ? $link : '';
	}
}
