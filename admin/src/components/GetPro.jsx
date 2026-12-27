/**
 * Saddle → Get Premium (#373, Get Pro until 2026-11-02): the Saddle
 * account's Free, Pro, Business and Agency plans, after saddle.to's pricing
 * page.
 *
 * A heading and one line. Then the plans as four even columns whose rows
 * line up (subgrid), each a plain white block (#502, Phase 1 step 14: no
 * icon tiles, no pink wash or shadow): the plan's name, the price by the
 * month, the bill for the year under it, the button (each through the
 * Saddle account's `/start`, #434: Free's with this site filled in, the
 * others to their checkout), then what it adds. Business is marked
 * Recommended and its button is the page's one primary button; the others
 * are secondary. Then the money-back line and the short answers. Every
 * button opens a new tab; the page sends nothing.
 *
 * The one place free Saddle names its paid plans (non-negotiable #3,
 * amended 2026-10-23 and 2026-11-02). Saddle shows it only while Saddle Pro
 * is not installed (`Saddle_Modules::offers_pro()`), and no agent is told
 * about it.
 */
import { Badge, Button, VisuallyHidden } from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { icons } from '../icons/kit';
import { saddleData } from '../api';
import { STORE, planCards, price, questions } from '../get-pro-logic';

// Said once for every link that leaves the page.
const NEW_TAB = __( '(opens in a new tab)', 'saddle' );

/**
 * One plan, as a column of the table.
 *
 * @param {Object} props
 * @param {Object} props.plan From planCards().
 */
function Plan( { plan } ) {
	const id = `saddle-plan-${ plan.key }`;
	return (
		<section className="saddle-plan" aria-labelledby={ id }>
			<div className="saddle-plan__head">
				<h2 className="saddle-plan__title" id={ id }>
					{ plan.name }
				</h2>
				{ plan.recommended && (
					<Badge tone="accent">
						{ __( 'Recommended', 'saddle' ) }
					</Badge>
				) }
			</div>

			<p className="saddle-plan__price">
				<span className="saddle-plan__amount">
					{ price( plan.monthly ) }
				</span>{ ' ' }
				<span className="saddle-plan__per">
					{ __( 'a month', 'saddle' ) }
				</span>
			</p>

			<p className="saddle-plan__billed">{ plan.billed }</p>

			<Button
				className="saddle-plan__buy"
				variant={ plan.recommended ? 'primary' : 'secondary' }
				href={ plan.href }
				target="_blank"
				rel="noopener noreferrer"
			>
				{ plan.buy }
				<VisuallyHidden>{ ` ${ NEW_TAB }` }</VisuallyHidden>
			</Button>

			<ul className="saddle-plan__items">
				{ plan.items.map( ( item ) => (
					<li key={ item }>
						<icons.Check
							size={ 16 }
							className="saddle-plan__tick"
						/>
						{ item }
					</li>
				) ) }
			</ul>
		</section>
	);
}

export default function GetPro() {
	const plans = planCards( saddleData.homeUrl );

	return (
		<div className="saddle-plans">
			<div className="saddle-plans__intro">
				<h2 className="saddle-plans__title">
					{ __(
						'Articles, SEO and updates for every site',
						'saddle'
					) }
				</h2>
				<p className="saddle-plans__lede">
					{ __(
						'Saddle is free and stays free. A paid plan is one price for all your sites.',
						'saddle'
					) }
				</p>
			</div>

			<div className="saddle-plans__table">
				{ plans.map( ( plan ) => (
					<Plan key={ plan.key } plan={ plan } />
				) ) }
			</div>

			<p className="saddle-plans__refund">
				<icons.ShieldCheck size={ 16 } />
				{ __(
					'7-day money-back guarantee on every paid plan',
					'saddle'
				) }
			</p>

			<section className="saddle-plans__faq">
				<h2 className="saddle-plans__faq-title">
					{ __( 'Questions', 'saddle' ) }
				</h2>
				<dl className="saddle-plans__answers">
					{ questions().map( ( item ) => (
						<div key={ item.q } className="saddle-plans__answer">
							<dt>{ item.q }</dt>
							<dd>{ item.a }</dd>
						</div>
					) ) }
				</dl>
				<a
					className="saddle-plans__compare"
					href={ `${ STORE }/pricing/` }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ __( 'Compare the plans on saddle.to', 'saddle' ) }
					<VisuallyHidden>{ ` ${ NEW_TAB }` }</VisuallyHidden>
				</a>
			</section>
		</div>
	);
}
