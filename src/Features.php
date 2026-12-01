<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * The site tools the owner can switch off under MonoRanks → Settings. All are on by default and all of them only run
 * while the site is connected (nothing leaves the site before that):
 * - indexnow:  tell IndexNow search engines (Bing, Yandex, Naver, Seznam …) about a published or changed page;
 * - not_found: count the addresses that answer "not found", grouped by address (no visitor data);
 * - ai_crawls: count the pages AI crawlers fetch, per crawler and day (no IPs);
 * - llms:      serve /llms.txt and /llms-full.txt when nothing else on the site does.
 */
class Features {

	const OPTION = 'monoranks_features';
	const ALL    = array( 'indexnow', 'not_found', 'ai_crawls', 'llms' );

	/** @return array<string,bool> */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( self::ALL as $name ) {
			$out[ $name ] = ! isset( $stored[ $name ] ) || (bool) $stored[ $name ];
		}
		return $out;
	}

	/** Whether a tool is switched on (it may still wait for a connection). */
	public static function enabled( $name ) {
		$all = self::all();
		return ! empty( $all[ $name ] );
	}

	/** Switched on and the site is connected: the tool may run. */
	public static function on( $name ) {
		return self::enabled( $name ) && Connection::has_key() && ! Connection::is_revoked();
	}

	public static function set( $name, $on ) {
		if ( ! in_array( $name, self::ALL, true ) ) {
			return false;
		}
		$all          = self::all();
		$all[ $name ] = (bool) $on;
		update_option( self::OPTION, $all, true );
		return true;
	}
}
