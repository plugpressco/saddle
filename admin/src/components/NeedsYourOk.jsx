/**
 * Needs your OK (#287): changes an AI agent has previewed that the owner can
 * approve or reject here, instead of (or as well as) in the chat.
 *
 * Renders nothing when nothing is waiting. The approval itself is recorded by
 * the server; the agent's own confirm then goes through or is refused. A
 * request lives 15 minutes, so each row counts down its time left (#476).
 * After Approve the row stays and says to tell the agent to go ahead within
 * that time; at zero it says it expired. Both go on the next page load.
 */
import { useState, useEffect, useCallback } from '@wordpress/element';
import {
	Button,
	Drawer,
	KeyValueList,
	Notice,
	Row,
	RowList,
} from '@plugpress/ui';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import SectionHeader from './SectionHeader';
import {
	clockSkew,
	mergeApprovals,
	requestLine,
	requestTitle,
	previewRows,
	rowState,
	waitingCount,
} from '../approvals-logic';
import { showWaitingCount } from '../menu-count';

/** How often the time left is counted again, in milliseconds. */
const TICK = 15000;

/**
 * The browser's clock in Unix seconds, moved by the server's skew.
 *
 * @param {number} skew Seconds the server is ahead.
 * @return {number} Unix seconds.
 */
const clock = ( skew ) => Math.floor( Date.now() / 1000 ) + skew;

/**
 * @param {Object}   props
 * @param {Function} props.onChange Called after an approve or reject, so the
 *                                  page can refresh its counts and activity.
 */
export default function NeedsYourOk( { onChange } ) {
	const [ items, setItems ] = useState( [] );
	const [ loaded, setLoaded ] = useState( false );
	const [ skew, setSkew ] = useState( 0 );
	const [ now, setNow ] = useState( () => clock( 0 ) );
	const [ busy, setBusy ] = useState( 0 );
	const [ review, setReview ] = useState( null );
	const [ error, setError ] = useState( null );

	const load = useCallback( () => {
		api( 'approvals' )
			.then( ( res ) => {
				const offset = clockSkew( res.now, Date.now() );
				setSkew( offset );
				setNow( clock( offset ) );
				setItems( ( prev ) => mergeApprovals( res.approvals, prev ) );
				setLoaded( true );
			} )
			.catch( () => setItems( [] ) );
	}, [] );

	useEffect( load, [ load ] );

	// Count the time left down while rows are on the page; no request per tick.
	const shown = items.length > 0;
	useEffect( () => {
		if ( ! shown ) {
			return undefined;
		}
		const timer = window.setInterval( () => setNow( clock( skew ) ), TICK );
		return () => window.clearInterval( timer );
	}, [ shown, skew ] );

	// The menu's count follows the rows that still wait.
	const waiting = waitingCount( items, now );
	useEffect( () => {
		if ( loaded ) {
			showWaitingCount( waiting );
		}
	}, [ loaded, waiting ] );

	const decide = ( item, decision ) => {
		setBusy( item.id );
		setError( null );
		api( `approvals/${ item.id }`, {
			method: 'POST',
			data: { decision },
		} )
			.then( () => {
				setReview( null );
				// An approved row stays, to say the agent must go ahead in
				// time; a rejected one goes.
				setItems( ( prev ) =>
					'approve' === decision
						? prev.map( ( i ) =>
								i.id === item.id ? { ...i, approved: true } : i
						  )
						: prev.filter( ( i ) => i.id !== item.id )
				);
				if ( onChange ) {
					onChange();
				}
			} )
			.catch( ( e ) => {
				setError( e.message );
				// Expired or already decided: drop it from the list.
				load();
			} )
			.finally( () => setBusy( 0 ) );
	};

	if ( ! items.length && ! error ) {
		return null;
	}

	const rows = review ? previewRows( review.preview ) : [];

	const buttons = ( item ) => (
		<>
			<Button
				variant="secondary"
				size="sm"
				disabled={ busy === item.id }
				onClick={ () => decide( item, 'reject' ) }
			>
				{ __( 'Reject', 'saddle' ) }
			</Button>
			<Button
				size="sm"
				disabled={ busy === item.id }
				onClick={ () => decide( item, 'approve' ) }
			>
				{ __( 'Approve', 'saddle' ) }
			</Button>
		</>
	);

	return (
		<section className="saddle-needs-ok">
			<SectionHeader title={ __( 'Needs your OK', 'saddle' ) } />
			{ error && (
				<Notice status="error" onDismiss={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<RowList>
				{ items.map( ( item ) => (
					<Row
						key={ item.id }
						title={ requestTitle( item ) }
						description={ requestLine( item, now ) }
						actions={
							'waiting' === rowState( item, now ) ? (
								<>
									<Button
										variant="link"
										onClick={ () => setReview( item ) }
									>
										{ __( 'Review', 'saddle' ) }
									</Button>
									{ buttons( item ) }
								</>
							) : null
						}
					/>
				) ) }
			</RowList>

			<Drawer
				open={ !! review }
				onOpenChange={ ( open ) => ! open && setReview( null ) }
				title={ review ? requestTitle( review ) : '' }
				// Mounted while closed too; the kit wants a name either way.
				aria-label={
					review ? undefined : __( 'Review a request', 'saddle' )
				}
				size="md"
			>
				{ review && (
					<div className="saddle-doc saddle-doc--bare">
						{ /* The title already says what the agent asks; the
						     details are the preview as plain rows, with
						     "was → becomes" for a change. */ }
						{ rows.length > 0 && (
							<KeyValueList
								className="saddle-needs-ok__details"
								items={ rows.map( ( r ) => ( {
									label: r.label,
									value:
										'before' in r
											? sprintf(
													/* translators: 1: the value now, 2: the value after the change. */
													__(
														'%1$s → %2$s',
														'saddle'
													),
													r.before ||
														__(
															'(empty)',
															'saddle'
														),
													r.value ||
														__(
															'(empty)',
															'saddle'
														)
											  )
											: r.value,
								} ) ) }
							/>
						) }
						{ 'waiting' === rowState( review, now ) && (
							<div className="saddle-needs-ok__actions">
								{ buttons( review ) }
							</div>
						) }
					</div>
				) }
			</Drawer>
		</section>
	);
}
