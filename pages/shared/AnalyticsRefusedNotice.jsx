/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';

/**
 * Internal dependencies
 */
import { ERROR_TYPE } from './enums';
import './analytics-unavailable.scss';

/**
 * Whether the analytics proxy answered that the service refused this site's
 * request: its API key or licence (`invalid_key`), or too many key checks
 * (`rate_limited`). An outage (`microservice_error`) has its own notice.
 *
 * @since n.e.x.t
 *
 * @param {Object|undefined} data The proxy's answer, as the query's transformResponse returns it.
 * @return {boolean} True when AnalyticsRefusedNotice should show.
 */
export const isAnalyticsRefused = ( data ) =>
	ERROR_TYPE.INVALID_KEY === data?.errorType || ERROR_TYPE.RATE_LIMITED === data?.errorType;

/**
 * Shown when the GoDAM analytics service refused this site's request, so the page
 * says why instead of showing nothing. The message is the service's own text, such
 * as "the licence is not active, or the site is not on the licence's whitelist".
 *
 * @since n.e.x.t
 *
 * @param {Object} props
 * @param {Object} props.data The proxy's answer: `errorType` and `message`.
 * @param {string} props.area Page area, used for the test id (e.g. 'dashboard', 'analytics').
 * @return {JSX.Element|null} The notice, or null when the request was not refused.
 */
const AnalyticsRefusedNotice = ( { data, area = 'dashboard' } ) => {
	if ( ! isAnalyticsRefused( data ) ) {
		return null;
	}

	const rateLimited = ERROR_TYPE.RATE_LIMITED === data.errorType;
	// Only administrators can open GoDAM Settings; Authors and Editors see this notice too.
	const canOpenSettings = !! window.godamRestRoute?.isAdmin;
	const message = 'string' === typeof data.message ? data.message : '';

	return (
		<div
			className="godam-analytics-refused"
			data-test-id={ `godam-${ area }-notice-analytics-${ rateLimited ? 'rate-limited' : 'key-refused' }` }
		>
			<Notice status={ rateLimited ? 'warning' : 'error' } isDismissible={ false }>
				<strong>
					{ rateLimited
						? __( 'Analytics is busy right now.', 'godam' )
						: __( 'GoDAM could not load analytics for this site.', 'godam' ) }
				</strong>{ ' ' }
				{ message }
				{ ! rateLimited && (
					<>
						{ ' ' }
						{ canOpenSettings
							? <a href="admin.php?page=rtgodam_settings">{ __( 'Check the API key in GoDAM Settings', 'godam' ) }</a>
							: __( 'Ask a site administrator to check the API key in GoDAM Settings.', 'godam' ) }
					</>
				) }
			</Notice>
		</div>
	);
};

export default AnalyticsRefusedNotice;
