<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * The one maintained list of AI crawlers the plugin knows. Each entry is the crawler's published token, which is both
 * its robots.txt user-agent name and (when `ua` is true) the word its requests carry in the User-Agent header. `engine`
 * names the AI product the crawler feeds, so MonoRanks can line crawls up with that product's answers.
 * Tokens with `ua` false (Google-Extended, Applebot-Extended) are robots.txt switches only: they never fetch pages.
 * Identification by user agent is the vendors' own standard; it is not a judgement about the page.
 */
class AiBots {

	const LIST = array(
		'GPTBot'               => array( 'engine' => 'chatgpt', 'ua' => true ),
		'OAI-SearchBot'        => array( 'engine' => 'chatgpt', 'ua' => true ),
		'ChatGPT-User'         => array( 'engine' => 'chatgpt', 'ua' => true ),
		'ClaudeBot'            => array( 'engine' => 'claude', 'ua' => true ),
		'Claude-SearchBot'     => array( 'engine' => 'claude', 'ua' => true ),
		'Claude-User'          => array( 'engine' => 'claude', 'ua' => true ),
		'PerplexityBot'        => array( 'engine' => 'perplexity', 'ua' => true ),
		'Perplexity-User'      => array( 'engine' => 'perplexity', 'ua' => true ),
		'Google-Extended'      => array( 'engine' => 'gemini', 'ua' => false ),
		'Google-CloudVertexBot' => array( 'engine' => 'gemini', 'ua' => true ),
		'Applebot-Extended'    => array( 'engine' => 'apple', 'ua' => false ),
		'meta-externalagent'   => array( 'engine' => 'meta', 'ua' => true ),
		'meta-externalfetcher' => array( 'engine' => 'meta', 'ua' => true ),
		'Amazonbot'            => array( 'engine' => 'amazon', 'ua' => true ),
		'Bytespider'           => array( 'engine' => 'bytedance', 'ua' => true ),
		'CCBot'                => array( 'engine' => 'commoncrawl', 'ua' => true ),
		'DuckAssistBot'        => array( 'engine' => 'duckduckgo', 'ua' => true ),
		'MistralAI-User'       => array( 'engine' => 'mistral', 'ua' => true ),
		'cohere-ai'            => array( 'engine' => 'cohere', 'ua' => true ),
	);

	/** Tokens a robots.txt rule may name (AiAccess). */
	public static function robots_tokens() {
		return array_keys( self::LIST );
	}

	/** The crawler a User-Agent header belongs to, or '' when it is none of the list. Longest tokens are tried first. */
	public static function match( $user_agent ) {
		$ua = (string) $user_agent;
		if ( '' === $ua ) {
			return '';
		}
		$tokens = array_keys( array_filter( self::LIST, static function ( $b ) { return $b['ua']; } ) );
		usort( $tokens, static function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
		foreach ( $tokens as $token ) {
			if ( false !== stripos( $ua, $token ) ) {
				return $token;
			}
		}
		return '';
	}

	public static function engine( $token ) {
		return isset( self::LIST[ $token ] ) ? self::LIST[ $token ]['engine'] : '';
	}
}
