/**
 * Opt-in for setup tips by email (plus import reminders for stores switching from another app).
 *
 * Unticked by default. Nothing is sent to Thought Bulb until a store manager
 * ticks the box and clicks Subscribe; they can stop the emails here at any time.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	RadioControl,
	TextControl,
} from '@wordpress/components';
import { Section, config } from './components';

function save( action, email, path ) {
	return apiFetch( {
		path: '/tblr/v1/admin/emails',
		method: 'POST',
		data: { action, email, path },
	} );
}

export default function EmailOptIn() {
	const [ state, setState ] = useState( config.emails || {} );
	const [ email, setEmail ] = useState( state.email || '' );
	const [ agreed, setAgreed ] = useState( false );
	const [ path, setPath ] = useState( state.path || 'new' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( '' );

	if ( ! state.enabled ) {
		return null;
	}

	const run = ( action, message ) => {
		setBusy( true );
		setError( '' );
		save( action, email, path )
			.then( ( res ) => {
				setState( res );
				setDone( message );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	if ( state.subscribed ) {
		return (
			<p className="tblr-emails-status">
				{ done && <strong>{ done } </strong> }
				{ sprintf(
					/* translators: %s: email address */
					__(
						'Setup tips go to %s.',
						'thought-bulb-loyalty-rewards'
					),
					state.email
				) }{ ' ' }
				<Button
					variant="link"
					disabled={ busy }
					onClick={ () =>
						run(
							'unsubscribe',
							__(
								'You will not get any more setup emails.',
								'thought-bulb-loyalty-rewards'
							)
						)
					}
				>
					{ __(
						'Stop these emails',
						'thought-bulb-loyalty-rewards'
					) }
				</Button>
			</p>
		);
	}

	if ( state.dismissed ) {
		return done ? (
			<Notice status="info" isDismissible={ false }>
				{ done }
			</Notice>
		) : null;
	}

	return (
		<Section
			title={ __(
				'Get setup tips by email',
				'thought-bulb-loyalty-rewards'
			) }
			description={ __(
				'A short guide to setting up earning and rewards, and a few tips as your program gets going. Switching from another app? We also explain how to export and when to re-sync. A handful of emails, no newsletter.',
				'thought-bulb-loyalty-rewards'
			) }
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<div className="tblr-emails">
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="email"
					label={ __(
						'Email address',
						'thought-bulb-loyalty-rewards'
					) }
					value={ email }
					onChange={ setEmail }
				/>
				<RadioControl
					label={ __(
						'Where are you starting from?',
						'thought-bulb-loyalty-rewards'
					) }
					selected={ path }
					options={ [
						{
							label: __(
								'Starting a new rewards program',
								'thought-bulb-loyalty-rewards'
							),
							value: 'new',
						},
						{
							label: __(
								'Moving from Shopify or another loyalty app',
								'thought-bulb-loyalty-rewards'
							),
							value: 'migrating',
						},
					] }
					onChange={ setPath }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Yes, email me setup tips',
						'thought-bulb-loyalty-rewards'
					) }
					checked={ agreed }
					onChange={ setAgreed }
				/>
				<p className="tblr-emails__fine">
					{ sprintf(
						/* translators: %s: host name of the email service, e.g. thoughtbulb.dev */
						__(
							'If you subscribe, this email address, your site name, URL, country, language, plugin version and which setup steps you have finished are sent to Thought Bulb (%s), which uses Loops (loops.so) to send the emails. Customer data is never sent. Unsubscribe here or from any email.',
							'thought-bulb-loyalty-rewards'
						),
						state.serviceHost || 'thoughtbulb.dev'
					) }{ ' ' }
					<a
						href={ state.privacyUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __(
							'Privacy policy',
							'thought-bulb-loyalty-rewards'
						) }
					</a>
				</p>
				<div className="tblr-emails__actions">
					<Button
						variant="primary"
						isBusy={ busy }
						disabled={ busy || ! agreed || ! email }
						onClick={ () =>
							run(
								'subscribe',
								__(
									'Thanks, you are subscribed.',
									'thought-bulb-loyalty-rewards'
								)
							)
						}
					>
						{ __( 'Subscribe', 'thought-bulb-loyalty-rewards' ) }
					</Button>
					<Button
						variant="tertiary"
						disabled={ busy }
						onClick={ () =>
							run(
								'dismiss',
								__(
									'No problem. You can still find every guide under Help.',
									'thought-bulb-loyalty-rewards'
								)
							)
						}
					>
						{ __( 'No thanks', 'thought-bulb-loyalty-rewards' ) }
					</Button>
				</div>
			</div>
		</Section>
	);
}
