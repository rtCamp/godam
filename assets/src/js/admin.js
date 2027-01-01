/**
 * Write your JS code here for admin.
 */

/**
 * Tag `.godam-admin-root` wrappers with `.not-safari` outside Safari so the
 * fixed-position admin layout in admin.scss can apply. Runs on every admin
 * page so add-ons (e.g. godam-for-woo) get the same treatment.
 */
( function() {
	const isSafari = /Safari/.test( navigator.userAgent ) && ! /Chrome|Chromium|Edg|CriOS|FxiOS|OPR/.test( navigator.userAgent );
	if ( isSafari ) {
		return;
	}

	const addClass = function() {
		document.querySelectorAll( '.godam-admin-root' ).forEach( function( el ) {
			el.classList.add( 'not-safari' );
		} );
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', addClass );
	} else {
		addClass();
	}
}() );

// Utility function to join URL paths
window.pathJoin = function( parts, sep = '/' ) {
	return parts
		.map( ( part, index ) => {
			// Don't modify 'http://' or 'https://' at the beginning
			if ( index === 0 ) {
				return part.replace( new RegExp( sep + '+$', 'g' ), '' ); // Remove trailing `/`
			}
			return part.replace( new RegExp( '^' + sep + '+|' + sep + '+$', 'g' ), '' ); // Trim leading and trailing `/`
		} )
		.join( sep );
};

/**
 * Toggle postboxes in admin UI
 */
function initTogglePostboxes() {
	const toggleButtons = document.querySelectorAll( '#easydam-tools-widget .handlediv' );

	toggleButtons.forEach( ( button ) => {
		button.addEventListener( 'click', function() {
			const postbox = button.closest( '.postbox' );
			const inside = postbox.querySelector( '.inside' );

			if ( inside ) {
				const isExpanded = button.getAttribute( 'aria-expanded' ) === 'true';
				inside.style.display = isExpanded ? 'none' : 'block';
				button.setAttribute( 'aria-expanded', ! isExpanded );
			}
		} );
	} );
}

/**
 * Particle class for canvas-based particle effect
 */
class Particle {
	constructor( ctx, width, height ) {
		this.ctx = ctx;
		this.width = width;
		this.height = height;
		this.x = Math.random() * width;
		this.y = Math.random() * height;
		this.radius = ( Math.random() * 1.5 ) + 1;
		this.vx = ( Math.random() * 0.5 ) - 0.25;
		this.vy = ( Math.random() * 0.5 ) - 0.25;
	}

	// Draw the particle
	draw() {
		this.ctx.beginPath();
		this.ctx.arc( this.x, this.y, this.radius, 0, Math.PI * 2 );
		this.ctx.fillStyle = 'rgba(255, 255, 255, 0.6)';
		this.ctx.fill();
	}

	// Update the particle position
	update() {
		this.x += this.vx;
		this.y += this.vy;

		if ( this.x < 0 || this.x > this.width ) {
			this.vx *= -1;
		}
		if ( this.y < 0 || this.y > this.height ) {
			this.vy *= -1;
		}
	}
}

/**
 * Manages the particle effect background
 */
class ParticleEffect {
	constructor() {
		// Initialize canvas and context
		this.canvas = document.getElementById( 'godam-particle-canvas' );
		this.banner = document.querySelector( '.annual-plan-offer-banner' );

		// Bail if canvas and banner do not exist
		if ( ! this.canvas || ! this.banner ) {
			return;
		}

		this.ctx = this.canvas.getContext( '2d' );
		this.particles = [];
		this.setupEventListeners();
		this.resizeCanvas();
		this.animate();
	}

	// Set up event listeners for resizing the canvas
	setupEventListeners() {
		window.addEventListener( 'resize', this.debounce( () => this.resizeCanvas(), 100 ) );
	}

	// Debounce function to limit the rate of function execution
	debounce( fn, delay ) {
		let timer;
		return function() {
			clearTimeout( timer );
			timer = setTimeout( fn, delay );
		};
	}

	// Resize the canvas to fit the banner
	resizeCanvas() {
		this.width = this.canvas.width = this.banner.offsetWidth || window.innerWidth;
		this.height = this.canvas.height = this.banner.offsetHeight || 300;
		this.initParticles( 40 );
	}

	// Initialize particles based on the canvas size
	initParticles( count ) {
		const maxParticles = Math.min( count, Math.floor( this.width / 20 ) );
		this.particles = Array.from( { length: maxParticles }, () => new Particle( this.ctx, this.width, this.height ) );
	}

	// Start the animation loop
	animate() {
		// Bail if canvas and context do not exist
		if ( ! this.canvas || ! this.ctx ) {
			return;
		}

		this.ctx.clearRect( 0, 0, this.width, this.height );
		this.particles.forEach( ( p ) => {
			p.update();
			p.draw();
		} );
		requestAnimationFrame( () => this.animate() );
	}
}

/**
 * Handles the closing of the offer banner.
 * Hides the banner and sends an AJAX request to dismiss the offer.
 */
function handleBannerClose() {
	const banner = document.querySelector( '.annual-plan-offer-banner' );
	if ( banner ) {
		const closeButton = banner.querySelector( '.annual-plan-offer-banner__dismiss' );
		if ( closeButton ) {
			closeButton.addEventListener( 'click', () => {
				banner.style.display = 'none';

				if ( window.wp && window.wp.ajax ) {
					window.wp.ajax.post( 'godam_dismiss_offer_banner', {
						nonce: window?.godamSettings?.showOfferBannerNonce || '',
					} );
				}
			} );
		}
	}
}

/**
 * Seasonal offer notice: dismiss for the whole site, and copy the offer code.
 */
function initOfferNotice() {
	const notice = document.querySelector( '.rtgodam-offer-notice' );
	if ( ! notice ) {
		return;
	}

	const dismiss = notice.querySelector( '.rtgodam-offer-notice__dismiss' );
	if ( dismiss ) {
		dismiss.addEventListener( 'click', () => {
			notice.remove();

			if ( window.ajaxurl ) {
				const body = new window.FormData();
				body.append( 'action', 'godam_dismiss_offer_notice' );
				body.append( 'nonce', notice.dataset.nonce || '' );
				// keepalive lets the request finish even if the admin leaves the page right away.
				window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', keepalive: true, body } );
			}
		} );
	}

	const copy = notice.querySelector( '.rtgodam-offer-notice__copy' );
	const status = notice.querySelector( '.rtgodam-offer-notice__status' );
	if ( copy ) {
		const text = copy.querySelector( '.rtgodam-offer-notice__copy-text' ) || copy;
		const label = text.textContent;
		copy.addEventListener( 'click', () => {
			const done = () => {
				text.textContent = copy.dataset.copied || label;
				if ( status ) {
					status.textContent = status.dataset.message || '';
				}
				setTimeout( () => {
					text.textContent = label;
					if ( status ) {
						status.textContent = '';
					}
				}, 1500 );
			};

			// Older copy through a hidden textarea: for plain-http admin pages, which have no
			// async clipboard API, and for when the browser refuses an async write.
			const fallbackCopy = () => {
				const field = document.createElement( 'textarea' );
				field.value = copy.dataset.code;
				field.setAttribute( 'readonly', '' );
				field.style.position = 'absolute';
				field.style.left = '-9999px';
				document.body.appendChild( field );
				field.select();
				const copied = document.execCommand( 'copy' );
				field.remove();
				if ( copied ) {
					done();
				}
			};

			if ( window.navigator.clipboard && window.isSecureContext ) {
				window.navigator.clipboard.writeText( copy.dataset.code ).then( done ).catch( fallbackCopy );
				return;
			}

			fallbackCopy();
		} );
	}
}

/**
 * "Your GoDAM subscription has ended" notice: save its dismissal for the whole site.
 *
 * WordPress adds the dismiss button to `.is-dismissible` notices after the page loads,
 * so the click is caught on the document.
 */
function initSubscriptionEndedNotice() {
	document.addEventListener( 'click', ( event ) => {
		const notice = event.target.closest?.( '.godam-subscription-ended-notice' );

		if ( ! notice || ! event.target.closest( '.notice-dismiss' ) || ! window.ajaxurl ) {
			return;
		}

		const body = new window.FormData();
		body.append( 'action', 'godam_dismiss_subscription_ended_notice' );
		body.append( 'nonce', notice.dataset.nonce || '' );
		// keepalive lets the request finish even if the admin leaves the page right away.
		window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', keepalive: true, body } );
	} );
}

/**
 * Setup-check notices ("Your site can't receive transcoding updates"): save which one the
 * administrator closed, so it stays hidden for them for a while.
 */
function initPreflightNotices() {
	document.addEventListener( 'click', ( event ) => {
		const notice = event.target.closest?.( '.godam-preflight-notice' );

		if ( ! notice || ! event.target.closest( '.notice-dismiss' ) || ! window.ajaxurl ) {
			return;
		}

		const body = new window.FormData();
		body.append( 'action', 'godam_dismiss_preflight_notice' );
		body.append( 'nonce', notice.dataset.nonce || '' );
		body.append( 'problem', notice.dataset.problem || '' );
		// keepalive lets the request finish even if the admin leaves the page right away.
		window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', keepalive: true, body } );
	} );
}

function initAdminUI() {
	initTogglePostboxes();
	handleBannerClose();
	initOfferNotice();
	initSubscriptionEndedNotice();
	initPreflightNotices();
	new ParticleEffect();
	initHandleInsightsDataNotice();
}

/**
 * Toggle insights data description in admin notice.
 */
function initHandleInsightsDataNotice() {
	document.body.addEventListener( 'click', function( e ) {
		if ( e.target && e.target.classList.contains( 'godam-insights-data-we-collect' ) ) {
			e.preventDefault();
			const updatedpParent = e.target.closest( '.updated' );
			if ( updatedpParent ) {
				const description = updatedpParent.querySelector( '.description' );
				if ( description ) {
					if ( description.style.display === 'none' ) {
						description.style.display = 'block';
					} else {
						description.style.display = 'none';
					}
				}
			}
		}
	} );
}

document.addEventListener( 'DOMContentLoaded', initAdminUI );
