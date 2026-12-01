<?php
namespace MonoRanks\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use MonoRanks\AiBots;
use MonoRanks\AiCrawls;
use MonoRanks\Features;
use MonoRanks\IndexNow;
use MonoRanks\Llms;
use MonoRanks\NotFound;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/** IndexNow rate limits, the 404 log, the AI crawler log, the bot list, site tool switches and the llms-full.txt text. */
class SiteToolsTest extends TestCase {
	/** @var array<string,mixed> */
	private $options = array();

	protected function set_up() {
		parent::set_up();
		Monkey\setUp();
		$options = &$this->options;
		Functions\when( 'get_option' )->alias( static function ( $k, $d = false ) use ( &$options ) { return array_key_exists( $k, $options ) ? $options[ $k ] : $d; } );
		Functions\when( 'update_option' )->alias( static function ( $k, $v ) use ( &$options ) { $options[ $k ] = $v; return true; } );
		Functions\when( 'delete_option' )->alias( static function ( $k ) use ( &$options ) { unset( $options[ $k ] ); return true; } );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'untrailingslashit' )->alias( static function ( $s ) { return rtrim( (string) $s, '/\\' ); } );
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'strip_shortcodes' )->alias( static function ( $s ) { return preg_replace( '/\[[^\]]+\]/', '', $s ); } );
	}

	protected function tear_down() {
		Monkey\tearDown();
		parent::tear_down();
	}

	public function test_tools_are_on_by_default_and_can_be_switched_off() {
		$this->assertSame( array( 'indexnow' => true, 'not_found' => true, 'ai_crawls' => true, 'llms' => true ), Features::all() );
		$this->assertTrue( Features::set( 'indexnow', false ) );
		$this->assertFalse( Features::enabled( 'indexnow' ) );
		$this->assertTrue( Features::enabled( 'llms' ) );
		$this->assertFalse( Features::set( 'nope', true ) );
	}

	public function test_indexnow_skips_an_address_sent_in_the_last_ten_minutes() {
		$now   = 1_800_000_000;
		$state = IndexNow::after_send( array(), array( 'https://ex.com/a/' ), 200, $now );
		$this->assertSame( array( 'https://ex.com/b/' ), IndexNow::due( array( 'https://ex.com/a/', 'https://ex.com/b/' ), $state, $now + 60 ) );
		$this->assertSame( array( 'https://ex.com/a/' ), IndexNow::due( array( 'https://ex.com/a/' ), $state, $now + 601 ) );
	}

	public function test_indexnow_pauses_an_hour_after_429_and_caps_requests_per_hour() {
		$now   = 1_800_000_000;
		$state = IndexNow::after_send( array(), array( 'https://ex.com/a/' ), 429, $now );
		$this->assertSame( array(), IndexNow::due( array( 'https://ex.com/z/' ), $state, $now + 100 ) );
		$this->assertSame( array( 'https://ex.com/z/' ), IndexNow::due( array( 'https://ex.com/z/' ), $state, $now + 3601 ) );
		$slot  = (int) floor( $now / 3600 );
		$full  = array( 'hour' => array( $slot, IndexNow::PER_HOUR ) );
		$this->assertSame( array(), IndexNow::due( array( 'https://ex.com/z/' ), $full, $now ) );
		$this->assertSame( array( 'https://ex.com/z/' ), IndexNow::due( array( 'https://ex.com/z/' ), $full, ( $slot + 1 ) * 3600 ) );
	}

	public function test_indexnow_sends_at_most_one_hundred_addresses() {
		$urls = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$urls[] = 'https://ex.com/p' . $i . '/';
		}
		$this->assertCount( 100, IndexNow::due( $urls, array(), 1_800_000_000 ) );
	}

	public function test_404_path_drops_query_and_control_characters() {
		$this->assertSame( '/old page/', NotFound::path( '/old%20page/?utm_source=x&email=a@b.c' ) );
		$this->assertSame( '/a/b', NotFound::path( '//a//b' ) );
		$this->assertSame( '', NotFound::path( 'not-a-path' ) );
	}

	public function test_404_log_counts_hits_and_skips_paths_with_a_redirect() {
		$this->options['monoranks_redirects'] = array( '/moved' => 'https://ex.com/new/' );
		$this->assertTrue( NotFound::record( '/gone/', 1_800_000_000 ) );
		$this->assertTrue( NotFound::record( '/gone/?x=1', 1_800_000_100 ) );
		$this->assertFalse( NotFound::record( '/moved/' ) );
		$log = NotFound::all();
		$this->assertSame( 2, $log['/gone/']['hits'] );
		$this->assertSame( gmdate( 'c', 1_800_000_000 ), $log['/gone/']['first'] );
		$this->assertSame( gmdate( 'c', 1_800_000_100 ), $log['/gone/']['last'] );
		$this->assertArrayNotHasKey( '/moved/', $log );
	}

	public function test_404_log_keeps_the_most_hit_paths_when_full() {
		$log = array();
		for ( $i = 0; $i < NotFound::MAX + 5; $i++ ) {
			$log[ '/p' . $i ] = array( 'hits' => $i < 5 ? 1 : 3, 'first' => '2026-01-01', 'last' => '2026-01-0' . ( 1 + $i % 9 ) );
		}
		$kept = NotFound::trim( $log );
		$this->assertCount( NotFound::MAX, $kept );
		$this->assertArrayNotHasKey( '/p0', $kept );
		$this->assertArrayHasKey( '/p6', $kept );
	}

	public function test_slug_change_redirects_old_to_new_without_loops_or_chains() {
		$existing = array(
			'/new-name' => 'https://ex.com/old-name/', // The post moved back: this one would loop.
			'/oldest'   => 'https://ex.com/old-name/', // Chain: now points at the newest address.
			'/other'    => 'https://ex.com/else/',
		);
		$changes = NotFound::slug_changes( '/old-name/', 'https://ex.com/new-name/', $existing );
		$this->assertSame( array( '/new-name', '' ), array( $changes[0]['from'], $changes[0]['value'] ) );
		$this->assertSame( array( '/old-name/', 'https://ex.com/new-name/' ), array( $changes[1]['from'], $changes[1]['value'] ) );
		$this->assertSame( array( '/oldest', 'https://ex.com/new-name/', 'https://ex.com/old-name/' ), array( $changes[2]['from'], $changes[2]['value'], $changes[2]['expected'] ) );
		$this->assertCount( 3, $changes );
	}

	public function test_bot_list_matches_user_agents_and_skips_robots_only_tokens() {
		$this->assertSame( 'GPTBot', AiBots::match( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)' ) );
		$this->assertSame( 'Claude-User', AiBots::match( 'Mozilla/5.0 (compatible; Claude-User/1.0; +Claude-User@anthropic.com)' ) );
		$this->assertSame( 'PerplexityBot', AiBots::match( 'Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)' ) );
		$this->assertSame( '', AiBots::match( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0 Safari/537.36' ) );
		$this->assertSame( '', AiBots::match( 'Google-Extended' ) );
		$this->assertSame( 'chatgpt', AiBots::engine( 'OAI-SearchBot' ) );
		$this->assertContains( 'Google-Extended', AiBots::robots_tokens() );
	}

	public function test_ai_crawl_log_counts_per_day_bot_and_path_and_skips_404s() {
		$day = 1_800_000_000;
		$this->assertTrue( AiCrawls::count( 'GPTBot', '/pricing/?ref=x', false, $day ) );
		$this->assertTrue( AiCrawls::count( 'GPTBot', '/pricing/', false, $day + 60 ) );
		$this->assertTrue( AiCrawls::count( 'ClaudeBot', '/pricing/', false, $day ) );
		$this->assertFalse( AiCrawls::count( 'GPTBot', '/missing/', true, $day ) );
		$this->assertFalse( AiCrawls::count( 'NotABot', '/pricing/', false, $day ) );
		$rows = AiCrawls::rows();
		$this->assertCount( 2, $rows );
		$this->assertSame( array( 'day' => gmdate( 'Y-m-d', $day ), 'bot' => 'GPTBot', 'engine' => 'chatgpt', 'path' => '/pricing/', 'hits' => 2 ), $rows[0] );
	}

	public function test_ai_crawl_log_drops_the_oldest_days_when_full() {
		$log = array();
		for ( $i = 0; $i < AiCrawls::MAX; $i++ ) {
			$log[ '2026-11-02|GPTBot|/p' . $i ] = 1;
		}
		$log['2026-11-01|GPTBot|/oldest'] = 1;
		$this->options[ AiCrawls::OPTION ]  = $log;
		AiCrawls::count( 'GPTBot', '/new', false, strtotime( '2026-11-03 10:00:00 UTC' ) );
		$kept = AiCrawls::all();
		$this->assertCount( AiCrawls::MAX, $kept );
		$this->assertArrayNotHasKey( '2026-11-01|GPTBot|/oldest', $kept );
		$this->assertArrayHasKey( '2026-11-03|GPTBot|/new', $kept );
	}

	public function test_ai_crawl_log_keeps_only_today_after_a_send() {
		$now = strtotime( '2026-11-03 10:00:00 UTC' );
		$log = array( '2026-11-02|GPTBot|/a' => 4, '2026-11-03|GPTBot|/a' => 2, '2026-11-03|ClaudeBot|/b' => 1 );
		$this->assertSame( array( '2026-11-03|GPTBot|/a' => 2, '2026-11-03|ClaudeBot|/b' => 1 ), AiCrawls::keep_today( $log, $now ) );
	}

	public function test_llms_full_body_is_plain_text_without_blocks_or_scripts() {
		$post               = new \WP_Post();
		$post->post_content = "<!-- wp:paragraph -->\n<p>First &amp; best.</p>\n<!-- /wp:paragraph -->[gallery ids=\"1\"]<script>x()</script><h2>Price</h2><p>€10</p>";
		$this->assertSame( "First & best.\n\nPrice\n€10", Llms::body( $post ) );
	}
}
