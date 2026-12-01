<?php
namespace MonoRanks;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress Abilities (WordPress 6.9+): lets AI agents (MCP, the REST API) work with MonoRanks inside WordPress, as Yoast
 * SEO and All in One SEO do. Registered only when the Abilities API exists. Three abilities, all for administrators:
 * - monoranks/get-page-issues:  what MonoRanks found on one page, plus the fixes approved for it and ready to apply;
 * - monoranks/apply-fix:         writes one fix the owner approved in MonoRanks (the same as Apply on the Overview);
 * - monoranks/get-page-numbers:  the page's scores and its search and analytics numbers.
 * Nothing here can approve a fix: approval stays with the owner in MonoRanks.
 */
class Abilities {

	const CATEGORY = 'monoranks';

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
	}

	public static function categories() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'MonoRanks', 'monoranks' ),
				'description' => __( 'SEO, AEO and GEO audit results and approved fixes from MonoRanks.', 'monoranks' ),
			)
		);
	}

	public static function abilities() {
		$page_input = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'post_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => __( 'The post or page ID.', 'monoranks' ) ),
				'url'     => array( 'type' => 'string', 'description' => __( 'The page address on this site, used when post_id is not given.', 'monoranks' ) ),
			),
		);
		$read = array(
			'show_in_rest' => true,
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			'mcp'          => array( 'public' => true ),
		);
		wp_register_ability(
			'monoranks/get-page-issues',
			array(
				'label'               => __( 'List page issues', 'monoranks' ),
				'description'         => __( 'Lists what MonoRanks found on one published page of this site (issue title, severity, status) and the fixes the owner approved for it that are ready to apply. Identify the page by post_id or url.', 'monoranks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $page_input,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, 'page_issues' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'meta'                => $read,
			)
		);
		wp_register_ability(
			'monoranks/get-page-numbers',
			array(
				'label'               => __( 'Get page numbers', 'monoranks' ),
				'description'         => __( 'Returns the MonoRanks scores of one published page (site health and AI answer readiness, 0 to 100) and its last 28 days of Google search clicks, impressions and position, plus visits and revenue when Google Analytics is connected. Identify the page by post_id or url.', 'monoranks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $page_input,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, 'page_numbers' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'meta'                => $read,
			)
		);
		wp_register_ability(
			'monoranks/apply-fix',
			array(
				'label'               => __( 'Apply fix', 'monoranks' ),
				'description'         => __( 'Writes one fix that the site owner already approved in MonoRanks (an id from monoranks/get-page-issues ready_fixes). It cannot approve new fixes. Every applied fix can be undone under MonoRanks, Settings.', 'monoranks' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'fix_id' ),
					'properties'           => array( 'fix_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80, 'description' => __( 'The id of a ready fix.', 'monoranks' ) ) ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( __CLASS__, 'apply_fix' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'mcp'          => array( 'public' => true ),
				),
			)
		);
	}

	public static function can_use() {
		return current_user_can( 'manage_options' );
	}

	/** The published post an input names, or a WP_Error. */
	public static function post_from( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		if ( ! $post_id && ! empty( $input['url'] ) ) {
			$post_id = (int) url_to_postid( (string) $input['url'] );
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'monoranks_post_not_found', __( 'No published post or page matches.', 'monoranks' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	private static function not_connected() {
		return new \WP_Error( 'monoranks_not_connected', __( 'This site is not connected to MonoRanks.', 'monoranks' ), array( 'status' => 409 ) );
	}

	public static function page_issues( $input = null ) {
		if ( ! Connection::has_key() ) {
			return self::not_connected();
		}
		$post = self::post_from( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$url    = (string) get_permalink( $post );
		$res    = Api::v1_get( 'pages/findings?url=' . rawurlencode( $url ), 8 );
		$issues = null;
		if ( 200 === $res['code'] && isset( $res['body']['findings'] ) && is_array( $res['body']['findings'] ) ) {
			$issues = array();
			foreach ( $res['body']['findings'] as $f ) {
				if ( ! is_array( $f ) ) {
					continue;
				}
				$issues[] = array(
					'title'        => isset( $f['title'] ) ? (string) $f['title'] : '',
					'severity'     => isset( $f['severity'] ) ? (string) $f['severity'] : '',
					'status'       => isset( $f['status'] ) ? (string) $f['status'] : '',
					'on_this_page' => isset( $f['onThisPage'] ) ? (string) $f['onThisPage'] : '',
				);
			}
		}
		return array(
			'post_id'     => (int) $post->ID,
			'url'         => $url,
			// null: MonoRanks could not be asked (or has not checked this page yet); [] means it found nothing.
			'issues'      => $issues,
			'issues_note' => null === $issues ? ( 404 === $res['code'] ? 'not_checked_yet' : Api::v1_state( $res ) ) : null,
			'ready_fixes' => self::ready_for( (int) $post->ID, $url ),
		);
	}

	/** Fixes approved in MonoRanks for this post, waiting to be written: id, field, current and new value. */
	public static function ready_for( $post_id, $url ) {
		$overview = Insights::overview();
		$out      = array();
		foreach ( $overview && ! empty( $overview['ready'] ) ? $overview['ready'] : array() as $fix ) {
			if ( (int) $fix['post_id'] !== (int) $post_id && ( '' === $fix['url'] || untrailingslashit( $fix['url'] ) !== untrailingslashit( $url ) ) ) {
				continue;
			}
			$out[] = array( 'id' => $fix['id'], 'field' => $fix['field'], 'before' => $fix['before'], 'after' => $fix['after'] );
		}
		return $out;
	}

	public static function page_numbers( $input = null ) {
		if ( ! Connection::has_key() ) {
			return self::not_connected();
		}
		$post = self::post_from( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$url    = (string) get_permalink( $post );
		$score  = Insights::post_score( $post->ID );
		$values = PageValues::for_url( $url );
		return array(
			'post_id'     => (int) $post->ID,
			'url'         => $url,
			'scores'      => $score ? array( 'health' => $score['health'], 'aeo' => $score['aeo'], 'open_issues' => $score['open_issues'], 'checked_at' => $score['audited_at'] ) : null,
			'period'      => PageValues::period(),
			// The source of each number: ok, not_connected, no_access, off or error. A missing row with "ok" means none.
			'search'      => $values ? $values['search'] : 'off',
			'analytics'   => $values ? $values['analytics'] : 'off',
			'numbers'     => $values ? $values['row'] : null,
			'currency'    => $values ? $values['currency'] : '',
		);
	}

	public static function apply_fix( $input = null ) {
		if ( ! Connection::has_key() ) {
			return self::not_connected();
		}
		$id = is_array( $input ) && isset( $input['fix_id'] ) ? sanitize_text_field( (string) $input['fix_id'] ) : '';
		if ( '' === $id || 'all' === $id ) {
			return new \WP_Error( 'monoranks_bad_fix', __( 'Give the id of one ready fix.', 'monoranks' ), array( 'status' => 400 ) );
		}
		$code   = Actions::apply( $id );
		$notice = Admin::notice_for( $code );
		return array( 'ok' => 'applied' === $code, 'result' => $code, 'message' => $notice ? $notice['text'] : '' );
	}
}
