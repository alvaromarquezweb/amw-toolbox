( function () {
	document.addEventListener( 'DOMContentLoaded', function () {
		var wrap = document.querySelector( '.amw-settings' );
		if ( ! wrap ) {
			return;
		}

		/* ── Tabs (switched by the AMW Core script) ── */
		var tabs   = Array.prototype.slice.call( wrap.querySelectorAll( '.amw-core-tabs .nav-tab' ) );
		var panels = wrap.querySelectorAll( '.amw-core-panel' );

		// Keep each tab's plain label before the counters are added.
		tabs.forEach( function ( tab ) {
			tab.setAttribute( 'data-amw-label', tab.textContent.trim() );
		} );

		/* ── Counters: how many options are on in each tab ── */
		function updateCounts() {
			tabs.forEach( function ( tab ) {
				var key = tab.getAttribute( 'data-amw-tab' );
				if ( 'tools' === key ) {
					return;
				}
				var panel = wrap.querySelector( '.amw-core-panel[data-amw-panel="' + key + '"]' );
				if ( ! panel ) {
					return;
				}
				var badge = tab.querySelector( '.amw-count' );
				if ( ! badge ) {
					badge = document.createElement( 'span' );
					badge.className = 'amw-count';
					tab.appendChild( badge );
				}
				var total = panel.querySelectorAll( 'input.amw-toggle:checked' ).length;
				badge.textContent = total;
				badge.hidden = ( 0 === total );
			} );
		}

		wrap.addEventListener( 'change', function ( event ) {
			if ( event.target.classList && event.target.classList.contains( 'amw-toggle' ) ) {
				updateCounts();
			}
		} );
		updateCounts();

		/* ── Search: filter the options of every tab at once ── */
		var search   = document.getElementById( 'amw-search' );
		var emptyMsg = document.getElementById( 'amw-search-empty' );

		if ( search ) {
			var searchable = Array.prototype.filter.call( panels, function ( panel ) {
				return 'tools' !== panel.getAttribute( 'data-amw-panel' );
			} );

			searchable.forEach( function ( panel ) {
				var owner = document.getElementById( panel.getAttribute( 'aria-labelledby' ) );
				if ( owner ) {
					panel.setAttribute( 'data-amw-tabname', owner.getAttribute( 'data-amw-label' ) );
				}
			} );

			var applySearch = function () {
				var term = search.value.trim().toLowerCase();
				var on   = '' !== term;
				var any  = false;

				wrap.classList.toggle( 'amw-searching', on );

				searchable.forEach( function ( panel ) {
					var hits  = 0;
					var group = null;
					var groupHas = false;

					var closeGroup = function () {
						if ( group ) {
							group.classList.toggle( 'amw-hide', on && ! groupHas );
						}
					};

					Array.prototype.forEach.call( panel.querySelectorAll( '.form-table tr' ), function ( row ) {
						if ( row.classList.contains( 'amw-group-row' ) ) {
							closeGroup();
							group    = row;
							groupHas = false;
							return;
						}
						var ok = ! on || row.textContent.toLowerCase().indexOf( term ) > -1;
						row.classList.toggle( 'amw-hide', ! ok );
						if ( ok ) {
							hits++;
							groupHas = true;
						}
					} );
					closeGroup();

					// Sections start at each <h2>; hide a whole section when none of its rows match.
					var section = [];
					var flush = function () {
						if ( ! section.length ) {
							return;
						}
						var tables = section.filter( function ( el ) {
							return 'TABLE' === el.tagName;
						} );
						var show = ! on || ! tables.length || tables.some( function ( table ) {
							return table.querySelector( 'tr:not(.amw-hide):not(.amw-group-row)' );
						} );
						section.forEach( function ( el ) {
							el.classList.toggle( 'amw-hide', ! show );
						} );
						section = [];
					};
					Array.prototype.forEach.call( panel.children, function ( el ) {
						if ( 'H2' === el.tagName ) {
							flush();
						}
						section.push( el );
					} );
					flush();

					panel.classList.toggle( 'amw-nomatch', on && 0 === hits );
					if ( hits > 0 ) {
						any = true;
					}
				} );

				if ( emptyMsg ) {
					emptyMsg.classList.toggle( 'amw-hide', ! ( on && ! any ) );
				}
			};

			search.addEventListener( 'input', applySearch );
			search.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key && search.value ) {
					event.preventDefault();
					search.value = '';
					applySearch();
				}
			} );
		}

		/* ── Signature icon: pick an image from the media library ── */
		Array.prototype.forEach.call( wrap.querySelectorAll( '[data-amw-media]' ), function ( box ) {
			var input   = box.querySelector( 'input[type="hidden"]' );
			var preview = box.querySelector( '.amw-media-preview' );
			var image   = preview.querySelector( 'img' );
			var clear   = box.querySelector( '[data-amw-media-clear]' );
			var frame;

			box.querySelector( '[data-amw-media-choose]' ).addEventListener( 'click', function () {
				if ( ! window.wp || ! wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = wp.media( {
						title: amwToolbox.i18n.mediaTitle,
						button: { text: amwToolbox.i18n.mediaButton },
						library: { type: 'image' },
						multiple: false
					} );
					frame.on( 'select', function () {
						var item  = frame.state().get( 'selection' ).first().toJSON();
						var sizes = item.sizes || {};
						input.value = item.id;
						image.src = ( sizes.thumbnail || sizes.full || item ).url;
						preview.hidden = false;
						clear.hidden = false;
					} );
				}
				frame.open();
			} );

			clear.addEventListener( 'click', function () {
				input.value = '';
				image.removeAttribute( 'src' );
				preview.hidden = true;
				clear.hidden = true;
			} );
		} );

		/* ── Help icons: hover/focus show the tooltip (CSS); click toggles it for touch ── */
		var closeTips = function ( except ) {
			Array.prototype.forEach.call( wrap.querySelectorAll( '.amw-help-wrap.amw-open' ), function ( item ) {
				if ( item !== except ) {
					item.classList.remove( 'amw-open' );
					item.querySelector( '.amw-help' ).setAttribute( 'aria-expanded', 'false' );
				}
			} );
		};

		// Keep a tooltip inside the screen: align it to the right edge when it would overflow.
		var placeTip = function ( item ) {
			var tip = item.querySelector( '.amw-tip' );
			if ( ! tip ) {
				return;
			}
			tip.classList.remove( 'amw-tip-end' );
			var shown = tip.style.display;
			tip.style.display = 'block';
			var box = tip.getBoundingClientRect();
			tip.style.display = shown;
			if ( box.right > window.innerWidth - 16 ) {
				tip.classList.add( 'amw-tip-end' );
			}
		};

		wrap.addEventListener( 'mouseover', function ( event ) {
			var item = event.target.closest ? event.target.closest( '.amw-help-wrap' ) : null;
			if ( item ) {
				placeTip( item );
			}
		} );
		wrap.addEventListener( 'focusin', function ( event ) {
			var item = event.target.closest ? event.target.closest( '.amw-help-wrap' ) : null;
			if ( item ) {
				placeTip( item );
			}
		} );
		wrap.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '.amw-help' ) : null;
			if ( ! button ) {
				closeTips( null );
				return;
			}
			event.preventDefault();
			var item = button.parentNode;
			var open = ! item.classList.contains( 'amw-open' );
			closeTips( item );
			placeTip( item );
			item.classList.toggle( 'amw-open', open );
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				closeTips( null );
			}
		} );

		/* ── Signature: show the custom pill colors only for the "Custom" pill style ── */
		var pillStyle = document.getElementById( 'amw-firma-pastilla' );
		if ( pillStyle ) {
			var syncPill = function () {
				Array.prototype.forEach.call( wrap.querySelectorAll( '.amw-row-custom-pill' ), function ( row ) {
					row.hidden = ( 'personalizada' !== pillStyle.value );
				} );
			};
			syncPill();
			pillStyle.addEventListener( 'change', syncPill );
		}

		/* ── Revisions: show the limit field only in "limit" mode ── */
		var revMode  = document.getElementById( 'amw-revisions-mode' );
		var revLimit = document.getElementById( 'amw-revisions-limit' );

		if ( revMode && revLimit ) {
			var syncRevLimit = function () {
				revLimit.style.display = ( 'limit' === revMode.value ) ? '' : 'none';
			};
			syncRevLimit();
			revMode.addEventListener( 'change', syncRevLimit );
		}

		/* ── Purge revisions: confirmation modal + AJAX ── */
		var purgeBtn = document.getElementById( 'amw-purge-revisions' );
		var modal    = document.getElementById( 'amw-purge-modal' );

		if ( purgeBtn && modal && window.amwToolbox ) {
			var cancelBtn  = document.getElementById( 'amw-purge-cancel' );
			var confirmBtn = document.getElementById( 'amw-purge-confirm' );
			var countEl    = document.getElementById( 'amw-revision-count' );
			var modalCount = document.getElementById( 'amw-purge-count' );

			var closeModal = function () {
				modal.hidden = true;
			};

			purgeBtn.addEventListener( 'click', function () {
				if ( modalCount && countEl ) {
					modalCount.textContent = countEl.textContent;
				}
				modal.hidden = false;
			} );

			cancelBtn.addEventListener( 'click', closeModal );

			modal.addEventListener( 'click', function ( event ) {
				if ( event.target === modal ) {
					closeModal();
				}
			} );

			// Revisions are deleted in batches: each request removes a few hundred and
			// reports how many are left, so a big site never hits a server time limit.
			confirmBtn.addEventListener( 'click', function () {
				var total = 0;

				confirmBtn.disabled = true;
				confirmBtn.textContent = amwToolbox.i18n.deleting;

				var fail = function () {
					window.alert( amwToolbox.i18n.error );
				};

				var finish = function () {
					closeModal();
					confirmBtn.disabled = false;
					confirmBtn.textContent = amwToolbox.i18n.confirmLabel;
				};

				var step = function () {
					var body = new FormData();
					body.append( 'action', 'amw_toolbox_purge_revisions' );
					body.append( 'nonce', amwToolbox.purgeNonce );

					fetch( amwToolbox.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body: body
					} )
						.then( function ( response ) {
							return response.json();
						} )
						.then( function ( result ) {
							if ( ! result || ! result.success ) {
								fail();
								finish();
								return;
							}

							total += result.data.deleted;
							if ( countEl ) {
								countEl.textContent = String( result.data.remaining );
							}

							// Keep going while there is something left and the last batch made progress.
							if ( result.data.remaining > 0 && result.data.deleted > 0 ) {
								step();
								return;
							}

							purgeBtn.textContent = amwToolbox.i18n.deletedTpl.replace( '%d', total );
							purgeBtn.disabled = true;
							finish();
						} )
						.catch( function () {
							fail();
							finish();
						} );
				};

				step();
			} );
		}

	} );
} )();
