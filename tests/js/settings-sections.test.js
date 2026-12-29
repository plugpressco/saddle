/**
 * Settings' sidebar (#517): which sections it lists, in which order, and
 * which one an address opens.
 */
import {
	openSection,
	settingsSections,
} from '../../admin/src/settings-sections';

const CORE = [
	{ key: 'integrations', label: 'Integrations', icon: 'plug-type-a' },
	{ key: 'memory', label: 'Memory', icon: 'brain' },
	{ key: 'check', label: 'Connection check', icon: 'activity' },
];
const License = () => null;
const Extra = () => null;

describe( 'settingsSections', () => {
	it( 'lists Saddle’s sections alone when no add-on adds one', () => {
		expect(
			settingsSections( CORE, [], [] ).map( ( s ) => s.key )
		).toEqual( [ 'integrations', 'memory', 'check' ] );
	} );

	it( 'puts the add-ons’ sections after the first, cards before tabs', () => {
		const list = settingsSections(
			CORE,
			[
				{
					id: 'saddle-pro-license',
					title: 'Saddle Pro license',
					Component: License,
				},
			],
			[ { id: 'extra', label: 'Extra', Component: Extra } ]
		);
		expect( list.map( ( s ) => s.key ) ).toEqual( [
			'integrations',
			'saddle-pro-license',
			'extra',
			'memory',
			'check',
		] );
		expect( list[ 1 ] ).toMatchObject( {
			label: 'Saddle Pro license',
			kind: 'card',
			icon: 'settings',
		} );
		expect( list[ 1 ].source.Component ).toBe( License );
		expect( list[ 2 ].kind ).toBe( 'tab' );
		expect( list[ 0 ].kind ).toBe( 'core' );
	} );

	it( 'takes a card’s label when it has no title, and its own icon', () => {
		const [ , card ] = settingsSections(
			CORE,
			[
				{
					id: 'a',
					label: 'Label only',
					icon: 'key',
					Component: License,
				},
			],
			[]
		);
		expect( card ).toMatchObject( { label: 'Label only', icon: 'key' } );
	} );

	it( 'names a card that gives no name after its id', () => {
		// What Saddle Pro 1.7.0 registers for its licence.
		const [ , card, other ] = settingsSections(
			CORE,
			[
				{ id: 'license', order: 10, Component: License },
				{ id: 'my-add_on', Component: Extra },
			],
			[]
		);
		expect( card ).toMatchObject( { key: 'license', label: 'License' } );
		expect( other.label ).toBe( 'My add on' );
	} );

	it( 'keeps a key once, and leaves out one with no id', () => {
		const list = settingsSections(
			CORE,
			[
				{
					id: 'memory',
					title: 'Not Saddle’s memory',
					Component: License,
				},
				{ id: '', title: 'No id', Component: License },
				{ id: 'Odd Id!', title: 'Odd', Component: License },
			],
			[]
		);
		expect( list.map( ( s ) => s.key ) ).toEqual( [
			'integrations',
			'memory',
			'oddid',
			'check',
		] );
		expect( list[ 1 ].kind ).toBe( 'card' );
	} );

	it( 'keys a section by the address name it gives, else its id', () => {
		const list = settingsSections(
			CORE,
			[
				{
					id: 'license',
					section: 'my-addon',
					title: 'License',
					Component: License,
				},
			],
			[ { id: 'extra', section: 'extra-page', label: 'Extra' } ]
		);
		expect( list.map( ( s ) => s.key ) ).toEqual( [
			'integrations',
			'my-addon',
			'extra-page',
			'memory',
			'check',
		] );
		expect( openSection( list, 'my-addon' ) ).toBe( 'my-addon' );
		expect( openSection( list, 'license' ) ).toBe( 'integrations' );
	} );

	it( 'copes with nothing at all', () => {
		expect( settingsSections( null, null, null ) ).toEqual( [] );
	} );
} );

describe( 'openSection', () => {
	const list = settingsSections( CORE, [], [] );

	it( 'opens the section the address names', () => {
		expect( openSection( list, 'memory' ) ).toBe( 'memory' );
		expect( openSection( list, 'check' ) ).toBe( 'check' );
	} );

	it( 'opens the first for no name or an unknown one', () => {
		expect( openSection( list, '' ) ).toBe( 'integrations' );
		expect( openSection( list, undefined ) ).toBe( 'integrations' );
		expect( openSection( list, 'nope' ) ).toBe( 'integrations' );
	} );

	it( 'sends the old Services and Accounts addresses to Integrations', () => {
		expect( openSection( list, 'services' ) ).toBe( 'integrations' );
		expect( openSection( list, 'accounts' ) ).toBe( 'integrations' );
	} );

	it( 'opens nothing when there is no section', () => {
		expect( openSection( [], 'memory' ) ).toBe( '' );
	} );
} );
