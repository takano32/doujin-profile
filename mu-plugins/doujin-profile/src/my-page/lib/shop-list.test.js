import { describe, expect, it } from 'vitest';

// PHP の試験 (tests/php/Unit/Domain/RulesTest.php) と同じ表。
import table from '../../../../../tests/fixtures/domain.json';
import { idFromUrl, normalizeId } from './id-format';
import { cleanShopList, emptyShop, formatTime, padShopList, productEdits, productIdPatch, releaseTime, shopKeys, shopLinks, shopListProblem, shopStatuses, upcomingShopNames } from './shop-list';

const ctx = { definitions: table.shop_definitions, affiliateIds: { fanza: 'ftsf-005', dlsite: 'ftsf2' } };
const shop = ( key, set = {} ) => ( { ...emptyShop( key ), ...set } );
const seconds = ( text ) => Date.parse( text ) / 1000;
const READ = { release_at: '2026-05-30T00:00:00+09:00', release_at_auto: true };

describe( 'PHP と同じ決まり', () => {
	it.each( table.statuses )( '状態: $name', ( row ) => {
		const statuses = shopStatuses( row.shops, seconds( row.now ), ctx );
		expect( statuses.map( ( status ) => status.upcoming ) ).toEqual( row.upcoming );
		expect( statuses.map( ( status ) => status.changesAt ) ).toEqual( row.changes );
	} );

	it.each( table.links )( '販売リンク: $name', ( row ) => {
		const links = shopLinks( row.shop, { ...ctx, affiliateIds: { [ row.shop.shop ]: row.affiliate_id } } );
		expect( links ).toEqual( row.upcoming ? { upcoming: row.upcoming, released: row.released } : null );
	} );

	it.each( table.product_ids )( '商品 ID: $shop $input', ( row ) => {
		expect( normalizeId( ctx.definitions[ row.shop ].productId, row.input ) ).toBe( row.product_id );
	} );

	it.each( table.product_ids_in_urls )( 'URL の中の商品 ID: $shop $product_id', ( row ) => {
		expect( idFromUrl( ctx.definitions[ row.shop ].productId, row.url ) ).toBe( row.product_id );
	} );

	it.each( table.circle_pages )( 'サークルページの URL の中のサークル ID: $shop', ( row ) => {
		expect( idFromUrl( ctx.definitions[ row.shop ].circleId, row.url ) ).toBe( row.circle_id );
	} );
} );

describe( '時刻は日本時間', () => {
	it( '入力欄の値 (時差なし) も日本時間で読む', () => {
		expect( releaseTime( '2026-12-24T00:00' ) ).toBe( seconds( '2026-12-24T00:00:00+09:00' ) );
		expect( releaseTime( '2026-12-23T15:00:00Z' ) ).toBe( seconds( '2026-12-24T00:00:00+09:00' ) );
		expect( releaseTime( '' ) ).toBeNull();
		expect( releaseTime( 'x' ) ).toBeNull();
	} );

	it( '原文の記入例と同じ書き方で出す', () => {
		expect( formatTime( seconds( '2026-12-24T00:00:00+09:00' ) ) ).toBe( '2026年12月24日 0時00分' );
	} );
} );

describe( '画面の一覧', () => {
	it( '商品 ID からリンクを作れる販売サイトの欄を、最初から並べる', () => {
		expect( padShopList( [], ctx ).map( ( entry ) => entry.shop ) ).toEqual( [ 'fanza', 'dlsite' ] );
		expect( padShopList( [ shop( 'dlsite' ), shop( 'booth' ) ], ctx ).map( ( entry ) => entry.shop ) ).toEqual( [ 'dlsite', 'booth', 'fanza' ] );
	} );

	it( '名札は位置に依らない', () => {
		expect( shopKeys( [ shop( 'fanza' ), shop( 'dlsite' ), shop( 'fanza' ) ] ) ).toEqual( [ 'fanza-1', 'dlsite-1', 'fanza-2' ] );
		expect( shopKeys( [ shop( 'dlsite' ), shop( 'fanza' ) ] ) ).toEqual( [ 'dlsite-1', 'fanza-1' ] );
	} );

	it( '保存するときは、空の欄と使わない項目を落とす', () => {
		expect(
			cleanShopList( [ shop( 'fanza' ), shop( 'dlsite', { product_id: 'rj01726121', release_at: '2026-12-24T00:00', status_without_date: 'upcoming', url: 'https://x/' } ), shop( 'booth', { url: ' https://b/ ', label: '紙', release_at_auto: true } ), shop( 'other', { status_without_date: 'upcoming' } ) ], ctx )
		).toEqual( [ shop( 'dlsite', { product_id: 'RJ01726121', release_at: '2026-12-24T00:00' } ), shop( 'booth', { url: 'https://b/', label: '紙' } ), shop( 'other', { status_without_date: 'upcoming' } ) ] );
	} );

	it( '販売サイトの定義が届いていなくても、保存済みの商品 ID を消さない', () => {
		const saved = shop( 'fanza', { product_id: 'd_801879' } );
		expect( cleanShopList( [ saved ], { definitions: {}, affiliateIds: {} } ) ).toEqual( [ saved ] );
	} );
} );

describe( 'productIdPatch', () => {
	it( 'URL を貼っても番号になる', () => {
		expect( productIdPatch( shop( 'dlsite' ), 'https://www.dlsite.com/maniax/work/=/product_id/RJ01726121.html', ctx ) ).toEqual( { product_id: 'RJ01726121' } );
		expect( productIdPatch( shop( 'dlsite' ), 'RJ017', ctx ) ).toEqual( { product_id: 'RJ017' } );
	} );

	it( '番号が変わったら、前の番号で読んだ日時を消す。手で入れた日時は残す', () => {
		expect( productIdPatch( shop( 'dlsite', { product_id: 'RJ017261', ...READ } ), 'RJ0172612', ctx ) ).toEqual( { product_id: 'RJ0172612', release_at: '', release_at_auto: false } );
		expect( productIdPatch( shop( 'dlsite', { product_id: 'RJ017261', release_at: '2026-01-01T00:00' } ), 'RJ0172612', ctx ) ).toEqual( { product_id: 'RJ0172612' } );
		expect( productIdPatch( shop( 'dlsite', { product_id: 'RJ01726121', ...READ } ), 'rj01726121', ctx ) ).toEqual( { product_id: 'RJ01726121' } );
	} );
} );

describe( 'shopListProblem', () => {
	it( 'よい入力 (日時の無い DLsite も、販売サイトで分かるまで予告中とみなすのでよい)', () => {
		expect( shopListProblem( [ shop( 'fanza', { product_id: 'd_1' } ), shop( 'dlsite', { product_id: 'RJ01726121' } ), shop( 'dlsite', { product_id: 'RJ01726122', status_without_date: 'released' } ), shop( 'booth', { url: 'https://b/' } ), shop( 'dlsite' ), shop( 'fanza' ) ], ctx ) ).toBeNull();
		expect( shopListProblem( undefined, ctx ) ).toBeNull();
	} );

	it.each( [
		[ '形の違う番号', [ shop( 'fanza', { product_id: 'RJ01726121' } ) ], 'FANZA の商品 ID の形が違います (RJ01726121)。例: d_801879' ],
		[ 'https でない URL', [ shop( 'booth', { url: 'http://b/' } ) ], 'BOOTH の URL を確かめてください (http://b/)。https:// から始まり、空白や引用符などの入らないものを入れます。' ],
		[ '桁の多い年', [ shop( 'fanza', { product_id: 'd_1', release_at: '20261-12-24T00:00' } ) ], 'FANZA の発売日時を確かめてください (年は 4 けた)。' ],
		[ '同じ販売先が 2 件', [ shop( 'dlsite', { product_id: 'RJ01726121' } ), shop( 'dlsite', { product_id: 'rj01726121' } ) ], 'DLsite の同じ販売先が 2 件あります (RJ01726121)。' ],
	] )( '%s', ( _, entries, text ) => {
		expect( shopListProblem( entries, ctx ) ).toBe( text );
	} );
} );

describe( 'productEdits (販売サイトから読んだ情報の受け方)', () => {
	const info = { shop: 'dlsite', product_id: 'RJ01634826', release_at: READ.release_at, title: '題' };
	const work = ( list, title = '' ) => ( { title, meta: { doujin_profile_shops: list } } );

	it( 'その販売先の日時と、作品の題を入れる。ほかの販売先には入れない', () => {
		const { edits, matched } = productEdits( work( [ shop( 'fanza' ), shop( 'dlsite', { product_id: 'rj01634826' } ) ] ), info, ctx );
		expect( matched ).toBe( true );
		expect( edits.title ).toBe( '題' );
		expect( edits.meta.doujin_profile_shops ).toEqual( [ shop( 'fanza' ), shop( 'dlsite', { product_id: 'RJ01634826', ...READ } ) ] );
	} );

	it( 'どの販売サイトから読んでも同じ', () => {
		const { edits } = productEdits( work( [ shop( 'fanza', { product_id: 'd_1' } ) ] ), { ...info, shop: 'fanza', product_id: 'd_1' }, ctx );
		expect( edits.title ).toBe( '題' );
		expect( edits.meta.doujin_profile_shops ).toEqual( [ shop( 'fanza', { product_id: 'd_1', ...READ } ), shop( 'dlsite' ) ] );
	} );

	it( '持ち主が入れたものは変えない', () => {
		for ( const mine of [ { status_without_date: 'released' }, { release_at: '2026-05-29T00:00' } ] ) {
			expect( productEdits( work( [ shop( 'dlsite', { product_id: 'RJ01634826', ...mine } ) ], '私の題' ), info, ctx ).edits ).toEqual( {} );
		}
	} );

	it( '前に読んで入れたものと、日時なしの予告中は、読み直したら替える', () => {
		const old = productEdits( work( [ shop( 'dlsite', { product_id: 'RJ01634826', release_at: '2007-01-01T00:00:00+09:00', release_at_auto: true } ) ], '別の作品の題' ), info, ctx, '別の作品の題' ).edits;
		expect( old.title ).toBe( '題' );
		expect( old.meta.doujin_profile_shops[ 0 ].release_at ).toBe( READ.release_at );
		const soon = productEdits( work( [ shop( 'dlsite', { product_id: 'RJ01634826', status_without_date: 'upcoming' } ) ] ), info, ctx ).edits;
		expect( soon.meta.doujin_profile_shops[ 0 ] ).toEqual( shop( 'dlsite', { product_id: 'RJ01634826', ...READ } ) );
	} );

	it( '販売サイトで日付が決まっていなければ、日時なしの予告中にする (持ち主が選んだ「発売済み」は変えない)', () => {
		const undecided = { ...info, shop: 'fanza', product_id: 'd_1', release_at: '', undecided: true };
		const read = ( set ) => productEdits( work( [ shop( 'fanza', { product_id: 'd_1', ...set } ) ], '題' ), undecided, ctx ).edits;
		for ( const set of [ {}, READ ] ) {
			expect( read( set ).meta.doujin_profile_shops[ 0 ] ).toEqual( shop( 'fanza', { product_id: 'd_1', status_without_date: 'upcoming' } ) );
		}
		expect( read( { status_without_date: 'released' } ) ).toEqual( {} );
		expect( read( { release_at: '2099-01-01T00:00' } ) ).toEqual( {} );
	} );

	it( '待つあいだに番号が変わっていたら、パッケージ画像だけを受ける', () => {
		expect( productEdits( work( [ shop( 'dlsite', { product_id: 'RJ01726121' } ) ] ), { ...info, featured_media: 5 }, ctx ) ).toEqual( { edits: { featured_media: 5 }, matched: false } );
	} );
} );

describe( 'upcomingShopNames', () => {
	it( '予告中の販売サイトの名前。画面用に足した空の欄は数えない', () => {
		const list = [ shop( 'fanza', { product_id: 'd_1', release_at: '2026-12-23T00:00:00+09:00' } ), shop( 'dlsite', { product_id: 'RJ01726121', release_at: '2026-12-24T00:00:00+09:00' } ) ];
		expect( upcomingShopNames( list, ctx, seconds( '2026-12-23T12:00:00+09:00' ) ) ).toEqual( [ 'DLsite' ] );
		expect( upcomingShopNames( list, ctx, seconds( '2026-12-25T00:00:00+09:00' ) ) ).toEqual( [] );
		expect( upcomingShopNames( padShopList( [ list[ 0 ] ], ctx ), ctx, 0 ) ).toEqual( [ 'FANZA' ] );
		expect( upcomingShopNames( undefined, ctx, 0 ) ).toEqual( [] );
	} );
} );
