/**
 * Get Premium's plans (#373): the Saddle account's Free, Pro, Business and
 * Agency, shown by the month and billed once a year, as saddle.to and the
 * account show them. The one place free Saddle names its paid plans
 * (non-negotiable #3, amended 2026-10-23 and 2026-11-02). No React, no
 * network: the prices live here, so a price change needs a Saddle update.
 * Keep prices and words equal to saddle-cloud's `src/shared/plans.ts` and
 * `src/client/components/plan-cards.tsx`, and to the theme's pricing pattern.
 */
import { __, sprintf } from '@wordpress/i18n';

/** Where the plans are compared. */
export const STORE = 'https://saddle.to';

/** The Saddle account, where every plan starts. */
export const CLOUD = 'https://cloud.saddle.to';

/**
 * The account's one door (#434; Cloud's `/start`, its spec 0036) with this
 * site's address filled in: the person signs up or logs in, then lands on
 * Connect a site, and this site shows its own Allow screen. A plain link;
 * Saddle sends nothing to the account.
 *
 * @param {string} home This site's address.
 * @return {string} The link.
 */
export function cloudConnectUrl( home ) {
	const site = String( home || '' ).replace( /\/+$/, '' );
	return site
		? `${ CLOUD }/start?site=${ encodeURIComponent( site ) }`
		: `${ CLOUD }/start`;
}

/**
 * The same door for a paid plan: sign up or log in, then that plan's
 * checkout, so the plan lands on an account that already exists.
 *
 * @param {string} name The plan's name in the account: pro, business or agency.
 * @return {string} The link.
 */
export function cloudPlanUrl( name ) {
	return `${ CLOUD }/start?plan=${ encodeURIComponent( name ) }`;
}

/**
 * Whether Saddle Cloud is connected to this site already: a row from GET
 * /connections that Saddle recognised as Cloud (Saddle_Connection_Apps). The
 * offers stop then.
 *
 * @param {Object[]} rows `connections`.
 * @return {boolean} Connected.
 */
export function connectedToCloud( rows ) {
	return ( rows || [] ).some( ( row ) => 'saddle-cloud' === row.app );
}

/**
 * The plans, smallest first: each paid one includes the one before it.
 * `year` is what is billed once a year, in US dollars; the card shows it by
 * the month. `key` is also the plan's name in the account's `/start?plan=`
 * link (#434). `items` are the account's own words for what a plan adds. The
 * limits every paid plan shares are on saddle.to's help page, not here.
 *
 * @return {Array<Object>} Plans.
 */
function plans() {
	return [
		{
			key: 'free',
			name: __( 'Free', 'saddle' ),
			year: 0,
			items: [
				__( '1 site in your Saddle account', 'saddle' ),
				__( 'The free Saddle plugins', 'saddle' ),
			],
		},
		{
			key: 'pro',
			name: __( 'Pro', 'saddle' ),
			year: 96,
			items: [
				__( 'All your sites, your own or your clients’', 'saddle' ),
				__( 'Saddle Pro for Divi 5 and WooCommerce', 'saddle' ),
				__( 'Keyword ideas and Google rankings', 'saddle' ),
				__( 'Updates and uptime alerts', 'saddle' ),
			],
		},
		{
			key: 'business',
			name: __( 'Business', 'saddle' ),
			year: 228,
			recommended: true,
			items: [
				__( 'Everything in Pro', 'saddle' ),
				__(
					'4 articles a month, researched, written and fact checked',
					'saddle'
				),
				__( 'Each one a draft on your site the next day', 'saddle' ),
			],
		},
		{
			key: 'agency',
			name: __( 'Agency', 'saddle' ),
			year: 588,
			items: [
				__( 'Everything in Business', 'saddle' ),
				__( '12 articles a month', 'saddle' ),
				__( 'Shared between any of your sites', 'saddle' ),
			],
		},
	];
}

/**
 * The plan cards: the price by the month, the line under it with the bill,
 * the button (each through the Saddle account's `/start`: Free's with this
 * site filled in, the others to their checkout), and what the plan adds.
 *
 * @param {string} home This site's address, for Free's link.
 * @return {Array<Object>} `{ key, name, monthly, billed, href, buy, items,
 *         recommended }`, smallest plan first.
 */
export function planCards( home = '' ) {
	return plans().map( ( p ) => {
		const free = 0 === p.year;
		return {
			key: p.key,
			name: p.name,
			monthly: p.year / 12,
			billed: free
				? __( 'No card needed', 'saddle' )
				: sprintf(
						/* translators: %s: the price of a year, such as $228. */
						__( '%s billed once a year', 'saddle' ),
						price( p.year )
				  ),
			href: free ? cloudConnectUrl( home ) : cloudPlanUrl( p.key ),
			buy: free
				? __( 'Start free', 'saddle' )
				: sprintf(
						/* translators: %s: a plan's name, such as Pro. */
						__( 'Choose %s', 'saddle' ),
						p.name
				  ),
			items: p.items,
			recommended: !! p.recommended,
		};
	} );
}

/**
 * Get Premium's short answers, under the cards: the four questions people
 * ask before they choose.
 *
 * @return {Array<{q:string,a:string}>} Questions and answers.
 */
export function questions() {
	return [
		{
			q: __( 'Do I need a plan?', 'saddle' ),
			a: __(
				'No. The plugin is free on every site, and a Saddle account is free for one.',
				'saddle'
			),
		},
		{
			q: __( 'What counts as one article?', 'saddle' ),
			a: __(
				'One finished article, short or long. A refresh of an old post is one too. An article Saddle does not finish is free. Articles you do not use move to the next month, once.',
				'saddle'
			),
		},
		{
			q: __( 'Can I read an article before it goes live?', 'saddle' ),
			a: __(
				'Yes. Saddle saves each article as a draft on your site. You read it, change what you like and publish it yourself.',
				'saddle'
			),
		},
		{
			q: __( 'I have Go, Ultimate or Lifetime', 'saddle' ),
			a: __(
				'You keep it, with everything it came with. Go, Ultimate and the older Pro renew at their old price. Lifetime never renews.',
				'saddle'
			),
		},
	];
}

/**
 * A price in US dollars, whole when it is whole: "$19", "$8.50".
 *
 * @param {number} usd Dollars.
 * @return {string} Price.
 */
export function price( usd ) {
	const amount = Number.isInteger( usd ) ? String( usd ) : usd.toFixed( 2 );
	return sprintf(
		/* translators: %s: an amount in US dollars, such as 19. */
		__( '$%s', 'saddle' ),
		amount
	);
}
