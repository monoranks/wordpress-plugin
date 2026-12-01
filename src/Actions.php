<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/** What the buttons on the plugin's screens do. Each method returns a result code that Admin::notice_for() turns into a notice. */
class Actions {

	/** A key pasted by hand. $base is only honoured on development sites; everywhere else the address is MONORANKS_API_BASE. */
	public static function connect_key( $key, $base = '' ) {
		return self::use_key( $key, $base && Admin::shows_address_field() ? $base : MONORANKS_API_BASE, 'manual' );
	}

	/**
	 * Connect with a key: pasted by hand (manual) or handed back by the connect link (pairing, Handoff). The key is checked
	 * with MonoRanks first; when MonoRanks refuses it, the previous connection stays.
	 */
	public static function use_key( $key, $base, $via = 'manual', $site_id = '' ) {
		$key  = Connection::valid_key( $key );
		$base = Connection::valid_base( $base );
		if ( ! $key ) {
			return 'bad_key';
		}
		if ( ! $base ) {
			return 'bad_address';
		}
		$previous = Connection::get();
		$patch    = array( 'api_base' => $base, 'key' => $key, 'via' => 'pairing' === $via ? 'pairing' : 'manual', 'key_state' => 'ok', 'paired_at' => gmdate( 'c' ), 'paired_by' => wp_get_current_user()->user_login );
		if ( $site_id ) {
			$patch['site_id'] = $site_id;
		}
		Connection::update( $patch );
		$res = Api::send_status();
		if ( 200 !== $res['code'] ) {
			$previous ? update_option( 'monoranks_connection', $previous, false ) : Connection::clear();
			return self::refusal_code( $res['code'] );
		}
		if ( isset( $res['body']['site_id'] ) ) {
			Connection::update( array( 'site_id' => sanitize_text_field( (string) $res['body']['site_id'] ) ) );
		}
		Grow::clear_all();
		Sync::start();
		Insights::refresh_soon();
		return 'connected';
	}

	/** The result code for a status MonoRanks did not take. */
	private static function refusal_code( $code ) {
		return 401 === $code ? 'rejected' : ( 403 === $code ? 'other_site' : 'unreachable' );
	}

	/** "Content sent" only when it was: a key MonoRanks refuses and a send that failed say so. */
	public static function send_now() {
		$res = Api::send_status();
		if ( 401 === $res['code'] || 403 === $res['code'] ) {
			Insights::refresh_soon();
			return self::refusal_code( $res['code'] );
		}
		$sync = Sync::start();
		NotFound::send();
		AiCrawls::send();
		Insights::refresh_soon();
		return empty( $sync['error'] ) ? 'sent' : self::refusal_code( 'key_revoked' === $sync['error'] ? 401 : 0 );
	}

	public static function disconnect() {
		// Tell MonoRanks first, so it revokes this website's key and stops showing the site as connected; a failure here
		// must not keep the plugin connected, so the answer is not checked.
		Api::post( '/disconnect', array( 'reason' => 'disconnected in WordPress' ), 8 );
		Sync::unschedule();
		Connection::clear();
		Insights::clear();
		return 'disconnected';
	}

	/**
	 * Erases everything the plugin stored in WordPress: the connection, the cached audit results and per-page scores,
	 * the redirects and AI access files it was asked to write, and the change log. Pages themselves are left as they
	 * are — a fix that was written stays written; use Undo for those first.
	 */
	public static function delete_everything() {
		Sync::unschedule();
		Connection::clear();
		Insights::clear();
		foreach ( array( 'monoranks', 'monoranks_redirects', 'monoranks_change_log', 'monoranks_ai_bots', 'monoranks_llms_txt', 'monoranks_version', Features::OPTION, IndexNow::OPTION, NotFound::OPTION, AiCrawls::OPTION ) as $option ) {
			delete_option( $option );
		}
		Llms::clear();
		delete_transient( 'monoranks_sync_lock' );
		delete_transient( 'monoranks_refreshing' );
		return 'deleted';
	}

	/**
	 * Apply one fix approved in MonoRanks (its id) or all of them ('all'), then tell MonoRanks what happened. A body edit
	 * is never part of 'all': it is reviewed as a before/after in MonoRanks and applied one at a time from there.
	 */
	public static function apply( $which ) {
		// The list on screen is old and MonoRanks would never hear the result.
		if ( Connection::is_revoked() ) {
			return 'rejected';
		}
		$overview = Insights::overview();
		$changes  = array();
		foreach ( $overview ? $overview['ready'] : array() as $fix ) {
			$mine = 'all' === $which ? 'content' !== $fix['field'] : $fix['id'] === $which;
			if ( $mine ) {
				$changes[] = self::change_from_ready( $fix );
			}
		}
		if ( ! $changes ) {
			return 'apply_failed';
		}
		$results = Writer::apply( $changes, 'MonoRanks (' . wp_get_current_user()->user_login . ')' );
		$done    = array();
		$stale   = 0;
		foreach ( $results as $r ) {
			if ( ! empty( $r['ok'] ) ) {
				$done[] = $r['id'];
			} elseif ( isset( $r['error'] ) && 'changed_since_preview' === $r['error'] ) {
				// That one field holds another value now: it is reviewed again in MonoRanks, not offered as ready.
				Insights::move_to_review( $r['id'], isset( $r['current'] ) ? (string) $r['current'] : '' );
				++$stale;
			}
		}
		Insights::forget_ready( $done );
		Api::post( '/fixes', array( 'results' => $results ), 5 );
		if ( count( $done ) === count( $changes ) ) {
			return 'applied';
		}
		if ( $stale && $stale + count( $done ) === count( $changes ) ) {
			return $done ? 'applied_some_stale' : 'apply_stale';
		}
		return $done ? 'applied_some' : 'apply_failed';
	}

	/** The change Writer::apply expects for one fix approved in MonoRanks. */
	public static function change_from_ready( array $fix ) {
		$c = array( 'id' => $fix['id'], 'field' => $fix['field'], 'value' => (string) $fix['after'], 'expected' => $fix['before'] );
		if ( $fix['post_id'] ) {
			$c['post_id'] = (int) $fix['post_id'];
		} elseif ( ! empty( $fix['term_id'] ) && ! empty( $fix['taxonomy'] ) ) {
			// A category, tag or other archive page.
			$c['term_id']  = (int) $fix['term_id'];
			$c['taxonomy'] = (string) $fix['taxonomy'];
		}
		if ( 'alt' === $fix['field'] ) {
			$c['attachment_id'] = (int) $fix['attachment_id'];
		}
		if ( 'redirect' === $fix['field'] ) {
			$c['from'] = (string) $fix['from'];
		}
		if ( 'content' === $fix['field'] ) {
			$c['op'] = $fix['op'];
		}
		return $c;
	}

	/**
	 * Puts the previous value of one logged change back. The row is addressed by its position in the stored log and by
	 * the moment it was written, because the log is trimmed to its last 200 entries and positions shift under it.
	 */
	public static function undo( $index, $at = '' ) {
		$log = (array) get_option( 'monoranks_change_log', array() );
		if ( $index < 0 || ! isset( $log[ $index ] ) || ! is_array( $log[ $index ] ) ) {
			return 'apply_failed';
		}
		if ( $at && ( ! isset( $log[ $index ]['at'] ) || $at !== $log[ $index ]['at'] ) ) {
			return 'log_moved';
		}
		$change = Writer::reverse( $log[ $index ] );
		$result = $change ? Writer::apply( array( $change ), 'Undo (' . wp_get_current_user()->user_login . ')' ) : array();
		return $result && ! empty( $result[0]['ok'] ) ? 'undone' : 'apply_failed';
	}
}
