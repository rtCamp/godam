/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { Icon, commentContent, external } from '@wordpress/icons';

/**
 * Internal dependencies
 */
import './contact-support.scss';

/**
 * GoDAM helpdesk, where a site owner opens or follows a support ticket.
 *
 * @type {string}
 */
export const SUPPORT_URL = 'https://app.godam.io/helpdesk/my-tickets';

/**
 * "Contact Support" link, drawn as an outlined button.
 *
 * Deliberately plain markup (no @wordpress/components) so it renders through
 * `renderToString` in unit tests, like the analytics error components.
 *
 * @since n.e.x.t
 *
 * @param {Object} props
 * @param {string} props.testId data-test-id for the link.
 * @return {JSX.Element} The link.
 */
const ContactSupportLink = ( { testId } ) => (
	<a
		className="godam-contact-support"
		href={ SUPPORT_URL }
		target="_blank"
		rel="noopener noreferrer"
		data-test-id={ testId }
	>
		<Icon icon={ commentContent } size={ 18 } />
		<span>{ __( 'Contact Support', 'godam' ) }</span>
		<Icon icon={ external } size={ 14 } />
		<span className="screen-reader-text">{ __( '(opens in a new tab)', 'godam' ) }</span>
	</a>
);

export default ContactSupportLink;
