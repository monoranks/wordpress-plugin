<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps /llms.txt and /llms-full.txt served and fresh while the site is connected and the tool is on (Features 'llms').
 *
 * - /llms.txt: an llms.txt the owner approved in MonoRanks always wins (AiAccess serves it). Otherwise the newest draft
 *   MonoRanks builds from its last check of the site (GET /api/connector/llms-txt), fetched again 15 minutes after content
 *   changes and once a day; until MonoRanks has one, a simple list of the site's pages built here.
 * - /llms-full.txt: built here from the published posts and pages (plain text of each), rebuilt after content changes.
 *
 * Neither file is served over a physical file or another plugin: both answer only requests WordPress was about to answer
 * with "not found" (a physical file is served by the web server before WordPress runs; a plugin that serves the file
 * answers before WordPress decides the address is not found, or earlier on template_redirect).
 */
class Llms {

	const OPTION_DRAFT  = 'monoranks_llms_auto';
	const FULL_CACHE    = 'monoranks_llms_full';
	const REFRESH_HOOK  = 'monoranks_llms_refresh';
	const FULL_POSTS    = 200;
	const FULL_CHARS    = 20000;
	const FULL_MAX      = 2000000;
	const LIST_PER_TYPE = 50;

	public static function register() {
		// Just before redirect_canonical (10), which may send an unknown address to a guessed page.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 9 );
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'refresh' ) );
	}

	public static function maybe_serve() {
		// Nothing on the site claimed the address: WordPress found nothing (404), or fell back to the home page (some servers
		// hand WordPress a file name it cannot route). A page or post that really lives there is left alone.
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! function_exists( 'is_404' ) || ! ( is_404() || is_front_page() || is_home() ) || ! Features::on( 'llms' ) ) {
			return;
		}
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '/llms.txt' === $path ) {
			$text = self::llms_txt();
		} elseif ( '/llms-full.txt' === $path ) {
			$text = self::llms_full();
		} else {
			return;
		}
		if ( '' === $text || file_exists( ABSPATH . ltrim( (string) $path, '/' ) ) ) {
			return;
		}
		status_header( 200 );
		CachePurger::no_cache_response();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text built from published content
		exit;
	}

	/** What /llms.txt answers: the draft MonoRanks built, else the simple list built here. */
	public static function llms_txt() {
		$draft = get_option( self::OPTION_DRAFT, array() );
		if ( is_array( $draft ) && ! empty( $draft['text'] ) && is_string( $draft['text'] ) ) {
			return $draft['text'];
		}
		return self::build_list();
	}

	/** Content changed: drop the full file now, and fetch MonoRanks' draft again in 15 minutes (after its recheck). */
	public static function changed() {
		delete_transient( self::FULL_CACHE );
		if ( Features::on( 'llms' ) && ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_single_event( time() + 15 * MINUTE_IN_SECONDS, self::REFRESH_HOOK );
		}
	}

	/** Fetches the newest draft from MonoRanks. A route MonoRanks does not have yet (404) or an empty draft keeps the last one. */
	public static function refresh() {
		if ( ! Features::on( 'llms' ) ) {
			return false;
		}
		$res = Api::get( '/llms-txt', 15 );
		if ( 200 !== $res['code'] || ! is_array( $res['body'] ) || empty( $res['body']['text'] ) || ! is_string( $res['body']['text'] ) ) {
			return false;
		}
		$text = wp_strip_all_tags( mb_substr( $res['body']['text'], 0, 200000 ) );
		$old  = self::llms_txt();
		update_option( self::OPTION_DRAFT, array( 'text' => $text, 'fetched_at' => gmdate( 'c' ) ), false );
		if ( $old !== $text && '' === AiAccess::get_llms() ) {
			CachePurger::file( '/llms.txt' );
		}
		return true;
	}

	/** A plain llms.txt: the site name and tagline, then up to 50 of the newest items of each public post type. */
	public static function build_list() {
		$out = self::header();
		foreach ( Content::post_types() as $type ) {
			$obj   = get_post_type_object( $type );
			$posts = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => self::LIST_PER_TYPE, 'orderby' => 'modified', 'order' => 'DESC', 'has_password' => false, 'suppress_filters' => false ) );
			$lines = array();
			foreach ( $posts as $post ) {
				if ( self::hidden( $post ) ) {
					continue;
				}
				$desc    = self::summary( $post );
				$lines[] = '- [' . self::link_text( get_the_title( $post ) ) . '](' . get_permalink( $post ) . ')' . ( '' !== $desc ? ': ' . $desc : '' );
			}
			if ( $lines ) {
				$out .= "\n## " . ( $obj ? $obj->labels->name : $type ) . "\n\n" . implode( "\n", $lines ) . "\n";
			}
		}
		return $out;
	}

	/** llms-full.txt: every published post and page (newest 200) with its plain text, cached until content changes. */
	public static function llms_full() {
		$cached = get_transient( self::FULL_CACHE );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$out   = self::header();
		$posts = get_posts( array( 'post_type' => Content::post_types(), 'post_status' => 'publish', 'numberposts' => self::FULL_POSTS, 'orderby' => 'modified', 'order' => 'DESC', 'has_password' => false, 'suppress_filters' => false ) );
		foreach ( $posts as $post ) {
			if ( self::hidden( $post ) ) {
				continue;
			}
			$piece = "\n## " . self::plain( get_the_title( $post ) ) . "\n\nURL: " . get_permalink( $post ) . "\n\n" . self::body( $post ) . "\n";
			if ( strlen( $out ) + strlen( $piece ) > self::FULL_MAX ) {
				break;
			}
			$out .= $piece;
		}
		set_transient( self::FULL_CACHE, $out, DAY_IN_SECONDS );
		return $out;
	}

	private static function header() {
		$name = self::plain( get_bloginfo( 'name' ) );
		$tag  = self::plain( get_bloginfo( 'description' ) );
		return '# ' . ( '' !== $name ? $name : wp_parse_url( home_url(), PHP_URL_HOST ) ) . "\n" . ( '' !== $tag ? "\n> " . $tag . "\n" : '' );
	}

	/** A post hidden from search (noindex in the SEO plugin or set by MonoRanks) stays out of both files. */
	private static function hidden( \WP_Post $post ) {
		return '1' === (string) SeoFields::get( $post->ID, 'noindex' ) || post_password_required( $post );
	}

	/** The SEO description, else the excerpt, as one line of at most 30 words. */
	private static function summary( \WP_Post $post ) {
		$desc = (string) SeoFields::get( $post->ID, 'seo_description' );
		if ( '' === trim( $desc ) ) {
			$desc = has_excerpt( $post ) ? $post->post_excerpt : '';
		}
		return wp_trim_words( self::plain( $desc ), 30, '…' );
	}

	/** The post body as plain text: no shortcodes, blocks or tags, paragraphs kept, at most FULL_CHARS characters. */
	public static function body( \WP_Post $post ) {
		$html = strip_shortcodes( (string) $post->post_content );
		$html = preg_replace( '/<!--.*?-->/s', '', $html );
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html );
		$html = preg_replace( '#</(p|div|h[1-6]|li|blockquote|tr)>|<br\s*/?>#i', "\n", (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( "/\n{3,}/", "\n\n", (string) preg_replace( "/[ \t]+/", ' ', $text ) ) );
		return mb_substr( $text, 0, self::FULL_CHARS );
	}

	private static function plain( $s ) {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	private static function link_text( $s ) {
		return str_replace( array( '[', ']' ), '', self::plain( $s ) );
	}

	public static function clear() {
		delete_option( self::OPTION_DRAFT );
		delete_transient( self::FULL_CACHE );
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
	}
}
