<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight, indexed database layer with per-request in-memory caching.
 * Replaces 22 legacy WPML tables with 3 clean tables and zero frontend writes.
 */
class NWD_ML_DB {

	/** @var string */
	public $t_languages;

	/** @var string */
	public $t_translations;

	/** @var string */
	public $t_strings;

	/** @var array<string, mixed>|null */
	private $languages_cache = null;

	/** @var array<string, array<int, object>> */
	private $element_cache = array();

	/** @var array<int, array<string, object>> */
	private $trid_cache = array();

	/** @var array<string, array<string, string>> */
	private $strings_cache = array();

	public function __construct() {
		global $wpdb;
		$this->t_languages    = $wpdb->prefix . 'nwd_ml_languages';
		$this->t_translations = $wpdb->prefix . 'nwd_ml_translations';
		$this->t_strings      = $wpdb->prefix . 'nwd_ml_strings';
	}

	public function install_tables(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$sql_langs = "CREATE TABLE IF NOT EXISTS {$this->t_languages} (
			code VARCHAR(10) NOT NULL,
			english_name VARCHAR(128) NOT NULL DEFAULT '',
			native_name VARCHAR(128) NOT NULL DEFAULT '',
			locale VARCHAR(35) NOT NULL DEFAULT '',
			hreflang VARCHAR(35) NOT NULL DEFAULT '',
			flag VARCHAR(64) NOT NULL DEFAULT '',
			is_default TINYINT(1) NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (code),
			KEY idx_active_sort (is_active, sort_order)
		) {$charset};";

		$sql_trans = "CREATE TABLE IF NOT EXISTS {$this->t_translations} (
			translation_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			element_type VARCHAR(60) NOT NULL DEFAULT 'post_page',
			element_id BIGINT(20) UNSIGNED NOT NULL,
			trid BIGINT(20) UNSIGNED NOT NULL,
			language_code VARCHAR(10) NOT NULL,
			source_language_code VARCHAR(10) DEFAULT NULL,
			PRIMARY KEY (translation_id),
			UNIQUE KEY uniq_el (element_type, element_id),
			KEY idx_element_id (element_id),
			KEY idx_trid_lang (trid, language_code),
			KEY idx_type_lang (element_type, language_code)
		) {$charset};";

		$sql_strings = "CREATE TABLE IF NOT EXISTS {$this->t_strings} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			context VARCHAR(160) NOT NULL DEFAULT 'default',
			name VARCHAR(255) NOT NULL DEFAULT '',
			orig_lang VARCHAR(10) NOT NULL DEFAULT 'en',
			orig_value LONGTEXT NOT NULL,
			lang VARCHAR(10) NOT NULL,
			translated_value LONGTEXT NOT NULL,
			status TINYINT(4) NOT NULL DEFAULT 10,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_ctx_name_lang (context(100), name(100), lang),
			KEY idx_lang (lang)
		) {$charset};";

		$wpdb->query( $sql_langs );
		$wpdb->query( $sql_trans );
		$wpdb->query( $sql_strings );

		update_option( 'nwd_ml_db_version', NWD_ML_VERSION, true );
	}

	public function seed_default_languages(): void {
		global $wpdb;
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->t_languages}" );
		if ( $count > 0 ) {
			return;
		}
		$wpdb->insert(
			$this->t_languages,
			array(
				'code'         => 'en',
				'english_name' => 'English',
				'native_name'  => 'English',
				'locale'       => 'en_US',
				'hreflang'     => 'en',
				'flag'         => 'en.png',
				'is_default'   => 1,
				'is_active'    => 1,
				'sort_order'   => 1,
			)
		);
		$this->flush_cache();
	}

	public function flush_cache(): void {
		$this->languages_cache = null;
		$this->element_cache   = array();
		$this->trid_cache      = array();
		$this->strings_cache   = array();
	}

	/**
	 * @return array<string, object> Keyed by language code.
	 */
	public function get_languages( bool $only_active = true ): array {
		global $wpdb;
		if ( null === $this->languages_cache ) {
			$this->languages_cache = array();
			$exists                = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->t_languages ) );
			if ( $exists ) {
				$rows = $wpdb->get_results( "SELECT * FROM {$this->t_languages} ORDER BY is_default DESC, sort_order ASC, code ASC" );
				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						$this->languages_cache[ $row->code ] = $row;
					}
				}
			}
		}
		if ( ! $only_active ) {
			return $this->languages_cache;
		}
		return array_filter(
			$this->languages_cache,
			static function ( $lang ) {
				return ! empty( $lang->is_active );
			}
		);
	}

	public function get_default_language(): string {
		$langs = $this->get_languages( true );
		foreach ( $langs as $code => $lang ) {
			if ( ! empty( $lang->is_default ) ) {
				return $code;
			}
		}
		$first = array_key_first( $langs );
		return $first ? (string) $first : 'en';
	}

	public function is_active_language( string $code ): bool {
		$langs = $this->get_languages( true );
		return isset( $langs[ $code ] );
	}

	public function get_element_details( int $element_id, string $element_type = 'post_page' ): ?object {
		global $wpdb;
		if ( $element_id <= 0 ) {
			return null;
		}
		if ( isset( $this->element_cache[ $element_type ][ $element_id ] ) ) {
			return $this->element_cache[ $element_type ][ $element_id ];
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->t_translations} WHERE element_type = %s AND element_id = %d LIMIT 1",
				$element_type,
				$element_id
			)
		);
		$this->element_cache[ $element_type ][ $element_id ] = $row ?: null;
		return $this->element_cache[ $element_type ][ $element_id ];
	}

	public function get_element_language( int $element_id, string $element_type = 'post_page' ): ?string {
		$details = $this->get_element_details( $element_id, $element_type );
		return $details ? (string) $details->language_code : null;
	}

	/**
	 * @return array<string, object> Keyed by language_code.
	 */
	public function get_translations_by_trid( int $trid, string $element_type = '' ): array {
		global $wpdb;
		if ( $trid <= 0 ) {
			return array();
		}
		$cache_key = $trid . ':' . $element_type;
		if ( isset( $this->trid_cache[ $cache_key ] ) ) {
			return $this->trid_cache[ $cache_key ];
		}
		if ( '' !== $element_type ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->t_translations} WHERE trid = %d AND element_type = %s",
					$trid,
					$element_type
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->t_translations} WHERE trid = %d",
					$trid
				)
			);
		}
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[ $row->language_code ]                             = $row;
				$this->element_cache[ $row->element_type ][ (int) $row->element_id ] = $row;
			}
		}
		$this->trid_cache[ $cache_key ] = $out;
		return $out;
	}

	public function get_translated_element_id( int $element_id, string $element_type, string $target_lang, bool $return_original_if_missing = false ): ?int {
		if ( $element_id <= 0 ) {
			return null;
		}
		$details = $this->get_element_details( $element_id, $element_type );
		if ( ! $details ) {
			return $return_original_if_missing ? $element_id : null;
		}
		if ( $details->language_code === $target_lang ) {
			return $element_id;
		}
		$translations = $this->get_translations_by_trid( (int) $details->trid, $element_type );
		if ( isset( $translations[ $target_lang ] ) ) {
			return (int) $translations[ $target_lang ]->element_id;
		}
		return $return_original_if_missing ? $element_id : null;
	}

	public function get_next_trid(): int {
		global $wpdb;
		$max = (int) $wpdb->get_var( "SELECT MAX(trid) FROM {$this->t_translations}" );
		return $max + 1;
	}

	public function set_element_language( int $element_id, string $element_type, string $lang, ?int $trid = null, ?string $source_lang = null ): int {
		global $wpdb;
		$existing = $this->get_element_details( $element_id, $element_type );
		if ( null === $trid ) {
			$trid = $existing ? (int) $existing->trid : $this->get_next_trid();
		}
		if ( $existing ) {
			$wpdb->update(
				$this->t_translations,
				array(
					'trid'                 => $trid,
					'language_code'        => $lang,
					'source_language_code' => $source_lang,
				),
				array( 'translation_id' => (int) $existing->translation_id ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$this->t_translations,
				array(
					'element_type'         => $element_type,
					'element_id'           => $element_id,
					'trid'                 => $trid,
					'language_code'        => $lang,
					'source_language_code' => $source_lang,
				),
				array( '%s', '%d', '%d', '%s', '%s' )
			);
		}
		$this->flush_cache();
		return $trid;
	}

	public function delete_element( int $element_id, string $element_type ): void {
		global $wpdb;
		$wpdb->delete(
			$this->t_translations,
			array(
				'element_type' => $element_type,
				'element_id'   => $element_id,
			),
			array( '%s', '%d' )
		);
		$this->flush_cache();
	}

	/**
	 * Load all string translations for a given language into memory once per request.
	 *
	 * @return array<string, string>
	 */
	public function get_strings_for_lang( string $lang ): array {
		global $wpdb;
		if ( isset( $this->strings_cache[ $lang ] ) ) {
			return $this->strings_cache[ $lang ];
		}
		$this->strings_cache[ $lang ] = array();
		$rows                         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT context, name, orig_value, translated_value FROM {$this->t_strings} WHERE lang = %s",
				$lang
			)
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key1                                     = $row->context . '::' . $row->name;
				$this->strings_cache[ $lang ][ $key1 ]    = $row->translated_value;
				$key2                                     = 'val::' . md5( $row->orig_value );
				$this->strings_cache[ $lang ][ $key2 ]    = $row->translated_value;
			}
		}
		return $this->strings_cache[ $lang ];
	}

	public function save_string( string $context, string $name, string $orig_lang, string $orig_value, string $lang, string $translated_value, int $status = 10 ): int {
		global $wpdb;
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$this->t_strings} WHERE context = %s AND name = %s AND lang = %s LIMIT 1",
				$context,
				$name,
				$lang
			)
		);
		if ( $existing_id > 0 ) {
			$wpdb->update(
				$this->t_strings,
				array(
					'orig_lang'        => $orig_lang,
					'orig_value'       => $orig_value,
					'translated_value' => $translated_value,
					'status'           => $status,
					'updated_at'       => current_time( 'mysql' ),
				),
				array( 'id' => $existing_id )
			);
			$this->strings_cache = array();
			return $existing_id;
		}
		$wpdb->insert(
			$this->t_strings,
			array(
				'context'          => $context,
				'name'             => $name,
				'orig_lang'        => $orig_lang,
				'orig_value'       => $orig_value,
				'lang'             => $lang,
				'translated_value' => $translated_value,
				'status'           => $status,
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		$this->strings_cache = array();
		return (int) $wpdb->insert_id;
	}
}
