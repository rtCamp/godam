/**
 * Unit tests for the API key field's inline error: when this site isn't on the Site
 * Allowlist, the error links the Sites page in GoDAM Central and its guide.
 */

/**
 * WordPress dependencies
 */
import { renderToString } from '@wordpress/element';

/**
 * Internal dependencies
 */
import PasswordFieldWithToggle from './index.jsx';

jest.mock( './style.scss', () => ( {} ) );
// Only the help text matters here; the real components pull in a second copy of React.
jest.mock( '@wordpress/components', () => ( {
	TextControl: ( { help } ) => <div>{ help }</div>,
	Icon: () => null,
} ) );

const render = ( props ) => renderToString(
	<PasswordFieldWithToggle hasValidAPIKey={ false } hasAPIKey={ false } apiKey="key" setAPIKey={ () => {} } apiKeyStatus="" { ...props } />,
);

describe( 'PasswordFieldWithToggle', () => {
	it( 'links the Sites page and the Site Allowlist guide under the error', () => {
		const html = render( {
			validationError: 'site.example isn\'t on your GoDAM Site Allowlist.',
			validationHelp: {
				sites_url: 'https://app.godam.io/web/sites',
				doc_url: 'https://godam.io/docs/central/sites-in-godam-central/#h-4-site-whitelisting',
			},
		} );

		expect( html ).toContain( 'Site Allowlist.' );
		expect( html ).toContain( 'href="https://app.godam.io/web/sites"' );
		expect( html ).toContain( 'Open Sites in GoDAM Central' );
		expect( html ).toContain( 'href="https://godam.io/docs/central/sites-in-godam-central/#h-4-site-whitelisting"' );
		expect( html ).toContain( 'How the Site Allowlist works' );
	} );

	it( 'shows only the error when there are no help links', () => {
		const html = render( { validationError: 'Invalid API key' } );

		expect( html ).toContain( 'Invalid API key' );
		expect( html ).not.toContain( '<a ' );
	} );

	it( 'drops a link that isn\'t http(s)', () => {
		const html = render( {
			validationError: 'Not allowed',
			validationHelp: { sites_url: 'javascript:alert(1)', doc_url: '' },
		} );

		expect( html ).not.toContain( 'javascript:' );
		expect( html ).not.toContain( '<a ' );
	} );
} );
