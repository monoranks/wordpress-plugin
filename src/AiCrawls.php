<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * AI crawler log: how many times each known AI crawler (AiBots) fetched each page, per day. Only the crawler's name, the
 * page path and the day are kept: no IP, no full user agent, no query string. Bounded to MAX rows (the oldest days go
 * first). Sent to MonoRanks once a day; days before today are removed once MonoRanks took them.
 *
 * Pages served from a page cache never reach WordPress, so on cached sites these are lower bounds; MonoRanks says so.
 */
class AiCrawls {

	const OPTION = 'monoranks_ai_crawls';
	const MAX    = 2000;

	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_count' ), 101 );
	}

	/** @return array<string,int> keyed "day|bot|path" */
	public static function all() {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function maybe_count() {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) || empty( $_SERVER['REQUEST_URI'] ) || ! Features::on( 'ai_crawls' ) ) {
			return;
		}
		$bot = AiBots::match( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only matched against the list, never stored
		if ( '' === $bot ) {
			return;
		}
		self::count( $bot, wp_unslash( $_SERVER['REQUEST_URI'] ), function_exists( 'is_404' ) && is_404() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- reduced to a path
	}

	/** Counts one fetch. Not-found answers are left out: they are not pages the crawler read. */
	public static function count( $bot, $uri, $not_found = false, $now = null ) {
		if ( $not_found || ! isset( AiBots::LIST[ $bot ] ) ) {
			return false;
		}
		$path = NotFound::path( $uri );
		if ( '' === $path ) {
			return false;
		}
		$key = gmdate( 'Y-m-d', null === $now ? time() : (int) $now ) . '|' . $bot . '|' . $path;
		$log = self::all();
		$log[ $key ] = ( isset( $log[ $key ] ) ? (int) $log[ $key ] : 0 ) + 1;
		if ( count( $log ) > self::MAX ) {
			ksort( $log ); // Day first in the key: the oldest days sort first.
			$log = array_slice( $log, count( $log ) - self::MAX, null, true );
		}
		update_option( self::OPTION, $log, false );
		return true;
	}

	/** @return array<int,array{day:string,bot:string,engine:string,path:string,hits:int}> */
	public static function rows() {
		$rows = array();
		foreach ( self::all() as $key => $hits ) {
			$parts = explode( '|', (string) $key, 3 );
			if ( 3 !== count( $parts ) ) {
				continue;
			}
			$rows[] = array( 'day' => $parts[0], 'bot' => $parts[1], 'engine' => AiBots::engine( $parts[1] ), 'path' => $parts[2], 'hits' => (int) $hits );
		}
		return $rows;
	}

	/**
	 * Sends the counts. Each row is a day's total so far, so MonoRanks replaces rather than adds, and a lost answer never
	 * counts twice. On success the days before today are taken out; today keeps counting and is sent again next time.
	 */
	public static function send( $now = null ) {
		if ( ! Features::on( 'ai_crawls' ) || ! self::all() ) {
			return null;
		}
		$res = Api::post( '/ai-crawls', array( 'rows' => self::rows(), 'cached_site' => defined( 'WP_CACHE' ) && WP_CACHE ), 15 );
		if ( 200 === $res['code'] ) {
			update_option( self::OPTION, self::keep_today( self::all(), $now ), false );
		}
		return $res;
	}

	/** The rows of today (UTC) only. */
	public static function keep_today( array $log, $now = null ) {
		$today = gmdate( 'Y-m-d', null === $now ? time() : (int) $now );
		return array_filter(
			$log,
			static function ( $key ) use ( $today ) {
				return 0 === strpos( (string) $key, $today . '|' );
			},
			ARRAY_FILTER_USE_KEY
		);
	}
}
