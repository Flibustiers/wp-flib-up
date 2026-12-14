/**
 * Flib'Up — panneau de réglages dans la barre latérale de l'éditeur de blocs.
 *
 * Le formulaire de réglages reste celui de la méta-boîte (rendu en PHP par
 * Meta_Boxes) : il est déplacé tel quel dans un panneau latéral officiel
 * (PluginSidebar). Ses champs restent rattachés au formulaire de la
 * méta-boîte grâce à l'attribut HTML « form » : l'enregistrement de Gutenberg
 * (« Mettre à jour ») les envoie donc exactement comme avant.
 *
 * Quand le panneau est fermé, le formulaire retourne dans la méta-boîte
 * (masquée). Si l'API des extensions de l'éditeur est absente, rien n'est
 * modifié : la méta-boîte reste affichée sous l'éditeur.
 *
 * Sans compilation : wp.element.createElement plutôt que JSX.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n ? wp.i18n.__ : function ( s ) {
		return s;
	};

	// Emplacements officiels (wp.editor depuis WP 6.6, wp.editPost avant).
	var PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || ( wp.editPost && wp.editPost.PluginSidebar );
	var PluginSidebarMoreMenuItem = ( wp.editor && wp.editor.PluginSidebarMoreMenuItem ) || ( wp.editPost && wp.editPost.PluginSidebarMoreMenuItem );

	if ( ! PluginSidebar ) {
		return;
	}

	var PLUGIN = 'flibup-settings';
	var SIDEBAR = 'flibup-sidebar';
	var FORM_ID = 'flibup-metabox-form';
	var FIELDS = 'input, select, textarea, button';

	var settings = null; // Bloc .flibup-admin.
	var home = null; // Son emplacement d'origine dans la méta-boîte.
	var observer = null;

	/**
	 * Repère le formulaire de réglages et le rattache au formulaire de la
	 * méta-boîte, une fois pour toutes.
	 *
	 * @return {boolean} Vrai si le formulaire est prêt.
	 */
	function capture() {
		if ( settings && document.contains( settings ) ) {
			return true;
		}

		settings = document.querySelector( '#flibup_config .flibup-admin' );
		if ( ! settings ) {
			return false;
		}
		home = settings.parentNode;

		var form = settings.closest( 'form' );
		if ( ! form ) {
			return false;
		}
		if ( ! form.id ) {
			form.id = FORM_ID;
		}
		var formId = form.id;

		function bind( root ) {
			if ( root.matches && root.matches( FIELDS ) ) {
				root.setAttribute( 'form', formId );
			}
			if ( root.querySelectorAll ) {
				root.querySelectorAll( FIELDS ).forEach( function ( field ) {
					field.setAttribute( 'form', formId );
				} );
			}
		}

		bind( settings );

		// Champs ajoutés plus tard (pages ciblées, sélecteurs de couleur…).
		observer = new window.MutationObserver( function ( mutations ) {
			mutations.forEach( function ( m ) {
				m.addedNodes.forEach( function ( node ) {
					if ( 1 === node.nodeType ) {
						bind( node );
					}
				} );
			} );
		} );
		observer.observe( settings, { childList: true, subtree: true } );

		document.body.classList.add( 'flibup-has-sidebar' );
		return true;
	}

	/**
	 * Contenu du panneau : accueille le formulaire le temps de l'affichage.
	 */
	function SidebarContent() {
		var ref = useRef( null );

		useEffect( function () {
			var timer = null;
			var tries = 0;

			function mount() {
				if ( capture() && ref.current ) {
					ref.current.appendChild( settings );
					return;
				}
				if ( tries++ < 40 ) {
					timer = window.setTimeout( mount, 100 );
				}
			}
			mount();

			return function () {
				window.clearTimeout( timer );
				// Retour dans la méta-boîte : le formulaire reste dans la page.
				if ( settings && home && document.contains( home ) ) {
					home.appendChild( settings );
				}
			};
		}, [] );

		return el( 'div', { className: 'flibup-sidebar', ref: ref } );
	}

	wp.plugins.registerPlugin( PLUGIN, {
		icon: 'external',
		render: function () {
			return el(
				wp.element.Fragment,
				null,
				PluginSidebarMoreMenuItem ? el( PluginSidebarMoreMenuItem, { target: SIDEBAR, icon: 'external' }, __( "Réglages Flib'Up", 'flib-up' ) ) : null,
				el(
					PluginSidebar,
					{
						name: SIDEBAR,
						title: __( "Réglages Flib'Up", 'flib-up' ),
						icon: 'external',
						isPinnable: true
					},
					el( SidebarContent )
				)
			);
		}
	} );

	// Le formulaire est repéré dès que possible, pour masquer la méta-boîte
	// même avant la première ouverture du panneau.
	wp.domReady( function () {
		var tries = 0;
		( function wait() {
			if ( ! capture() && tries++ < 50 ) {
				window.setTimeout( wait, 100 );
			}
		} )();

		// Ouverture du panneau au chargement de l'éditeur.
		var name = PLUGIN + '/' + SIDEBAR;
		try {
			var editPost = wp.data.dispatch( 'core/edit-post' );
			if ( editPost && editPost.openGeneralSidebar ) {
				editPost.openGeneralSidebar( name );
			}
		} catch ( e ) {
			// Sans conséquence : l'icône Flib'Up de la barre d'outils reste disponible.
		}
	} );
} )( window.wp );
