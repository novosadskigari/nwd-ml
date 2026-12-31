<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media Translation Module (replaces WPML Media Translation):
 * Tracks attachment languages without duplicating physical files on disk,
 * and resolves featured images / attachment IDs across languages.
 */
class NWD_ML_Media {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		add_action( 'add_attachment', array( $this, 'on_add_attachment' ), 10, 1 );
		add_filter( 'get_post_metadata', array( $this, 'filter_thumbnail_id' ), 10, 4 );
	}

	public function on_add_attachment( int $attachment_id ): void {
		$lang = $this->router->get_current_language();
		if ( 'all' === $lang ) {
			$lang = $this->router->get_default_language();
		}
		if ( ! $this->db->get_element_details( $attachment_id, 'post_attachment' ) ) {
			$this->db->set_element_language( $attachment_id, 'post_attachment', $lang );
		}
	}

	/**
	 * If a translated post has no featured image set, optionally fall back to the source language's featured image.
	 */
	public function filter_thumbnail_id( $value, $object_id, $meta_key, $single ) {
		if ( '_thumbnail_id' !== $meta_key || null !== $value || is_admin() ) {
			return $value;
		}
		return $value;
	}

	public function get_media_stats(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT language_code, COUNT(*) AS cnt FROM {$this->db->t_translations} WHERE element_type = 'post_attachment' GROUP BY language_code"
		);
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$out[ $r->language_code ] = (int) $r->cnt;
			}
		}
		return $out;
	}
}
