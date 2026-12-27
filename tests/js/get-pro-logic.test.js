/**
 * Get Premium's plans (#373): the prices saddle.to and the Saddle account
 * show, where each button goes, the words the page must never say, and when
 * the account's offers stop. Keep equal to saddle-cloud's
 * src/shared/plans.ts.
 */
import {
	cloudConnectUrl,
	connectedToCloud,
	planCards,
	price,
	questions,
} from '../../admin/src/get-pro-logic';

describe( 'plan cards', () => {
	it( 'shows the price by the month with the yearly bill under it, Free first', () => {
		expect(
			planCards().map( ( c ) => [
				c.key,
				c.name,
				price( c.monthly ),
				c.billed,
			] )
		).toEqual( [
			[ 'free', 'Free', '$0', 'No card needed' ],
			[ 'pro', 'Pro', '$8', '$96 billed once a year' ],
			[ 'business', 'Business', '$19', '$228 billed once a year' ],
			[ 'agency', 'Agency', '$49', '$588 billed once a year' ],
		] );
	} );

	it( 'sends every plan through the account: Free with this site, the rest to their checkout', () => {
		expect(
			planCards( 'https://example.com/' ).map( ( c ) => [
				c.href,
				c.buy,
			] )
		).toEqual( [
			[
				'https://cloud.saddle.to/start?site=https%3A%2F%2Fexample.com',
				'Start free',
			],
			[ 'https://cloud.saddle.to/start?plan=pro', 'Choose Pro' ],
			[
				'https://cloud.saddle.to/start?plan=business',
				'Choose Business',
			],
			[ 'https://cloud.saddle.to/start?plan=agency', 'Choose Agency' ],
		] );
	} );

	it( 'recommends Business alone', () => {
		expect(
			planCards()
				.filter( ( c ) => c.recommended )
				.map( ( c ) => c.key )
		).toEqual( [ 'business' ] );
	} );

	it( 'says how many articles a month each plan writes', () => {
		const articles = Object.fromEntries(
			planCards().map( ( c ) => [
				c.key,
				Number(
					/(\d+) articles a month/.exec(
						c.items.join( '\n' )
					)?.[ 1 ] || 0
				),
			] )
		);
		expect( articles ).toEqual( {
			free: 0,
			pro: 0,
			business: 4,
			agency: 12,
		} );
	} );

	it( 'names no plan off sale and no limit on a card', () => {
		const words = JSON.stringify(
			planCards().map( ( { name, billed, buy, items } ) => [
				name,
				billed,
				buy,
				items,
			] )
		);
		expect( words ).not.toMatch(
			/\bGo\b|Ultimate|Lifetime|Reach|credits|calls|screenshots|Up to|Unlimited/i
		);
	} );

	it( 'never says an article publishes itself', () => {
		const words = JSON.stringify( [ planCards(), questions() ] );
		expect( words ).not.toMatch( /publishes|published for you|autopilot/i );
		expect( words ).toMatch( /draft/ );
	} );
} );

describe( 'questions', () => {
	it( 'tells people on a plan off sale that they keep it', () => {
		const answer = questions().find( ( item ) =>
			/Lifetime/.test( item.q )
		).a;
		expect( answer ).toMatch( /You keep it/ );
		expect( answer ).toMatch( /Go, Ultimate and the older Pro renew/ );
	} );

	it( 'carries no money amount beside the plans’ prices', () => {
		expect( JSON.stringify( questions() ) ).not.toMatch( /\$\d/ );
	} );
} );

describe( 'Saddle Cloud', () => {
	it( 'links to the account door with the address, or without one', () => {
		expect( cloudConnectUrl( 'https://shop.example.com/blog/' ) ).toBe(
			'https://cloud.saddle.to/start?site=https%3A%2F%2Fshop.example.com%2Fblog'
		);
		expect( cloudConnectUrl( '' ) ).toBe( 'https://cloud.saddle.to/start' );
	} );

	it( 'stops offering itself once a connection is Saddle Cloud', () => {
		expect( connectedToCloud( [ { app: 'claude' } ] ) ).toBe( false );
		expect(
			connectedToCloud( [ { app: 'claude' }, { app: 'saddle-cloud' } ] )
		).toBe( true );
		expect( connectedToCloud( undefined ) ).toBe( false );
	} );
} );

describe( 'price', () => {
	it( 'says a whole price without cents, and cents when there are some', () => {
		expect( price( 19 ) ).toBe( '$19' );
		expect( price( 8.5 ) ).toBe( '$8.50' );
	} );
} );
