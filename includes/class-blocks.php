<?php
/**
 * Prise en charge de l'éditeur de blocs (Gutenberg) pour le contenu des pop-ups.
 *
 * Deux formats de contenu coexistent :
 *
 * - format « classique » (jusqu'à 1.2.x) : titre, image, texte et bouton sont
 *   des champs de la méta-boîte, stockés en métadonnées ;
 * - format « blocs » (depuis 1.3.0) : tout le corps de la pop-up est le
 *   contenu du post (post_content), composé dans Gutenberg.
 *
 * Une pop-up classique est convertie en blocs à sa première ouverture dans
 * l'éditeur de blocs, jamais en masse : tant qu'on ne l'ouvre pas, son rendu
 * public reste strictement identique. Les anciens champs sont conservés en
 * base (retour arrière possible).
 *
 * @package FlibUp
 */

namespace FlibUp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conversion, rendu et intégration à l'éditeur de blocs.
 */
class Blocks {

	/**
	 * Méta interne : la pop-up est au format blocs.
	 */
	const FLAG_META = '_flibup_blocks';

	/**
	 * Action admin-post de réinitialisation depuis l'ancien format.
	 */
	const RESET_ACTION = 'flibup_reset_blocks';

	/**
	 * Clés du schéma qui relèvent de l'ancien format de contenu.
	 *
	 * Elles ne sont plus éditées (ni écrasées) pour une pop-up au format blocs.
	 *
	 * @return string[]
	 */
	public static function legacy_keys() {
		return array(
			'visible_title',
			'content',
			'button_text',
			'button_url',
			'button_target',
			'image_id',
			'image_url',
			'image_alt',
			'image_position',
			'image_width',
			'image_align',
			'image_radius',
			'image_link',
		);
	}

	/**
	 * Accroche les hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'use_block_editor_for_post_type', array( $this, 'filter_use_block_editor' ), 100, 2 );

		if ( is_admin() ) {
			add_action( 'current_screen', array( $this, 'register_block_styles' ) );
			add_action( 'load-post.php', array( $this, 'on_load_edit_screen' ) );
			add_action( 'load-post-new.php', array( $this, 'on_load_edit_screen' ) );
			add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_canvas_assets' ) );
			add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_sidebar' ) );
			add_action( 'admin_post_' . self::RESET_ACTION, array( $this, 'handle_reset' ) );
			add_action( 'admin_notices', array( $this, 'classic_notice' ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * État d'une pop-up.
	 * ------------------------------------------------------------------- */

	/**
	 * La pop-up est-elle au format blocs ?
	 *
	 * Vrai si elle a été convertie (ou créée dans l'éditeur de blocs), ou si
	 * son contenu de post est renseigné : les pop-ups classiques n'avaient pas
	 * d'éditeur principal, leur post_content est donc toujours vide.
	 *
	 * @param int $post_id ID de la pop-up.
	 * @return bool
	 */
	public static function is_block_popup( $post_id ) {
		$post_id = (int) $post_id;
		if ( '1' === (string) get_post_meta( $post_id, self::FLAG_META, true ) ) {
			return true;
		}
		return '' !== trim( (string) get_post_field( 'post_content', $post_id, 'raw' ) );
	}

	/**
	 * Marque une pop-up comme étant au format blocs.
	 *
	 * @param int $post_id ID.
	 * @return void
	 */
	public static function mark_block_popup( $post_id ) {
		update_post_meta( (int) $post_id, self::FLAG_META, '1' );
	}

	/**
	 * La pop-up possède-t-elle des données de l'ancien format ?
	 *
	 * @param Popup $popup Pop-up.
	 * @return bool
	 */
	public static function has_legacy_data( Popup $popup ) {
		return '' !== trim( (string) $popup->get( 'visible_title' ) )
			|| '' !== trim( (string) $popup->get( 'content' ) )
			|| null !== $popup->get_image()
			|| ( '' !== trim( (string) $popup->get( 'button_text' ) ) && '' !== trim( (string) $popup->get( 'button_url' ) ) );
	}

	/**
	 * L'éditeur de blocs est-il utilisé pour les pop-ups sur ce site ?
	 *
	 * @return bool
	 */
	public static function editor_enabled() {
		return function_exists( 'use_block_editor_for_post_type' )
			&& use_block_editor_for_post_type( FLIBUP_POST_TYPE );
	}

	/* ---------------------------------------------------------------------
	 * Conversion de l'ancien format.
	 * ------------------------------------------------------------------- */

	/**
	 * Convertit une pop-up classique en blocs (sans rien perdre).
	 *
	 * Le contenu est écrit directement en base : passer par wp_update_post()
	 * appliquerait kses selon l'utilisateur courant et pourrait altérer des
	 * shortcodes ou iframes saisis à l'époque par un administrateur.
	 *
	 * @param int $post_id ID de la pop-up.
	 * @return void
	 */
	public static function convert( $post_id ) {
		global $wpdb;

		$post_id = (int) $post_id;
		$markup  = self::build_markup( new Popup( $post_id ) );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->posts,
			array( 'post_content' => $markup ),
			array( 'ID' => $post_id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post_id );

		self::mark_block_popup( $post_id );
		flibup_clear_active_cache();
	}

	/**
	 * Construit le balisage Gutenberg équivalent au rendu de l'ancien format.
	 *
	 * Ordre identique à Frontend::render_popup() en 1.2.x :
	 * image (top / above_title), titre, image (below_title), texte,
	 * image (below_content), bouton.
	 *
	 * @param Popup $popup Pop-up.
	 * @return string Balisage de blocs sérialisé.
	 */
	public static function build_markup( Popup $popup ) {
		$parts     = array();
		$image     = $popup->get_image();
		$image_pos = (string) $popup->get( 'image_position' );
		if ( ! array_key_exists( $image_pos, flibup_image_positions() ) ) {
			$image_pos = 'above_title';
		}

		$image_block = $image ? self::image_block( $popup, $image, $image_pos ) : '';

		if ( $image_block && in_array( $image_pos, array( 'top', 'above_title' ), true ) ) {
			$parts[] = $image_block;
		}

		$title = trim( (string) $popup->get( 'visible_title' ) );
		if ( '' !== $title ) {
			$parts[] = self::heading_block( $title );
		}

		if ( $image_block && 'below_title' === $image_pos ) {
			$parts[] = $image_block;
		}

		$content = (string) $popup->get( 'content' );
		if ( '' !== trim( $content ) ) {
			$parts[] = self::freeform_block( $content );
		}

		if ( $image_block && 'below_content' === $image_pos ) {
			$parts[] = $image_block;
		}

		$button_text = trim( (string) $popup->get( 'button_text' ) );
		$button_url  = trim( (string) $popup->get( 'button_url' ) );
		if ( '' !== $button_text && '' !== $button_url ) {
			$parts[] = self::buttons_block(
				$button_text,
				$button_url,
				'_blank' === $popup->get( 'button_target' ),
				(string) $popup->get( 'text_align' )
			);
		}

		return implode( "\n\n", $parts );
	}

	/**
	 * Délimiteur ouvrant d'un bloc, avec ses attributs JSON.
	 *
	 * @param string $name  Nom du bloc sans espace de noms « core/ ».
	 * @param array  $attrs Attributs.
	 * @return string
	 */
	private static function open_comment( $name, array $attrs = array() ) {
		$json = empty( $attrs ) ? '' : ' ' . serialize_block_attributes( $attrs );
		return '<!-- wp:' . $name . $json . ' -->';
	}

	/**
	 * Bloc Titre (h2), avec la classe historique flibup-title.
	 *
	 * @param string $title Titre.
	 * @return string
	 */
	private static function heading_block( $title ) {
		return self::open_comment( 'heading', array( 'className' => 'flibup-title' ) ) . "\n"
			. '<h2 class="wp-block-heading flibup-title">' . esc_html( $title ) . '</h2>' . "\n"
			. '<!-- /wp:heading -->';
	}

	/**
	 * Bloc Classique contenant l'ancien texte.
	 *
	 * Les paragraphes étaient ajoutés au rendu (wpautop) : on les écrit ici pour
	 * que le bloc s'affiche à l'identique, dans l'éditeur comme sur le site.
	 *
	 * @param string $content Ancien contenu.
	 * @return string
	 */
	private static function freeform_block( $content ) {
		$html = shortcode_unautop( wpautop( $content ) );
		return '<!-- wp:freeform -->' . "\n" . trim( $html ) . "\n" . '<!-- /wp:freeform -->';
	}

	/**
	 * Bloc Image reprenant média, alt, lien, largeur, arrondi et alignement.
	 *
	 * @param Popup  $popup Pop-up.
	 * @param array  $image Données de Popup::get_image().
	 * @param string $pos   Emplacement d'origine.
	 * @return string
	 */
	private static function image_block( Popup $popup, array $image, $pos ) {
		$attachment_id = (int) $popup->get( 'image_id' );
		$is_media      = $attachment_id > 0 && wp_attachment_is_image( $attachment_id );
		$link          = trim( (string) $popup->get( 'image_link' ) );
		$width         = trim( (string) $popup->get( 'image_width' ) );
		$radius        = trim( (string) $popup->get( 'image_radius' ) );
		$align         = (string) $popup->get( 'image_align' );

		if ( 'top' === $pos ) {
			// En-tête pleine largeur : la largeur et l'arrondi propres à l'image
			// n'avaient pas d'effet (voir .flibup-media-top dans public.css).
			$width  = '';
			$radius = '';
		}
		if ( 'auto' === $width ) {
			$width = '';
		}
		if ( in_array( $radius, array( '0', '0px', '0%', '0em', '0rem' ), true ) ) {
			$radius = '';
		}
		if ( ! in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$align = 'center';
		}

		$custom_class = 'flibup-media flibup-media-' . $pos . ' flibup-media-align-' . $align;

		// Attributs, dans l'ordre de déclaration du bloc core/image.
		$attrs = array();
		if ( $is_media ) {
			$attrs['id'] = $attachment_id;
		}
		if ( '' !== $width ) {
			$attrs['width'] = $width;
		}
		if ( $is_media ) {
			$attrs['sizeSlug'] = 'large';
		}
		if ( '' !== $link ) {
			$attrs['linkDestination'] = 'custom';
		}
		if ( '' !== $radius ) {
			$attrs['style'] = array( 'border' => array( 'radius' => $radius ) );
		}
		$attrs['className'] = $custom_class;

		$figure_classes = array( 'wp-block-image' );
		if ( $is_media ) {
			$figure_classes[] = 'size-large';
		}
		if ( '' !== $width ) {
			$figure_classes[] = 'is-resized';
		}
		if ( '' !== $radius ) {
			$figure_classes[] = 'has-custom-border';
		}
		$figure_classes[] = $custom_class;

		$img_styles = array();
		if ( '' !== $radius ) {
			$img_styles[] = 'border-radius:' . $radius;
		}
		if ( '' !== $width ) {
			$img_styles[] = 'width:' . $width;
		}

		$img = '<img src="' . esc_url( $image['src'] ) . '" alt="' . esc_attr( $image['alt'] ) . '"'
			. ( $is_media ? ' class="wp-image-' . $attachment_id . '"' : '' )
			. ( $img_styles ? ' style="' . esc_attr( implode( ';', $img_styles ) ) . '"' : '' )
			. '/>';

		if ( '' !== $link ) {
			$img = '<a href="' . esc_url( $link ) . '">' . $img . '</a>';
		}

		return self::open_comment( 'image', $attrs ) . "\n"
			. '<figure class="' . esc_attr( implode( ' ', $figure_classes ) ) . '">' . $img . '</figure>' . "\n"
			. '<!-- /wp:image -->';
	}

	/**
	 * Groupe de boutons contenant le bouton d'action, au style « Flib'Up ».
	 *
	 * @param string $text       Texte.
	 * @param string $url        URL.
	 * @param bool   $new_tab    Ouverture dans un nouvel onglet.
	 * @param string $text_align Alignement du texte de la pop-up (left/center/right).
	 * @return string
	 */
	private static function buttons_block( $text, $url, $new_tab, $text_align ) {
		$group_attrs = array( 'className' => 'flibup-actions' );
		if ( in_array( $text_align, array( 'center', 'right' ), true ) ) {
			$group_attrs['layout'] = array(
				'type'           => 'flex',
				'justifyContent' => $text_align,
			);
		}

		$link = '<a class="wp-block-button__link wp-element-button" href="' . esc_url( $url ) . '"'
			. ( $new_tab ? ' target="_blank" rel="noreferrer noopener"' : '' )
			. '>' . esc_html( $text ) . '</a>';

		return self::open_comment( 'buttons', $group_attrs ) . "\n"
			. '<div class="wp-block-buttons flibup-actions">'
			. self::open_comment( 'button', array( 'className' => 'is-style-flibup' ) ) . "\n"
			. '<div class="wp-block-button is-style-flibup">' . $link . '</div>' . "\n"
			. '<!-- /wp:button --></div>' . "\n"
			. '<!-- /wp:buttons -->';
	}

	/* ---------------------------------------------------------------------
	 * Intégration à l'administration.
	 * ------------------------------------------------------------------- */

	/**
	 * Style de bloc « Flib'Up » pour le bouton (couleurs de l'onglet Affichage).
	 *
	 * Proposé uniquement dans l'éditeur des pop-ups : ailleurs sur le site, les
	 * variables CSS de la pop-up n'existent pas. Le rendu public n'a pas besoin
	 * de l'enregistrement (la classe is-style-flibup est dans le balisage).
	 *
	 * @param \WP_Screen $screen Écran courant.
	 * @return void
	 */
	public function register_block_styles( $screen ) {
		if ( ! $screen || FLIBUP_POST_TYPE !== $screen->post_type ) {
			return;
		}
		if ( function_exists( 'register_block_style' ) ) {
			register_block_style(
				'core/button',
				array(
					'name'  => 'flibup',
					'label' => __( "Flib'Up (couleurs de la pop-up)", 'flib-up' ),
				)
			);
		}
	}

	/**
	 * Réglage global : forcer l'éditeur classique pour les pop-ups.
	 *
	 * Priorité tardive, et seulement dans le sens « désactiver » : un réglage
	 * Divi ou l'extension Classic Editor restent respectés.
	 *
	 * @param bool   $use       Utiliser l'éditeur de blocs.
	 * @param string $post_type Type de contenu.
	 * @return bool
	 */
	public function filter_use_block_editor( $use, $post_type ) {
		if ( FLIBUP_POST_TYPE === $post_type && 'classic' === Settings::get( 'editor_mode' ) ) {
			return false;
		}
		return $use;
	}

	/**
	 * Écran d'édition d'une pop-up : conversion ou retour au mode classique.
	 *
	 * @return void
	 */
	public function on_load_edit_screen() {
		global $pagenow;

		if ( 'post-new.php' === $pagenow ) {
			$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( FLIBUP_POST_TYPE === $post_type && ! self::editor_enabled() ) {
				// Nouvelle pop-up en mode classique : interface 1.2.x à l'identique.
				remove_post_type_support( FLIBUP_POST_TYPE, 'editor' );
			}
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id && isset( $_POST['post_ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post_id = absint( $_POST['post_ID'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || FLIBUP_POST_TYPE !== $post->post_type ) {
			return;
		}

		$is_block_popup = self::is_block_popup( $post->ID );

		if ( self::editor_enabled() && use_block_editor_for_post( $post ) ) {
			if ( ! $is_block_popup && current_user_can( 'edit_post', $post->ID ) ) {
				self::convert( $post->ID );
			}
			return;
		}

		// Mode classique : une pop-up non convertie garde son interface d'origine.
		if ( ! $is_block_popup ) {
			remove_post_type_support( FLIBUP_POST_TYPE, 'editor' );
		}
	}

	/**
	 * Avertissement : pop-up au format blocs ouverte dans l'éditeur classique.
	 *
	 * @return void
	 */
	public function classic_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || FLIBUP_POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id || ! self::is_block_popup( $post_id ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>'
			. esc_html__( "Cette pop-up a été composée avec l'éditeur de blocs, qui est désactivé sur ce site. Son contenu reste affiché correctement, mais il est préférable de le modifier avec l'éditeur de blocs.", 'flib-up' )
			. '</p></div>';
	}

	/**
	 * URL de réinitialisation du contenu depuis l'ancien format.
	 *
	 * @param int $post_id ID.
	 * @return string
	 */
	public static function reset_url( $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::RESET_ACTION,
					'post'   => (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::RESET_ACTION . '_' . (int) $post_id
		);
	}

	/**
	 * Réinitialise le contenu blocs depuis les anciens champs, toujours en base.
	 *
	 * @return void
	 */
	public function handle_reset() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::RESET_ACTION . '_' . $post_id );

		if ( ! $post_id || get_post_type( $post_id ) !== FLIBUP_POST_TYPE || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'flib-up' ) );
		}

		self::convert( $post_id );

		wp_safe_redirect( get_edit_post_link( $post_id, 'url' ) );
		exit;
	}

	/**
	 * Panneau « Réglages Flib'Up » dans la barre latérale de l'éditeur.
	 *
	 * Il accueille le formulaire de la méta-boîte (voir editor-sidebar.js).
	 *
	 * @return void
	 */
	public function enqueue_editor_sidebar() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || FLIBUP_POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'flibup-editor-sidebar',
			FLIBUP_URL . 'assets/js/editor-sidebar.js',
			array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-dom-ready', 'wp-i18n', 'wp-edit-post', 'wp-editor' ),
			FLIBUP_VERSION,
			true
		);
		wp_set_script_translations( 'flibup-editor-sidebar', 'flib-up', FLIBUP_DIR . 'languages' );
	}

	/**
	 * Styles de la zone d'édition : aperçu proche de la pop-up réelle.
	 *
	 * Chargés dans l'iframe de l'éditeur (enqueue_block_assets), uniquement
	 * lors de l'édition d'une pop-up.
	 *
	 * @return void
	 */
	public function enqueue_editor_canvas_assets() {
		if ( ! is_admin() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || FLIBUP_POST_TYPE !== $screen->post_type ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$popup   = new Popup( $post_id );

		$vars = '';
		foreach ( $popup->css_vars() as $prop => $val ) {
			$vars .= $prop . ':' . $val . ';';
		}

		wp_enqueue_style(
			'flibup-public',
			FLIBUP_URL . 'assets/css/public.css',
			array(),
			FLIBUP_VERSION
		);
		wp_enqueue_style(
			'flibup-editor-canvas',
			FLIBUP_URL . 'assets/css/editor-canvas.css',
			array( 'flibup-public' ),
			FLIBUP_VERSION
		);
		// Valeurs déjà sanitisées à l'enregistrement (cf. Admin::sanitize_fields()).
		wp_add_inline_style( 'flibup-editor-canvas', '.editor-styles-wrapper{' . $vars . '}' );
	}
}
