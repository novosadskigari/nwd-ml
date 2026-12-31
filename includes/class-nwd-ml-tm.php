<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translation Management Module (replaces WPML Translation Management):
 * - Editor metabox showing language & linked translations with one-click "+ Add Translation"
 * - Admin list table language column & top language filter links
 * - One-click duplicate/create linked draft preserving template, parent translation, and featured image
 */
class NWD_ML_TM {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post', array( $this, 'save_metabox' ), 10, 2 );
		add_action( 'admin_post_nwd_ml_create_translation', array( $this, 'handle_create_translation' ) );

		// Admin list columns & filter bar for posts and pages.
		foreach ( $this->router->get_translatable_post_types() as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", array( $this, 'add_lang_column' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( $this, 'render_lang_column' ), 10, 2 );
			add_filter( "views_edit-{$pt}", array( $this, 'add_lang_filter_views' ) );
		}
	}

	public function register_metabox(): void {
		foreach ( $this->router->get_translatable_post_types() as $pt ) {
			add_meta_box(
				'nwd_ml_translations_box',
				__( 'NWD ML Language & Translations', 'nwd-ml' ),
				array( $this, 'render_metabox' ),
				$pt,
				'side',
				'high'
			);
		}
	}

	public function render_metabox( WP_Post $post ): void {
		wp_nonce_field( 'nwd_ml_metabox_save', 'nwd_ml_metabox_nonce' );
		$el_type      = 'post_' . $post->post_type;
		$details      = $this->db->get_element_details( (int) $post->ID, $el_type );
		$langs        = $this->db->get_languages( true );
		$current_lang = $details ? (string) $details->language_code : $this->router->get_default_language();
		$trid         = $details ? (int) $details->trid : 0;
		$translations = $trid > 0 ? $this->db->get_translations_by_trid( $trid, $el_type ) : array();
		?>
		<p>
			<label for="nwd_ml_post_lang"><strong><?php esc_html_e( 'Language:', 'nwd-ml' ); ?></strong></label><br/>
			<select name="nwd_ml_post_lang" id="nwd_ml_post_lang" style="width:100%;margin-top:4px;">
				<?php foreach ( $langs as $code => $lang_obj ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $current_lang, $code ); ?>>
						<?php echo esc_html( $lang_obj->english_name . ' (' . $code . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php if ( $post->ID > 0 && 'auto-draft' !== $post->post_status ) : ?>
			<hr/>
			<p><strong><?php esc_html_e( 'Translations:', 'nwd-ml' ); ?></strong></p>
			<ul style="margin:0;padding:0;list-style:none;">
				<?php foreach ( $langs as $code => $lang_obj ) : ?>
					<?php if ( $code === $current_lang ) { continue; } ?>
					<li style="margin-bottom:6px;display:flex;justify-content:space-between;align-items:center;">
						<span><?php echo esc_html( $lang_obj->english_name . ' (' . $code . ')' ); ?></span>
						<?php if ( isset( $translations[ $code ] ) ) : ?>
							<?php $tid = (int) $translations[ $code ]->element_id; ?>
							<a class="button button-small" href="<?php echo esc_url( get_edit_post_link( $tid ) ); ?>">
								<?php esc_html_e( 'Edit', 'nwd-ml' ); ?> (#<?php echo (int) $tid; ?>)
							</a>
						<?php else : ?>
							<?php
							$create_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=nwd_ml_create_translation&source_id=' . (int) $post->ID . '&target_lang=' . rawurlencode( $code ) ),
								'nwd_ml_create_tr_' . (int) $post->ID
							);
							?>
							<a class="button button-small button-primary" href="<?php echo esc_url( $create_url ); ?>">
								+ <?php esc_html_e( 'Create', 'nwd-ml' ); ?>
							</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	public function save_metabox( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['nwd_ml_metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nwd_ml_metabox_nonce'] ) ), 'nwd_ml_metabox_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['nwd_ml_post_lang'] ) ) {
			$lang = sanitize_key( (string) wp_unslash( $_POST['nwd_ml_post_lang'] ) );
			if ( $this->db->is_active_language( $lang ) ) {
				$el_type = 'post_' . $post->post_type;
				$details = $this->db->get_element_details( $post_id, $el_type );
				$trid    = $details ? (int) $details->trid : null;
				$this->db->set_element_language( $post_id, $el_type, $lang, $trid );
			}
		}
	}

	public function handle_create_translation(): void {
		$source_id   = isset( $_GET['source_id'] ) ? (int) $_GET['source_id'] : 0;
		$target_lang = isset( $_GET['target_lang'] ) ? sanitize_key( (string) $_GET['target_lang'] ) : '';

		if ( $source_id <= 0 || ! $this->db->is_active_language( $target_lang ) ) {
			wp_die( 'Invalid translation request.' );
		}
		check_admin_referer( 'nwd_ml_create_tr_' . $source_id );
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			wp_die( 'Permission denied.' );
		}

		$source = get_post( $source_id );
		if ( ! $source ) {
			wp_die( 'Source post not found.' );
		}

		$el_type = 'post_' . $source->post_type;
		$details = $this->db->get_element_details( $source_id, $el_type );
		$trid    = $details ? (int) $details->trid : $this->db->set_element_language( $source_id, $el_type, $this->router->get_default_language() );
		$src_lng = $details ? (string) $details->language_code : $this->router->get_default_language();

		// Translate parent page ID if applicable.
		$translated_parent = 0;
		if ( $source->post_parent > 0 ) {
			$tp = $this->db->get_translated_element_id( (int) $source->post_parent, $el_type, $target_lang, false );
			if ( $tp ) {
				$translated_parent = (int) $tp;
			}
		}

		$new_id = wp_insert_post(
			array(
				'post_title'   => $source->post_title . ' (' . strtoupper( $target_lang ) . ')',
				'post_content' => $source->post_content,
				'post_excerpt' => $source->post_excerpt,
				'post_status'  => 'draft',
				'post_type'    => $source->post_type,
				'post_parent'  => $translated_parent,
				'menu_order'   => $source->menu_order,
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}

		// Copy page template and featured image.
		$tpl = get_post_meta( $source_id, '_wp_page_template', true );
		if ( $tpl ) {
			update_post_meta( $new_id, '_wp_page_template', $tpl );
		}
		$thumb = get_post_thumbnail_id( $source_id );
		if ( $thumb ) {
			set_post_thumbnail( $new_id, $thumb );
		}

		$this->db->set_element_language( (int) $new_id, $el_type, $target_lang, $trid, $src_lng );

		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $new_id ) );
		exit;
	}

	public function add_lang_column( array $columns ): array {
		$new = array();
		foreach ( $columns as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['nwd_ml_lang'] = __( 'Language', 'nwd-ml' );
			}
		}
		return $new;
	}

	public function render_lang_column( string $column, int $post_id ): void {
		if ( 'nwd_ml_lang' !== $column ) {
			return;
		}
		$pt      = get_post_type( $post_id );
		$details = $this->db->get_element_details( $post_id, 'post_' . $pt );
		$langs   = $this->db->get_languages( true );
		if ( ! $details ) {
			echo '<span>—</span>';
			return;
		}
		$code = (string) $details->language_code;
		echo '<strong>' . esc_html( strtoupper( $code ) ) . '</strong>';
		$trs = $this->db->get_translations_by_trid( (int) $details->trid, 'post_' . $pt );
		foreach ( $langs as $lc => $lo ) {
			if ( $lc === $code ) {
				continue;
			}
			if ( isset( $trs[ $lc ] ) ) {
				echo ' | <a href="' . esc_url( get_edit_post_link( (int) $trs[ $lc ]->element_id ) ) . '">' . esc_html( strtoupper( $lc ) ) . ' ✓</a>';
			} else {
				$create_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=nwd_ml_create_translation&source_id=' . $post_id . '&target_lang=' . rawurlencode( $lc ) ),
					'nwd_ml_create_tr_' . $post_id
				);
				echo ' | <a href="' . esc_url( $create_url ) . '">+' . esc_html( strtoupper( $lc ) ) . '</a>';
			}
		}
	}

	public function add_lang_filter_views( array $views ): array {
		global $wpdb;
		$screen = get_current_screen();
		$pt     = $screen && ! empty( $screen->post_type ) ? $screen->post_type : 'post';
		$langs  = $this->db->get_languages( true );
		$cur    = $this->router->get_current_language();
		$base   = admin_url( 'edit.php?post_type=' . $pt );

		$views['nwd_ml_all'] = sprintf(
			'<a href="%s" class="%s">%s</a>',
			esc_url( add_query_arg( 'lang', 'all', $base ) ),
			'all' === $cur ? 'current' : '',
			esc_html__( 'All Languages', 'nwd-ml' )
		);

		foreach ( $langs as $code => $lang_obj ) {
			$cnt = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->db->t_translations} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.element_id WHERE tr.element_type = %s AND tr.language_code = %s AND p.post_status NOT IN ('trash','auto-draft')",
					'post_' . $pt,
					$code
				)
			);
			$views[ 'nwd_ml_' . $code ] = sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'lang', $code, $base ) ),
				$code === $cur ? 'current' : '',
				esc_html( $lang_obj->english_name ),
				$cnt
			);
		}
		return $views;
	}
}
