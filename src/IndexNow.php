<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow (https://www.indexnow.org): tells Bing, Yandex, Naver, Seznam and the other IndexNow search engines that a page
 * was published or changed, and when MonoRanks applied a fix to it. The site's key is made once and served at /<key>.txt by
 * the plugin, so no file is written. Only while the site is connected and the tool is on (Features), only for public
 * sites (Settings → Reading → "Search engine visibility"), never from local sites.
 *
 * Rate limits: one request at the end of the request that changed pages (up to 100 addresses); the same address is not
 * sent again within 10 minutes; at most 50 requests an hour; after a 429 (too many requests) nothing is sent for an hour.
 */
class IndexNow {

	const OPTION     = 'monoranks_indexnow';
	const ENDPOINT   = 'https://api.indexnow.org/indexnow';
	const SAME_URL   = 600;
	const PER_HOUR   = 50;
	const MAX_URLS   = 100;
	const KEEP_SENT  = 300;

	/** @var array<string,bool> */
	private static $queue = array();

	/** @var array<int,array> Writer results waiting for their addresses (looked up at shutdown, only when pings are on). */
	private static $results = array();

	public static function register() {
		add_action( 'init', array( __CLASS__, 'maybe_serve_key' ), 1 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 20 );
	}

	/** The site's key: 32 hex characters, made the first time it is needed. */
	public static function key() {
		$state = self::state();
		if ( empty( $state['key'] ) || ! preg_match( '/^[a-f0-9]{32}$/', (string) $state['key'] ) ) {
			$state['key'] = str_replace( '-', '', wp_generate_uuid4() );
			self::save( $state );
		}
		return $state['key'];
	}

	/** @return array{key?:string, sent?:array<string,int>, hour?:array{0:int,1:int}, paused_until?:int, last?:array} */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	private static function save( array $state ) {
		update_option( self::OPTION, $state, true );
	}

	/** Whether pings may go out from this site now. */
	public static function active() {
		if ( ! Features::on( 'indexnow' ) || Connection::local() ) {
			return false;
		}
		return '0' !== (string) get_option( 'blog_public', '1' );
	}

	/** /<key>.txt answers the key, as IndexNow checks it. Only the site's own key, only while IndexNow is on. */
	public static function maybe_serve_key() {
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! Features::enabled( 'indexnow' ) ) {
			return;
		}
		$state = self::state();
		if ( empty( $state['key'] ) ) {
			return;
		}
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '/' . $state['key'] . '.txt' !== $path ) {
			return;
		}
		CachePurger::no_cache_response();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $state['key'] );
		exit;
	}

	/** Adds a page address to this request's ping (sent at shutdown). */
	public static function queue( $url ) {
		$url = is_string( $url ) ? esc_url_raw( $url ) : '';
		if ( '' === $url || ! self::same_host( $url ) ) {
			return;
		}
		self::$queue[ $url ] = true;
	}

	/** A post that was published, changed or unpublished: its address (search engines also learn about removals). */
	public static function queue_post( $post ) {
		$post = get_post( $post );
		if ( ! $post || ! in_array( $post->post_type, Content::post_types(), true ) || post_password_required( $post ) ) {
			return;
		}
		self::queue( get_permalink( $post ) );
	}

	/** The pages a batch of applied MonoRanks fixes changed (Writer results with their cache list or post). */
	public static function queue_results( array $results ) {
		foreach ( $results as $r ) {
			if ( ! empty( $r['ok'] ) && ( ! empty( $r['post_id'] ) || ! empty( $r['term_id'] ) ) ) {
				self::$results[] = $r;
			}
		}
	}

	private static function resolve_results() {
		$results       = self::$results;
		self::$results = array();
		foreach ( $results as $r ) {
			if ( empty( $r['ok'] ) ) {
				continue;
			}
			if ( ! empty( $r['post_id'] ) ) {
				self::queue_post( (int) $r['post_id'] );
			} elseif ( ! empty( $r['term_id'] ) && ! empty( $r['taxonomy'] ) ) {
				$link = get_term_link( (int) $r['term_id'], (string) $r['taxonomy'] );
				if ( is_string( $link ) ) {
					self::queue( $link );
				}
			}
		}
	}

	public static function flush() {
		if ( ! self::$queue && ! self::$results ) {
			return;
		}
		if ( ! self::active() ) {
			self::$queue   = array();
			self::$results = array();
			return;
		}
		self::resolve_results();
		$urls        = array_keys( self::$queue );
		self::$queue = array();
		if ( $urls ) {
			self::send( $urls );
		}
	}

	/**
	 * Sends the addresses that passed the rate limits. Returns the addresses sent, or an empty list when nothing went out.
	 *
	 * @param string[] $urls
	 * @param int|null $now  For tests.
	 * @return string[]
	 */
	public static function send( array $urls, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$key   = self::key();
		$state = self::state();
		$urls  = self::due( $urls, $state, $now );
		if ( ! $urls ) {
			return array();
		}
		$home = wp_parse_url( home_url( '/' ) );
		$host = isset( $home['host'] ) ? $home['host'] : '';
		$res  = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'  => 5,
				'blocking' => true,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8', 'User-Agent' => 'MonoRanks Connector/' . MONORANKS_CONNECTOR_VERSION ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => home_url( '/' . $key . '.txt' ),
						'urlList'     => array_values( $urls ),
					)
				),
			)
		);
		$code  = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$state = self::after_send( self::state(), $urls, $code, $now );
		self::save( $state );
		return $code >= 200 && $code < 300 ? $urls : array();
	}

	/**
	 * The addresses that may be sent now: not paused after a 429, under the hourly cap, and not sent in the last 10 minutes.
	 *
	 * @return string[]
	 */
	public static function due( array $urls, array $state, $now ) {
		if ( ! empty( $state['paused_until'] ) && (int) $state['paused_until'] > $now ) {
			return array();
		}
		$hour = isset( $state['hour'] ) && is_array( $state['hour'] ) ? $state['hour'] : array( 0, 0 );
		if ( (int) $hour[0] === (int) floor( $now / HOUR_IN_SECONDS ) && (int) $hour[1] >= self::PER_HOUR ) {
			return array();
		}
		$sent = isset( $state['sent'] ) && is_array( $state['sent'] ) ? $state['sent'] : array();
		$out  = array();
		foreach ( array_unique( $urls ) as $url ) {
			$k = md5( $url );
			if ( isset( $sent[ $k ] ) && $now - (int) $sent[ $k ] < self::SAME_URL ) {
				continue;
			}
			$out[] = $url;
		}
		return array_slice( $out, 0, self::MAX_URLS );
	}

	/** The state after one request: when each address went out, this hour's count, a pause after 429, the last answer. */
	public static function after_send( array $state, array $urls, $code, $now ) {
		$slot = (int) floor( $now / HOUR_IN_SECONDS );
		$hour = isset( $state['hour'] ) && is_array( $state['hour'] ) && (int) $state['hour'][0] === $slot ? $state['hour'] : array( $slot, 0 );
		$hour[1]       = (int) $hour[1] + 1;
		$state['hour'] = $hour;
		if ( 429 === $code ) {
			$state['paused_until'] = $now + HOUR_IN_SECONDS;
		}
		if ( $code >= 200 && $code < 300 ) {
			$sent = isset( $state['sent'] ) && is_array( $state['sent'] ) ? $state['sent'] : array();
			foreach ( $urls as $url ) {
				$sent[ md5( $url ) ] = $now;
			}
			// Only the newest few hundred are kept: older ones are past the 10 minutes anyway.
			arsort( $sent );
			$state['sent'] = array_slice( $sent, 0, self::KEEP_SENT, true );
		}
		$state['last'] = array( 'at' => $now, 'code' => (int) $code, 'urls' => count( $urls ) );
		return $state;
	}

	private static function same_host( $url ) {
		$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host && $home && strtolower( (string) $host ) === strtolower( (string) $home );
	}
}
