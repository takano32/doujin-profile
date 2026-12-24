import { describe, expect, it } from 'vitest';

// PHP の試験 (tests/php/Unit/Shops/RulesTest.php) と同じ表。
import table from '../../../../../tests/fixtures/shops.json';
import { cleanShops, emptyShop, formatTime, padShops, productEdits, productId, productIdFromUrl, readProductId, releaseStates, releaseTime, shopLinks, shopsProblem, upcomingShops } from './shops';

const ctx = { shops: table.definitions, services: table.names, affiliateIds: { fanza: 'ftsf-005', dlsite: 'ftsf2' }, utcOffset: '+09:00' };
const shop = ( service, set = {} ) => ( { ...emptyShop( service ), ...set } );
const seconds = ( text ) => Date.parse( text ) / 1000;

describe( 'PHP と同じ規則', () => {
	it.each( table.states )( '発売前か: $name', ( row ) => {
		const states = releaseStates( row.entries, seconds( row.now ), '+09:00' );
		expect( states.map( ( state ) => state.upcoming ) ).toEqual( row.upcoming );
		expect( states.map( ( state ) => state.at ) ).toEqual( row.at );
	} );

	it.each( table.links )( 'リンク: $name', ( row ) => {
		const links = shopLinks( row.entry, { ...ctx, affiliateIds: { [ row.entry.service ]: row.aid } } );
		expect( links ).toEqual( row.before ? { before: row.before, after: row.after } : null );
	} );

	it.each( table.product_ids )( '商品 ID: $service $input', ( row ) => {
		expect( productId( ctx.shops[ row.service ], row.input ) ).toBe( row.id );
	} );

	it.each( table.product_ids_in_urls )( 'URL の中の商品 ID: $service $id', ( row ) => {
		expect( productIdFromUrl( ctx.shops[ row.service ], row.url ) ).toBe( row.id );
	} );
} );

describe( '時刻', () => {
	it( '入力欄の値 (時差なし) はサイトの時差で読む', () => {
		expect( releaseTime( '2026-12-24T00:00' ) ).toBe( seconds( '2026-12-24T00:00:00+09:00' ) );
		expect( releaseTime( '2026-12-24T00:00:00+09:00', '+00:00' ) ).toBe( seconds( '2026-12-24T00:00:00+09:00' ) );
		expect( releaseTime( '' ) ).toBeNull();
		expect( releaseTime( 'x' ) ).toBeNull();
	} );

	it( '原文の記入例と同じ書き方で出す', () => {
		expect( formatTime( seconds( '2026-12-24T00:00:00+09:00' ) ) ).toBe( '2026年12月24日 0時00分' );
		expect( formatTime( seconds( '2026-12-24T00:05:00+09:00' ), '-05:00' ) ).toBe( '2026年12月23日 10時05分' );
	} );
} );

describe( '画面の一覧', () => {
	it( '番号からリンクを作れる店の欄を、最初から並べる', () => {
		expect( padShops( [], ctx ).map( ( entry ) => entry.service ) ).toEqual( [ 'fanza', 'dlsite' ] );
		expect( padShops( [ shop( 'dlsite' ), shop( 'booth' ) ], ctx ).map( ( entry ) => entry.service ) ).toEqual( [ 'dlsite', 'booth', 'fanza' ] );
	} );

	it( '商品 ID の欄に URL を貼っても番号になる', () => {
		expect( readProductId( ctx.shops.dlsite, 'https://www.dlsite.com/maniax/work/=/product_id/RJ01726121.html' ) ).toBe( 'RJ01726121' );
		expect( readProductId( ctx.shops.dlsite, 'rj01726121' ) ).toBe( 'RJ01726121' );
		expect( readProductId( ctx.shops.dlsite, 'RJ017' ) ).toBe( 'RJ017' );
	} );

	it( '保存するときは、空の欄と使わない項目を落とす', () => {
		expect(
			cleanShops( [ shop( 'fanza' ), shop( 'dlsite', { product_id: 'rj01726121', release_at: '2026-12-24T00:00', state: 'upcoming', url: 'https://x/' } ), shop( 'booth', { url: ' https://b/ ', label: '紙' } ), shop( 'other', { state: 'upcoming' } ) ], ctx )
		).toEqual( [ shop( 'dlsite', { product_id: 'RJ01726121', release_at: '2026-12-24T00:00' } ), shop( 'booth', { url: 'https://b/', label: '紙' } ), shop( 'other', { state: 'upcoming' } ) ] );
	} );
} );

describe( 'shopsProblem', () => {
	it( 'よい入力', () => {
		expect( shopsProblem( [ shop( 'fanza', { product_id: 'd_1' } ), shop( 'dlsite', { product_id: 'RJ01726121', release_at: '2026-12-24T00:00' } ), shop( 'dlsite', { product_id: 'RJ01726121', state: 'released' } ), shop( 'booth', { url: 'https://b/' } ), shop( 'dlsite' ) ], ctx ) ).toBeNull();
		expect( shopsProblem( undefined, ctx ) ).toBeNull();
	} );

	it( '形の違う番号・https でない URL', () => {
		expect( shopsProblem( [ shop( 'fanza', { product_id: 'RJ01726121' } ) ], ctx ) ).toBe( 'FANZA の商品 ID の形が違います (RJ01726121)。例: d_801879' );
		expect( shopsProblem( [ shop( 'booth', { url: 'http://b/' } ) ], ctx ) ).toContain( 'https://' );
	} );

	it( '発売の前後でリンクが変わる店は、日時か状態が要る', () => {
		expect( shopsProblem( [ shop( 'fanza', { product_id: 'd_1', release_at: '2026-12-23T00:00' } ), shop( 'dlsite', { product_id: 'RJ01726121' } ) ], ctx ) ).toBe( 'DLsite の発売日時を入れるか、「予告中」「発売済み」のどちらかを選んでください。' );
	} );
} );

describe( 'productEdits (店から読んだ情報の受け方)', () => {
	const info = { service: 'dlsite', product_id: 'RJ01634826', release_at: '2026-05-30T00:00:00+09:00', title: '題' };

	it( '空の作品には、その店の日時と題を入れる。ほかの店には入れない', () => {
		const edits = productEdits( { title: '', meta: {} }, { ...info, featured_media: 5 }, ctx );
		expect( edits.title ).toBe( '題' );
		expect( edits.featured_media ).toBe( 5 );
		expect( edits.meta.doujin_shops ).toEqual( [ shop( 'fanza' ), shop( 'dlsite', { product_id: 'RJ01634826', release_at: info.release_at } ) ] );
	} );

	it( 'どの店から読んでも同じ', () => {
		const edits = productEdits( { title: '', meta: {} }, { ...info, service: 'fanza', product_id: 'd_1' }, ctx );
		expect( edits.title ).toBe( '題' );
		expect( edits.meta.doujin_shops ).toEqual( [ shop( 'fanza', { product_id: 'd_1', release_at: info.release_at } ), shop( 'dlsite' ) ] );
	} );

	it( '持ち主が入れたものは上書きしない', () => {
		const mine = [ shop( 'dlsite', { product_id: 'rj01634826', state: 'released' } ), shop( 'fanza', { product_id: 'd_1', release_at: '2026-05-29T00:00' } ) ];
		const edits = productEdits( { title: '私の題', meta: { doujin_shops: mine } }, info, ctx );
		expect( edits.title ).toBeUndefined();
		expect( edits.meta.doujin_shops ).toEqual( [ { ...mine[ 0 ], product_id: 'RJ01634826' }, mine[ 1 ] ] );
	} );

	it( '同じ店の別の番号は、別の 1 件として足す', () => {
		const mine = [ shop( 'dlsite', { product_id: 'RJ00000001', state: 'released' } ) ];
		expect( productEdits( { title: 't', meta: { doujin_shops: mine } }, info, ctx ).meta.doujin_shops.map( ( entry ) => entry.product_id ) ).toEqual( [ 'RJ00000001', '', 'RJ01634826' ] );
	} );
} );

describe( 'upcomingShops', () => {
	it( '発売前の店だけの表示名', () => {
		const entries = [ shop( 'fanza', { product_id: 'd_1', release_at: '2026-12-23T00:00:00+09:00' } ), shop( 'dlsite', { product_id: 'RJ01726121', release_at: '2026-12-24T00:00:00+09:00' } ) ];
		expect( upcomingShops( entries, ctx, seconds( '2026-12-23T12:00:00+09:00' ) ) ).toEqual( [ 'DLsite' ] );
		expect( upcomingShops( entries, ctx, seconds( '2026-12-25T00:00:00+09:00' ) ) ).toEqual( [] );
		expect( upcomingShops( undefined, ctx, 0 ) ).toEqual( [] );
	} );
} );
