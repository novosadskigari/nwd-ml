<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL Routing, Language Detection, Query Filtering, Nav Menu Translation, Front Page, REST API & SEO hreflang.
 */
class NWD_ML_Router {

	/** @var NWD_ML_DB */
	private $db;

	/** @var string */
	private $current_lang = 'en';

	/** @var string */
	private $default_lang = 'en';

	/** @var bool */
	private $is_rest_request = false;

	/** @var bool */
	private $url_rewritten = false;

	/** @var string */
	private $original_request_uri = '';

	/** @var bool Guard against recursive URL filtering */
	private $in_url_filter = false;

	public function __construct( NWD_ML_DB $db ) {
		$this->db = $db;
	}

	public function init(): void {
		$this->default_lang = $this->db->get_default_language();
		$this->current_lang = $this->default_lang;
		$this->detect_and_rewrite_request();

		// Locale switching.
		add_filter( 'locale', array( $this, 'filter_locale' ), 1 );
		add_filter( 'determine_locale', array( $this, 'filter_locale' ), 1 );

		// URL filters.
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 4 );
		add_filter( 'page_link', array( $this, 'filter_post_permalink' ), 10, 3 );
		add_filter( 'post_link', array( $this, 'filter_post_permalink' ), 10, 3 );
		add_filter( 'post_type_link', array( $this, 'filter_post_permalink' ), 10, 3 );
		add_filter( 'term_link', array( $this, 'filter_term_link' ), 10, 3 );
		add_filter( 'rest_url', array( $this, 'filter_rest_url' ), 10, 4 );

		// Front page & posts page per language.
		add_filter( 'option_page_on_front', array( $this, 'filter_page_on_front' ), 10, 1 );
		add_filter( 'option_page_for_posts', array( $this, 'filter_page_for_posts' ), 10, 1 );

		// Query filtering (frontend, REST API, and admin post lists).
		add_filter( 'posts_join', array( $this, 'filter_posts_join' ), 10, 2 );
		add_filter( 'posts_where', array( $this, 'filter_posts_where' ), 10, 2 );
		add_filter( 'get_pages', array( $this, 'filter_get_pages' ), 10, 2 );

		// Navigation menus & nav widgets per language.
		add_filter( 'theme_mod_nav_menu_locations', array( $this, 'filter_nav_menu_locations' ), 10, 1 );
		add_filter( 'widget_display_callback', array( $this, 'filter_nav_menu_widget' ), 10, 3 );

		// SEO hreflang & Yoast compatibility.
		add_action( 'wp_head', array( $this, 'output_hreflang_tags' ), 1 );
		add_filter( 'wpseo_canonical', array( $this, 'filter_yoast_canonical' ), 10, 1 );

		// Canonical redirect protection so /sr/ doesn't bounce back to /.
		add_filter( 'redirect_canonical', array( $this, 'filter_redirect_canonical' ), 10, 2 );

		// Auto-assign language when creating a new post/page.
		add_action( 'wp_insert_post', array( $this, 'on_insert_post' ), 20, 3 );
		add_action( 'deleted_post', array( $this, 'on_deleted_post' ), 10, 1 );
	}

	private function detect_and_rewrite_request(): void {
		$langs = $this->db->get_languages( true );
		if ( count( $langs ) <= 1 ) {
			return;
		}

		$req_uri                    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$this->original_request_uri = $req_uri;

		$path = (string) parse_url( $req_uri, PHP_URL_PATH );
		$qs   = (string) parse_url( $req_uri, PHP_URL_QUERY );

		// Check if URL starts with /{lang}/ or equals /{lang}.
		foreach ( $langs as $code => $lang_obj ) {
			if ( $code === $this->default_lang ) {
				continue;
			}
			if ( preg_match( '#^/' . preg_quote( $code, '#' ) . '(/.*)?$#', $path, $m ) ) {
				$this->current_lang = $code;
				$rest_of_path       = isset( $m[1] ) && '' !== $m[1] ? $m[1] : '/';

				if ( false !== strpos( $rest_of_path, '/wp-json' ) ) {
					$this->is_rest_request = true;
				}

				// Strip the /{lang} prefix from REQUEST_URI so WordPress native routing resolves pages, REST API, and wp-admin cleanly!
				if ( 0 !== strpos( $rest_of_path, '/wp-admin' ) ) {
					$_SERVER['REQUEST_URI'] = $rest_of_path . ( '' !== $qs ? '?' . $qs : '' );
					$this->url_rewritten    = true;
				} else {
					// Redirect /sr/wp-admin/... cleanly or set admin language.
					$_SERVER['REQUEST_URI'] = $rest_of_path . ( '' !== $qs ? '?' . $qs : '' );
					$this->url_rewritten    = true;
				}
				return;
			}
		}

		// Explicit ?lang= query param (used in wp-admin and REST API).
		if ( isset( $_GET['lang'] ) ) {
			$req_lang = sanitize_key( (string) $_GET['lang'] );
			if ( 'all' === $req_lang && is_admin() ) {
				$this->current_lang = 'all';
				$this->set_admin_lang_cookie( 'all' );
				return;
			}
			if ( $this->db->is_active_language( $req_lang ) ) {
				$this->current_lang = $req_lang;
				if ( is_admin() ) {
					$this->set_admin_lang_cookie( $req_lang );
				}
				return;
			}
		}

		// In wp-admin, detect language from post being edited or admin cookie.
		if ( is_admin() ) {
			if ( isset( $_GET['post'] ) && is_numeric( $_GET['post'] ) ) {
				$pid  = (int) $_GET['post'];
				$type = get_post_type( $pid );
				if ( $type ) {
					$plang = $this->db->get_element_language( $pid, 'post_' . $type );
					if ( $plang && $this->db->is_active_language( $plang ) ) {
						$this->current_lang = $plang;
						return;
					}
				}
			}
			if ( ! empty( $_COOKIE['nwd_ml_admin_lang'] ) ) {
				$cookie_lang = sanitize_key( (string) $_COOKIE['nwd_ml_admin_lang'] );
				if ( 'all' === $cookie_lang || $this->db->is_active_language( $cookie_lang ) ) {
					$this->current_lang = $cookie_lang;
					return;
				}
			}
		}
	}

	private function set_admin_lang_cookie( string $lang ): void {
		if ( ! headers_sent() ) {
			setcookie( 'nwd_ml_admin_lang', $lang, time() + DAY_IN_SECONDS * 30, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, is_ssl(), true );
		}
	}

	public function get_current_language(): string {
		return $this->current_lang;
	}

	public function get_default_language(): string {
		return $this->default_lang;
	}

	public function set_current_language( string $lang ): void {
		if ( 'all' === $lang || $this->db->is_active_language( $lang ) ) {
			$this->current_lang = $lang;
		}
	}

	public function filter_locale( string $locale ): string {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $locale;
		}
		$langs = $this->db->get_languages( true );
		if ( isset( $langs[ $this->current_lang ] ) && ! empty( $langs[ $this->current_lang ]->locale ) ) {
			return (string) $langs[ $this->current_lang ]->locale;
		}
		return $locale;
	}

	public function add_lang_prefix( string $url, string $lang ): string {
		if ( $lang === $this->default_lang || 'all' === $lang || '' === $lang ) {
			return $url;
		}
		$home = untrailingslashit( (string) get_option( 'home' ) );
		if ( 0 !== strpos( $url, $home ) ) {
			return $url;
		}
		$rel = substr( $url, strlen( $home ) );
		// Never double-prefix.
		if ( preg_match( '#^/' . preg_quote( $lang, '#' ) . '(/|$)#', $rel ) ) {
			return $url;
		}
		// Never prefix wp-content, wp-includes, wp-login, wp-admin, xmlrpc.
		if ( preg_match( '#^/(wp-content|wp-includes|wp-login\.php|wp-admin|xmlrpc\.php)#', $rel ) ) {
			return $url;
		}
		return $home . '/' . $lang . ( '' === $rel ? '/' : ( '/' === $rel[0] ? $rel : '/' . $rel ) );
	}

	public function strip_lang_prefix( string $url ): string {
		$home = untrailingslashit( (string) get_option( 'home' ) );
		if ( 0 !== strpos( $url, $home ) ) {
			return $url;
		}
		$rel   = substr( $url, strlen( $home ) );
		$langs = $this->db->get_languages( true );
		foreach ( $langs as $code => $l ) {
			if ( $code === $this->default_lang ) {
				continue;
			}
			if ( preg_match( '#^/' . preg_quote( $code, '#' ) . '(/.*)?$#', $rel, $m ) ) {
				$rest = isset( $m[1] ) && '' !== $m[1] ? $m[1] : '/';
				return $home . $rest;
			}
		}
		return $url;
	}

	public function filter_home_url( string $url, string $path, $orig_scheme, $blog_id ): string {
		if ( $this->in_url_filter || is_admin() ) {
			return $url;
		}
		if ( $this->current_lang === $this->default_lang || 'all' === $this->current_lang ) {
			return $url;
		}
		$this->in_url_filter = true;
		$result              = $this->add_lang_prefix( $url, $this->current_lang );
		$this->in_url_filter = false;
		return $result;
	}

	public function filter_rest_url( string $url, string $path, $blog_id, $scheme ): string {
		if ( $this->current_lang !== $this->default_lang && 'all' !== $this->current_lang ) {
			return $this->add_lang_prefix( $url, $this->current_lang );
		}
		return $url;
	}

	public function filter_post_permalink( string $permalink, $post, $leavename = false ): string {
		if ( $this->in_url_filter ) {
			return $permalink;
		}
		$post_id = is_object( $post ) ? (int) $post->ID : (int) $post;
		if ( $post_id <= 0 ) {
			return $permalink;
		}
		$post_type = get_post_type( $post_id );
		if ( ! $post_type ) {
			return $permalink;
		}
		$lang = $this->db->get_element_language( $post_id, 'post_' . $post_type );
		if ( ! $lang ) {
			return $permalink;
		}

		$this->in_url_filter = true;
		$clean               = $this->strip_lang_prefix( $permalink );

		// If this post is the front page for its language, return language home URL!
		$raw_front = (int) get_option( 'page_on_front_raw', 0 );
		if ( ! $raw_front ) {
			remove_filter( 'option_page_on_front', array( $this, 'filter_page_on_front' ), 10 );
			$raw_front = (int) get_option( 'page_on_front' );
			add_filter( 'option_page_on_front', array( $this, 'filter_page_on_front' ), 10, 1 );
		}
		$lang_front = $raw_front > 0 ? $this->db->get_translated_element_id( $raw_front, 'post_page', $lang, false ) : null;
		if ( $lang_front && (int) $lang_front === $post_id ) {
			$home                = trailingslashit( (string) get_option( 'home' ) );
			$result              = ( $lang === $this->default_lang ) ? $home : trailingslashit( $this->add_lang_prefix( $home, $lang ) );
			$this->in_url_filter = false;
			return $result;
		}

		$result              = ( $lang === $this->default_lang ) ? $clean : $this->add_lang_prefix( $clean, $lang );
		$this->in_url_filter = false;
		return $result;
	}

	public function filter_term_link( $termlink, $term, $taxonomy ) {
		if ( ! is_string( $termlink ) || $this->in_url_filter ) {
			return $termlink;
		}
		$tt_id = is_object( $term ) && isset( $term->term_taxonomy_id ) ? (int) $term->term_taxonomy_id : 0;
		if ( $tt_id <= 0 ) {
			return $termlink;
		}
		$lang = $this->db->get_element_language( $tt_id, 'tax_' . $taxonomy );
		if ( ! $lang ) {
			return $termlink;
		}
		$this->in_url_filter = true;
		$clean               = $this->strip_lang_prefix( $termlink );
		$result              = ( $lang === $this->default_lang ) ? $clean : $this->add_lang_prefix( $clean, $lang );
		$this->in_url_filter = false;
		return $result;
	}

	public function filter_page_on_front( $value ) {
		$id = (int) $value;
		if ( $id <= 0 || is_admin() || 'all' === $this->current_lang ) {
			return $value;
		}
		$translated = $this->db->get_translated_element_id( $id, 'post_page', $this->current_lang, true );
		return $translated ?: $value;
	}

	public function filter_page_for_posts( $value ) {
		$id = (int) $value;
		if ( $id <= 0 || is_admin() || 'all' === $this->current_lang ) {
			return $value;
		}
		$translated = $this->db->get_translated_element_id( $id, 'post_page', $this->current_lang, true );
		return $translated ?: $value;
	}

	private function should_filter_query( WP_Query $query ): bool {
		if ( 'all' === $this->current_lang ) {
			return false;
		}
		if ( $query->get( 'suppress_filters' ) || $query->get( 'nwd_ml_all_languages' ) ) {
			return false;
		}
		// Never filter queries that explicitly request specific post IDs (p, page_id, post__in).
		if ( $query->get( 'p' ) || $query->get( 'page_id' ) || ! empty( $query->get( 'post__in' ) ) ) {
			return false;
		}
		$post_type = $query->get( 'post_type' );
		if ( empty( $post_type ) ) {
			if ( $query->is_page() || $query->get( 'pagename' ) ) {
				$post_type = 'page';
			} else {
				$post_type = 'post';
			}
		}
		$translatable = $this->get_translatable_post_types();
		if ( is_array( $post_type ) ) {
			$intersect = array_intersect( $post_type, $translatable );
			return ! empty( $intersect );
		}
		return in_array( (string) $post_type, $translatable, true );
	}

	/**
	 * @return string[]
	 */
	public function get_translatable_post_types(): array {
		return (array) apply_filters( 'nwd_ml_translatable_post_types', array( 'post', 'page' ) );
	}

	public function filter_posts_join( string $join, WP_Query $query ): string {
		global $wpdb;
		if ( ! $this->should_filter_query( $query ) ) {
			return $join;
		}
		if ( false !== strpos( $join, 'nwd_ml_tr' ) ) {
			return $join;
		}
		$join .= " LEFT JOIN {$this->db->t_translations} AS nwd_ml_tr ON nwd_ml_tr.element_id = {$wpdb->posts}.ID AND nwd_ml_tr.element_type LIKE 'post\\_%' ";
		return $join;
	}

	public function filter_posts_where( string $where, WP_Query $query ): string {
		global $wpdb;
		if ( ! $this->should_filter_query( $query ) ) {
			return $where;
		}
		$lang = esc_sql( $this->current_lang );
		if ( $this->current_lang === $this->default_lang ) {
			$where .= " AND (nwd_ml_tr.language_code = '{$lang}' OR nwd_ml_tr.language_code IS NULL) ";
		} else {
			$where .= " AND nwd_ml_tr.language_code = '{$lang}' ";
		}
		return $where;
	}

	public function filter_get_pages( $pages, $args ) {
		if ( ! is_array( $pages ) || empty( $pages ) || 'all' === $this->current_lang || ! empty( $args['nwd_ml_all_languages'] ) ) {
			return $pages;
		}
		$filtered = array();
		foreach ( $pages as $page ) {
			$plang = $this->db->get_element_language( (int) $page->ID, 'post_' . $page->post_type );
			if ( $plang === $this->current_lang || ( null === $plang && $this->current_lang === $this->default_lang ) ) {
				$filtered[] = $page;
			}
		}
		return $filtered;
	}

	public function filter_nav_menu_locations( $locations ) {
		if ( ! is_array( $locations ) || is_admin() || 'all' === $this->current_lang ) {
			return $locations;
		}
		foreach ( $locations as $loc => $term_id ) {
			$term_id = (int) $term_id;
			if ( $term_id <= 0 ) {
				continue;
			}
			$translated_term_id = $this->get_translated_nav_menu_term_id( $term_id, $this->current_lang );
			if ( $translated_term_id > 0 ) {
				$locations[ $loc ] = $translated_term_id;
			}
		}
		return $locations;
	}

	public function filter_nav_menu_widget( $instance, $widget, $args ) {
		if ( ! is_array( $instance ) || is_admin() || 'all' === $this->current_lang ) {
			return $instance;
		}
		if ( isset( $widget->id_base ) && 'nav_menu' === $widget->id_base && ! empty( $instance['nav_menu'] ) ) {
			$translated = $this->get_translated_nav_menu_term_id( (int) $instance['nav_menu'], $this->current_lang );
			if ( $translated > 0 ) {
				$instance['nav_menu'] = $translated;
			}
		}
		return $instance;
	}

	public function get_translated_nav_menu_term_id( int $term_id, string $target_lang ): int {
		global $wpdb;
		$tt_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'nav_menu' LIMIT 1",
				$term_id
			)
		);
		if ( $tt_id <= 0 ) {
			return $term_id;
		}
		$translated_tt_id = $this->db->get_translated_element_id( $tt_id, 'tax_nav_menu', $target_lang, true );
		if ( ! $translated_tt_id || $translated_tt_id === $tt_id ) {
			return $term_id;
		}
		$translated_term_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d LIMIT 1",
				$translated_tt_id
			)
		);
		return $translated_term_id > 0 ? $translated_term_id : $term_id;
	}

	/**
	 * Build the URL for the current page in a given target language.
	 */
	public function get_current_url_for_language( string $target_lang ): string {
		$home = trailingslashit( (string) get_option( 'home' ) );

		if ( is_front_page() ) {
			return ( $target_lang === $this->default_lang )
				? $home
				: trailingslashit( $this->add_lang_prefix( $home, $target_lang ) );
		}

		if ( is_singular() ) {
			$post_id   = get_queried_object_id();
			$post_type = get_post_type( $post_id );
			if ( $post_id > 0 && $post_type ) {
				$tr_id = $this->db->get_translated_element_id( $post_id, 'post_' . $post_type, $target_lang, false );
				if ( $tr_id && 'publish' === get_post_status( $tr_id ) ) {
					return (string) get_permalink( $tr_id );
				}
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_taxonomy_id, $term->taxonomy ) ) {
				$tr_tt = $this->db->get_translated_element_id( (int) $term->term_taxonomy_id, 'tax_' . $term->taxonomy, $target_lang, false );
				if ( $tr_tt ) {
					$tr_term = get_term_by( 'term_taxonomy_id', $tr_tt, $term->taxonomy );
					if ( $tr_term && ! is_wp_error( $tr_term ) ) {
						$link = get_term_link( $tr_term );
						if ( is_string( $link ) ) {
							return $link;
						}
					}
				}
			}
		}

		return ( $target_lang === $this->default_lang )
			? $home
			: trailingslashit( $this->add_lang_prefix( $home, $target_lang ) );
	}

	public function output_hreflang_tags(): void {
		$langs = $this->db->get_languages( true );
		if ( count( $langs ) <= 1 ) {
			return;
		}
		foreach ( $langs as $code => $lang_obj ) {
			$url      = $this->get_current_url_for_language( $code );
			$hreflang = ! empty( $lang_obj->hreflang ) ? $lang_obj->hreflang : $code;
			echo '<link rel="alternate" hreflang="' . esc_attr( $hreflang ) . '" href="' . esc_url( $url ) . '" />' . "\n";
		}
	}

	public function filter_yoast_canonical( $canonical ) {
		if ( ! is_string( $canonical ) || '' === $canonical ) {
			return $canonical;
		}
		if ( $this->current_lang !== $this->default_lang && 'all' !== $this->current_lang ) {
			return $this->add_lang_prefix( $canonical, $this->current_lang );
		}
		return $canonical;
	}

	public function filter_redirect_canonical( $redirect_url, $requested_url ) {
		if ( $this->url_rewritten && $this->current_lang !== $this->default_lang ) {
			if ( ! is_string( $redirect_url ) || '' === $redirect_url ) {
				return false;
			}
			$redirect_url = $this->add_lang_prefix( $redirect_url, $this->current_lang );

			// Compare against the ORIGINAL un-stripped request URI to prevent self-redirect loops!
			$orig_path = (string) parse_url( $this->original_request_uri, PHP_URL_PATH );
			$redir_path = (string) parse_url( $redirect_url, PHP_URL_PATH );
			$orig_qs   = (string) parse_url( $this->original_request_uri, PHP_URL_QUERY );
			$redir_qs  = (string) parse_url( $redirect_url, PHP_URL_QUERY );

			if ( $orig_path === $redir_path && $orig_qs === $redir_qs ) {
				return false;
			}
		}
		return $redirect_url;
	}

	public function on_insert_post( int $post_id, WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$el_type = 'post_' . $post->post_type;
		if ( $this->db->get_element_details( $post_id, $el_type ) ) {
			return;
		}
		$lang = ( 'all' === $this->current_lang ) ? $this->default_lang : $this->current_lang;
		if ( isset( $_POST['nwd_ml_lang'] ) && $this->db->is_active_language( sanitize_key( (string) $_POST['nwd_ml_lang'] ) ) ) {
			$lang = sanitize_key( (string) $_POST['nwd_ml_lang'] );
		}
		$trid        = isset( $_POST['nwd_ml_trid'] ) && (int) $_POST['nwd_ml_trid'] > 0 ? (int) $_POST['nwd_ml_trid'] : null;
		$source_lang = isset( $_POST['nwd_ml_source_lang'] ) ? sanitize_key( (string) $_POST['nwd_ml_source_lang'] ) : null;
		$this->db->set_element_language( $post_id, $el_type, $lang, $trid, $source_lang ?: null );
	}

	public function on_deleted_post( int $post_id ): void {
		$type = get_post_type( $post_id );
		if ( $type ) {
			$this->db->delete_element( $post_id, 'post_' . $type );
		}
	}
}
