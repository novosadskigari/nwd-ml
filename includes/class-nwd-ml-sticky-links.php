<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sticky Links Module (replaces WPML Sticky Links):
 * Dynamically resolves `/?page_id=123`, `/?p=123`, and full-URL sticky links in post content,
 * excerpts, and widgets to their clean pretty permalinks (in the target page's language).
 */
class NWD_ML_Sticky_Links {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	/** @var array<int, string> */
	private $permalink_cache = array();

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		add_filter( 'the_content', array( $this, 'resolve_sticky_links' ), 5 );
		add_filter( 'the_excerpt', array( $this, 'resolve_sticky_links' ), 5 );
		add_filter( 'widget_text', array( $this, 'resolve_sticky_links' ), 5 );
		add_filter( 'widget_text_content', array( $this, 'resolve_sticky_links' ), 5 );
	}

	public function resolve_sticky_links( $content ) {
		if ( ! is_string( $content ) || ( false === strpos( $content, 'page_id=' ) && false === strpos( $content, '?p=' ) ) ) {
			return $content;
		}

		$host         = (string) parse_url( (string) get_option( 'home' ), PHP_URL_HOST );
		$host_pattern = preg_quote( preg_replace( '/^www\./i', '', $host ), '~' );

		// Match href=".../?page_id=123" or href="/?p=123" or full domain URLs with optional #anchor.
		$pattern = '~(href\s*=\s*["\'])(?:(?:https?:)?//(?:www\.)?' . $host_pattern . ')?(?:/[a-z]{2})?/?\?(?:page_id|p)=([0-9]+)(#[A-Za-z0-9_\-]+)?(["\'])~i';

		$result = preg_replace_callback(
			$pattern,
			function ( $matches ) {
				$prefix  = $matches[1];
				$post_id = (int) $matches[2];
				$anchor  = $matches[3] ?? '';
				$suffix  = $matches[4];

				if ( $post_id <= 0 ) {
					return $matches[0];
				}
				if ( ! isset( $this->permalink_cache[ $post_id ] ) ) {
					$url = get_permalink( $post_id );
					$this->permalink_cache[ $post_id ] = is_string( $url ) && '' !== $url ? $url : '';
				}
				if ( '' === $this->permalink_cache[ $post_id ] ) {
					return $matches[0];
				}
				return $prefix . esc_url( $this->permalink_cache[ $post_id ] . $anchor ) . $suffix;
			},
			$content
		);

		return is_string( $result ) ? $result : $content;
	}

	/**
	 * Count how many posts/pages currently contain sticky links (?page_id= or ?p=).
	 */
	public function count_posts_with_sticky_links(): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private') AND (post_content LIKE '%?page_id=%' OR post_content LIKE '%?p=%')"
		);
	}

	/**
	 * Optional one-click tool to permanently convert sticky links in DB to pretty permalinks.
	 */
	public function revert_sticky_links_in_db(): int {
		global $wpdb;
		$rows    = $wpdb->get_results(
			"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private') AND (post_content LIKE '%?page_id=%' OR post_content LIKE '%?p=%')"
		);
		$updated = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$new_content = $this->resolve_sticky_links( $row->post_content );
				if ( $new_content !== $row->post_content ) {
					$wpdb->update(
						$wpdb->posts,
						array( 'post_content' => $new_content ),
						array( 'ID' => (int) $row->ID ),
						array( '%s' ),
						array( '%d' )
					);
					clean_post_cache( (int) $row->ID );
					$updated++;
				}
			}
		}
		return $updated;
	}
}
