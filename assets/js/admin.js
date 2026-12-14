/**
 * Flib'Up — scripts d'administration.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.flibupAdmin || {};

	$( function () {
		initTabs();
		initColorPickers();
		initConditionalFields();
		initIdSelectors();
		initPositionGrid();
		initImagePicker();
		initResetBlocks();
		initLivePreview();
	} );

	/* --- Aperçu en direct dans l'éditeur de blocs ---------------------------
	 * Les réglages de l'onglet Affichage sont répercutés, sans enregistrer,
	 * sur les variables CSS de la zone d'édition (.editor-styles-wrapper),
	 * qu'elle soit dans l'iframe de l'éditeur ou dans la page.
	 * ---------------------------------------------------------------------- */
	function initLivePreview() {
		if ( ! document.body.classList.contains( 'block-editor-page' ) || ! $( '.flibup-admin' ).length ) {
			return;
		}

		// Variable CSS => [ champ, propriété CSS servant à valider la valeur ].
		var fields = {
			'--flibup-width': [ 'flibup_width', 'width' ],
			'--flibup-padding': [ 'flibup_padding', 'padding' ],
			'--flibup-radius': [ 'flibup_radius', 'border-radius' ],
			'--flibup-text-align': [ 'flibup_text_align', 'text-align' ],
			'--flibup-title-size': [ 'flibup_title_size', 'font-size' ],
			'--flibup-content-size': [ 'flibup_content_size', 'font-size' ],
			'--flibup-btn-text-size': [ 'flibup_button_text_size', 'font-size' ],
			'--flibup-btn-width': [ 'flibup_button_width', 'width' ],
			'--flibup-btn-padding': [ 'flibup_button_padding', 'padding' ],
			'--flibup-bg': [ 'flibup_bg_color', 'color' ],
			'--flibup-title-color': [ 'flibup_title_color', 'color' ],
			'--flibup-text-color': [ 'flibup_text_color', 'color' ],
			'--flibup-btn-bg': [ 'flibup_button_color', 'color' ],
			'--flibup-btn-color': [ 'flibup_button_text_color', 'color' ],
			'--flibup-btn-hover': [ 'flibup_button_hover_color', 'color' ]
		};

		// Couleurs en cours de choix (le champ n'est mis à jour qu'après coup).
		var pendingColors = {};

		function readField( name ) {
			if ( Object.prototype.hasOwnProperty.call( pendingColors, name ) ) {
				return pendingColors[ name ];
			}
			if ( 'flibup_width' === name ) {
				var num = String( $( '[name="flibup_width_val"]' ).val() || '' ).trim();
				return num ? num + ( $( '[name="flibup_width_unit"]' ).val() || 'px' ) : '';
			}
			return String( $( '[name="' + name + '"]' ).val() || '' ).trim();
		}

		function isValid( prop, value ) {
			if ( '' === value ) {
				return false;
			}
			if ( window.CSS && typeof window.CSS.supports === 'function' ) {
				return window.CSS.supports( prop, value );
			}
			return true;
		}

		// Toutes les zones d'édition présentes (iframe de l'éditeur, ou page).
		function wrappers() {
			var list = Array.prototype.slice.call( document.querySelectorAll( '.editor-styles-wrapper' ) );
			document.querySelectorAll( 'iframe[name="editor-canvas"]' ).forEach( function ( frame ) {
				try {
					var doc = frame.contentDocument;
					if ( doc ) {
						list = list.concat( Array.prototype.slice.call( doc.querySelectorAll( '.editor-styles-wrapper' ) ) );
					}
				} catch ( err ) {
					// Iframe inaccessible : rien à faire.
				}
			} );
			return list;
		}

		// Valeur invalide ou vide : on retire la surcharge, la valeur
		// enregistrée s'applique de nouveau.
		var touched = false;

		function apply() {
			touched = true;
			var targets = wrappers();
			$.each( fields, function ( cssVar, def ) {
				var value = readField( def[ 0 ] );
				targets.forEach( function ( el ) {
					el.dataset.flibupLive = '1';
					if ( isValid( def[ 1 ], value ) ) {
						el.style.setProperty( cssVar, value );
					} else {
						el.style.removeProperty( cssVar );
					}
				} );
			} );
		}

		$( '#flibup-tab-display' ).on( 'input change', 'input, select', apply );
		$( '#flibup-tab-display' ).on( 'flibup:color', '.flibup-color', function ( e, color ) {
			pendingColors[ this.name ] = color;
			apply();
			delete pendingColors[ this.name ];
		} );

		// L'iframe de l'éditeur peut être (re)créée : changement d'aperçu
		// (ordinateur / tablette / mobile), mode code, etc. On ne réapplique
		// que si un réglage a été modifié et qu'une zone d'édition l'ignore.
		var timer = null;
		new window.MutationObserver( function () {
			if ( ! touched ) {
				return;
			}
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				document.querySelectorAll( 'iframe[name="editor-canvas"]' ).forEach( function ( frame ) {
					if ( ! frame.dataset.flibupPreview ) {
						frame.dataset.flibupPreview = '1';
						frame.addEventListener( 'load', function () {
							window.setTimeout( apply, 50 );
						} );
					}
				} );
				var stale = wrappers().some( function ( el ) {
					return ! el.dataset.flibupLive;
				} );
				if ( stale ) {
					apply();
				}
			}, 250 );
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	/* --- Reconversion depuis les anciens champs (format blocs) --- */
	function initResetBlocks() {
		$( document ).on( 'click', '.flibup-reset-blocks', function ( e ) {
			var message = $( this ).data( 'confirm' );
			if ( message && ! window.confirm( message ) ) {
				e.preventDefault();
			}
		} );
	}

	/* --- Onglets --- */
	function initTabs() {
		var $tabs = $( '.flibup-tabs .nav-tab' );
		$tabs.on( 'click', function ( e ) {
			e.preventDefault();
			var target = $( this ).attr( 'href' );

			$tabs.removeClass( 'nav-tab-active' );
			$( this ).addClass( 'nav-tab-active' );

			$( '.flibup-tab' ).removeClass( 'flibup-tab-active' );
			$( target ).addClass( 'flibup-tab-active' );
		} );
	}

	/* --- Sélecteurs de couleur natifs --- */
	function initColorPickers() {
		if ( $.fn.wpColorPicker ) {
			$( '.flibup-color' ).wpColorPicker( {
				// Signale la couleur en cours de choix (aperçu dans l'éditeur).
				change: function ( e, ui ) {
					$( this ).trigger( 'flibup:color', [ ui.color.toString() ] );
				},
				clear: function () {
					$( this ).closest( '.wp-picker-container' ).find( '.flibup-color' ).trigger( 'flibup:color', [ '' ] );
				}
			} );
		}
	}

	/* --- Champs conditionnels --- */
	function initConditionalFields() {
		var $mode = $( '#flibup_targeting_mode' );
		var $selected = $( '.flibup-selected-wrap' );

		function toggleTargeting() {
			if ( $mode.val() === 'selected' ) {
				$selected.removeClass( 'flibup-hidden' );
			} else {
				$selected.addClass( 'flibup-hidden' );
			}
		}
		if ( $mode.length ) {
			toggleTargeting();
			$mode.on( 'change', toggleTargeting );
		}

		var $freq = $( '#flibup_frequency_mode' );
		var $days = $( '.flibup-freq-days' );
		var $cookie = $( '.flibup-freq-cookie' );

		function toggleFreq() {
			var val = $freq.val();
			$days.toggleClass( 'flibup-hidden', val !== 'days' );
			$cookie.toggleClass( 'flibup-hidden', val !== 'visitor' );
		}
		if ( $freq.length ) {
			toggleFreq();
			$freq.on( 'change', toggleFreq );
		}

		var $trigger = $( '.flibup-trigger-mode' );

		function toggleTrigger() {
			var val = $trigger.filter( ':checked' ).val();
			$( '.flibup-trigger-click' ).toggleClass( 'flibup-hidden', val !== 'click' );
			$( '.flibup-trigger-delay' ).toggleClass( 'flibup-hidden', val !== 'delay' );
		}
		if ( $trigger.length ) {
			toggleTrigger();
			$trigger.on( 'change', toggleTrigger );
		}
	}

	/* --- Grille de position --- */
	function initPositionGrid() {
		var $grid = $( '.flibup-position-grid' );
		if ( ! $grid.length ) {
			return;
		}

		$grid.on( 'change', 'input[type="radio"]', function () {
			var $cell = $( this ).closest( '.flibup-position-cell' );
			$grid.find( '.flibup-position-cell' ).removeClass( 'is-selected' );
			$cell.addClass( 'is-selected' );
			$( '.flibup-position-label' ).text( $cell.attr( 'title' ) || '' );
		} );
	}

	/* --- Sélecteur d'image (médiathèque) --- */
	function initImagePicker() {
		var $picker = $( '.flibup-image-picker' );
		if ( ! $picker.length ) {
			return;
		}

		var $id = $picker.find( '.flibup-image-id' );
		var $preview = $picker.find( '.flibup-image-preview' );
		var $remove = $picker.find( '.flibup-image-remove' );
		var $url = $picker.find( '.flibup-image-url' );
		var frame = null;

		function refreshVisibility() {
			var has = ( parseInt( $id.val(), 10 ) > 0 ) || $.trim( $url.val() ) !== '';
			$remove.prop( 'hidden', ! has );
			$( '.flibup-image-options' ).toggleClass( 'flibup-hidden', ! has );
		}

		$picker.find( '.flibup-image-select' ).on( 'click', function ( e ) {
			e.preventDefault();

			if ( ! window.wp || ! window.wp.media ) {
				return;
			}

			if ( ! frame ) {
				frame = window.wp.media( {
					title: cfg.i18n ? cfg.i18n.mediaTitle : 'Select image',
					button: { text: cfg.i18n ? cfg.i18n.mediaButton : 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );

				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					var thumb = attachment.url;

					if ( attachment.sizes && attachment.sizes.medium ) {
						thumb = attachment.sizes.medium.url;
					}

					$id.val( attachment.id );
					$preview.find( 'img' ).attr( 'src', thumb );
					$preview.prop( 'hidden', false );
					refreshVisibility();
				} );
			}

			frame.open();
		} );

		$remove.on( 'click', function ( e ) {
			e.preventDefault();
			$id.val( 0 );
			$url.val( '' );
			$preview.prop( 'hidden', true ).find( 'img' ).attr( 'src', '' );
			refreshVisibility();
		} );

		$url.on( 'input', refreshVisibility );

		refreshVisibility();
	}

	/* --- Sélecteurs d'ID avec recherche AJAX --- */
	function initIdSelectors() {
		$( '.flibup-id-selector' ).each( function () {
			setupSelector( $( this ) );
		} );
	}

	function setupSelector( $selector ) {
		var name = $selector.data( 'name' );
		var ptype = $selector.data( 'ptype' );
		var $input = $selector.find( '.flibup-id-search' );
		var $results = $selector.find( '.flibup-id-results' );
		var $chips = $selector.find( '.flibup-chips' );
		var timer = null;

		function currentIds() {
			var ids = [];
			$chips.find( 'input[type="hidden"]' ).each( function () {
				ids.push( String( $( this ).val() ) );
			} );
			return ids;
		}

		function addChip( id, text ) {
			if ( currentIds().indexOf( String( id ) ) !== -1 ) {
				return;
			}
			var $chip = $( '<span class="flibup-chip"></span>' );
			$chip.append( $( '<span class="flibup-chip-label"></span>' ).text( text ) );
			var $remove = $( '<button type="button" class="flibup-chip-remove"></button>' )
				.attr( 'aria-label', cfg.i18n ? cfg.i18n.remove : 'Remove' )
				.html( '&times;' );
			$chip.append( $remove );
			$chip.append(
				$( '<input type="hidden" />' ).attr( 'name', name + '[]' ).val( id )
			);
			$chips.append( $chip );
		}

		$chips.on( 'click', '.flibup-chip-remove', function () {
			$( this ).closest( '.flibup-chip' ).remove();
		} );

		function renderResults( items ) {
			$results.empty();
			if ( ! items.length ) {
				$results.append(
					$( '<li class="flibup-empty"></li>' ).text( cfg.i18n ? cfg.i18n.noResult : 'No result' )
				);
			} else {
				items.forEach( function ( item ) {
					if ( currentIds().indexOf( String( item.id ) ) !== -1 ) {
						return;
					}
					var $li = $( '<li></li>' ).text( item.text ).attr( 'data-id', item.id );
					$results.append( $li );
				} );
			}
			$results.prop( 'hidden', false );
		}

		$results.on( 'click', 'li[data-id]', function () {
			addChip( $( this ).attr( 'data-id' ), $( this ).text() );
			$results.prop( 'hidden', true );
			$input.val( '' );
		} );

		function doSearch( term ) {
			$.ajax( {
				url: cfg.ajaxUrl,
				method: 'GET',
				dataType: 'json',
				data: {
					action: 'flibup_search_content',
					nonce: cfg.searchNonce,
					term: term,
					ptype: ptype
				}
			} ).done( function ( resp ) {
				if ( resp && resp.success && resp.data && resp.data.results ) {
					renderResults( resp.data.results );
				} else {
					renderResults( [] );
				}
			} ).fail( function () {
				renderResults( [] );
			} );
		}

		$input.on( 'input', function () {
			var term = $.trim( $input.val() );
			window.clearTimeout( timer );
			if ( term.length < 2 ) {
				$results.prop( 'hidden', true );
				return;
			}
			timer = window.setTimeout( function () {
				doSearch( term );
			}, 250 );
		} );

		$input.on( 'focus', function () {
			if ( $results.children().length ) {
				$results.prop( 'hidden', false );
			}
		} );

		// Ferme la liste au clic extérieur.
		$( document ).on( 'click', function ( e ) {
			if ( ! $.contains( $selector[ 0 ], e.target ) ) {
				$results.prop( 'hidden', true );
			}
		} );
	}
} )( jQuery );
