/**
 * Advercio Story Studio — front-end enhancements.
 *
 * Plain ES2017, no dependencies. Every feature is progressive: stories are
 * fully readable without this script, and motion respects
 * prefers-reduced-motion and the site's "effects" setting.
 */
( function () {
	'use strict';

	var reduceMotion =
		window.matchMedia &&
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	/* ---------- Reveal effects ---------- */
	function initEffects( story ) {
		var targets = story.querySelectorAll( '[data-ass-effect]' );
		if ( ! targets.length ) {
			return;
		}
		if (
			reduceMotion ||
			story.hasAttribute( 'data-ass-no-effects' ) ||
			! ( 'IntersectionObserver' in window )
		) {
			return; // Content stays visible.
		}
		story.classList.add( 'ass-fx' );
		var io = new IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.isIntersecting ) {
						entry.target.classList.add( 'ass-in' );
						io.unobserve( entry.target );
					}
				} );
			},
			{ rootMargin: '0px 0px -10% 0px', threshold: 0.05 }
		);
		each( targets, function ( el ) {
			// Anything already on screen is shown immediately.
			var r = el.getBoundingClientRect();
			if ( r.top < window.innerHeight && r.bottom > 0 ) {
				el.classList.add( 'ass-in' );
			} else {
				io.observe( el );
			}
		} );
	}

	/* ---------- Parallax backgrounds ---------- */
	var parallaxItems = [];
	var ticking = false;

	function updateParallax() {
		ticking = false;
		var vh = window.innerHeight;
		parallaxItems.forEach( function ( img ) {
			var host = img.parentElement;
			var r = host.getBoundingClientRect();
			if ( r.bottom < 0 || r.top > vh ) {
				return;
			}
			var progress = ( r.top + r.height / 2 - vh / 2 ) / ( vh + r.height );
			img.style.transform =
				'translate3d(0,' + ( progress * -r.height * 0.15 ).toFixed( 1 ) + 'px,0)';
		} );
	}

	function onScroll() {
		if ( ! ticking ) {
			ticking = true;
			window.requestAnimationFrame( updateParallax );
		}
	}

	function initParallax( story ) {
		if ( reduceMotion || story.hasAttribute( 'data-ass-no-effects' ) ) {
			return;
		}
		each( story.querySelectorAll( 'img[data-ass-parallax]' ), function ( img ) {
			parallaxItems.push( img );
		} );
	}

	/* ---------- Before / after compare ---------- */
	function initCompare( story ) {
		each( story.querySelectorAll( '[data-ass-compare]' ), function ( box ) {
			var range = box.querySelector( '.ass-compare__range' );
			if ( ! range ) {
				return;
			}
			range.hidden = false;
			box.classList.add( 'ass-compare--ready' );
			var set = function () {
				box.style.setProperty( '--ass-pos', range.value + '%' );
			};
			range.addEventListener( 'input', set );
			set();
		} );
	}

	/* ---------- Sticky chapter navigation: highlight current chapter ---------- */
	function initChapterNav( story ) {
		each( story.querySelectorAll( '.ass-chapter-nav--sticky' ), function ( nav ) {
			if ( ! ( 'IntersectionObserver' in window ) ) {
				return;
			}
			var links = {};
			each( nav.querySelectorAll( 'a[href^="#"]' ), function ( a ) {
				var id = decodeURIComponent( a.getAttribute( 'href' ).slice( 1 ) );
				if ( id ) {
					links[ id ] = a;
				}
			} );
			var io = new IntersectionObserver(
				function ( entries ) {
					entries.forEach( function ( entry ) {
						var link = links[ entry.target.id ];
						if ( link && entry.isIntersecting ) {
							Object.keys( links ).forEach( function ( k ) {
								links[ k ].removeAttribute( 'aria-current' );
							} );
							link.setAttribute( 'aria-current', 'true' );
						}
					} );
				},
				{ rootMargin: '-30% 0px -60% 0px' }
			);
			Object.keys( links ).forEach( function ( id ) {
				var target = document.getElementById( id );
				if ( target ) {
					io.observe( target );
				}
			} );
		} );
	}

	function init() {
		each( document.querySelectorAll( '.ass-story' ), function ( story ) {
			if ( story.getAttribute( 'data-ass-ready' ) ) {
				return;
			}
			story.setAttribute( 'data-ass-ready', '1' );
			initEffects( story );
			initParallax( story );
			initCompare( story );
			initChapterNav( story );
		} );
		if ( parallaxItems.length ) {
			window.addEventListener( 'scroll', onScroll, { passive: true } );
			window.addEventListener( 'resize', onScroll, { passive: true } );
			updateParallax();
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	// The admin preview iframe re-renders and calls this.
	window.advercioStoryStudioInit = init;
} )();
