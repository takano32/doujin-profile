/**
 * 作品の販売先の一覧 (メタ doujin_profile_shops) の決まり (docs/domain.md §3)。どの販売サイトも同じ形の 1 件で、名前では分岐しない。
 *
 * 販売サイトごとの違い (番号の形・URL のひな形) は PHP の lib/Parts/ShopDefinition.php が持ち、data.shopDefinitions として届く。
 * 状態とリンクの決まりは、公開側 (lib/Domain/ShopList.php・Shop.php) と同じ。両方を tests/fixtures/domain.json で試験する。
 *
 * ctx = { definitions: 販売サイトのキー → 定義, affiliateIds: 販売サイトのキー → アフィリエイト ID }
 */

import { normalizeId, readId } from './id-format';
import { isHttpsUrl, urlProblem } from './url';

const OTHER = 'other';

// 発売日時は日本時間 (サイトやブラウザの設定には依らない)。
const JAPAN_OFFSET = 9 * 60 * 60;

/**
 * 空の 1 件。
 *
 * @param {string} shop 販売サイト。
 * @return {Object}
 */
export function emptyShop( shop = OTHER ) {
	return { shop, product_id: '', release_at: '', release_at_auto: false, status_without_date: '', url: '', label: '', sponsored: false };
}

/**
 * 商品 ID (形が違えば空)。定義が画面に届いていないときは、消さずにそのまま返す (検査はサーバがもう一度する)。
 *
 * @param {Object} entry 販売先。
 * @param {Object} ctx   このファイルの先頭。
 * @return {string}
 */
export function productIdOf( entry, ctx ) {
	const definition = ctx.definitions[ entry.shop ];
	if ( ! definition ) {
		return String( entry.product_id || '' ).trim();
	}
	return definition.productId ? normalizeId( definition.productId, entry.product_id ) : '';
}

/**
 * 予告ページのある販売サイトの商品か (発売の前後でリンクが変わる)。
 *
 * @param {Object} entry 販売先。
 * @param {Object} ctx   このファイルの先頭。
 * @return {boolean}
 */
export function hasAnnouncePage( entry, ctx ) {
	const definition = ctx.definitions[ entry.shop ];
	return !! ( definition && definition.announcePage && productIdOf( entry, ctx ) );
}

/**
 * 販売リンク (予告中と発売済み)。
 *
 * @param {Object} entry 販売先。
 * @param {Object} ctx   このファイルの先頭。
 * @return {{ upcoming: Object, released: Object }|null} 商品 ID も URL も無ければ null。
 */
export function shopLinks( entry, ctx ) {
	const definition = ctx.definitions[ entry.shop ] || { calledInText: '販売サイト' };
	const text = `${ definition.calledInText }で見る`;
	const id = definition.productId ? productIdOf( entry, ctx ) : '';
	if ( ! id ) {
		const link = entry.url ? { url: entry.url, text: entry.label || text, sponsored: !! entry.sponsored } : null;
		return link && { upcoming: link, released: link };
	}
	const aid = ( ctx.affiliateIds && ctx.affiliateIds[ entry.shop ] ) || '';
	const fill = ( template ) => template.replaceAll( '{id}', id ).replaceAll( '{aid}', aid );
	const released = { url: fill( aid ? definition.affiliateLink : definition.productPage ), text, sponsored: !! aid };
	return {
		upcoming: definition.announcePage ? { url: fill( definition.announcePage ), text: `${ definition.calledInText }で予告を見る`, sponsored: false } : released,
		released,
	};
}

/**
 * 発売日時を UNIX 時刻 (秒) にする。時差の無い値 (入力欄) は日本時間で読む。
 *
 * @param {string} value ISO 8601 か、入力欄の値 (2026-12-24T00:00)。
 * @return {number|null}
 */
export function releaseTime( value ) {
	const text = String( value || '' );
	const time = Date.parse( /(Z|[+-]\d{2}:?\d{2})$/.test( text ) ? text : `${ text }+09:00` );
	return text && ! Number.isNaN( time ) ? Math.floor( time / 1000 ) : null;
}

/**
 * それぞれの販売先の、いまの状態と、いつ発売済みに替わるか (docs/domain.md §3.1)。
 *
 * @param {Array}  entries 販売先。
 * @param {number} now     今 (秒)。
 * @param {Object} ctx     このファイルの先頭。
 * @return {Array<{ upcoming: boolean, changesAt: number|null }>}
 */
export function shopStatuses( entries, now, ctx ) {
	const own = entries.map( ( entry ) => {
		const at = releaseTime( entry.release_at );
		if ( at !== null ) {
			return { upcoming: at > now, changesAt: at > now ? at : null };
		}
		return entry.status_without_date ? { upcoming: entry.status_without_date === 'upcoming', changesAt: null } : null;
	} );
	const known = own.filter( Boolean );
	const times = known.map( ( status ) => status.changesAt ).filter( Boolean );
	const others = known.length > 0 && known.every( ( status ) => status.upcoming );
	return own.map( ( status, i ) => {
		if ( status ) {
			return status;
		}
		if ( hasAnnouncePage( entries[ i ], ctx ) ) {
			return { upcoming: true, changesAt: null }; // 自分の日時が分かるまで。
		}
		return { upcoming: others, changesAt: others && times.length ? Math.min( ...times ) : null };
	} );
}

/**
 * 時刻の表記 (日本時間で「2026年12月24日 0時00分」)。
 *
 * @param {number} at UNIX 時刻 (秒)。
 * @return {string}
 */
export function formatTime( at ) {
	const date = new Date( ( at + JAPAN_OFFSET ) * 1000 );
	return `${ date.getUTCFullYear() }年${ date.getUTCMonth() + 1 }月${ date.getUTCDate() }日 ${ date.getUTCHours() }時${ String( date.getUTCMinutes() ).padStart( 2, '0' ) }分`;
}

/**
 * 画面に並べる販売先: いまの一覧に、商品 ID からリンクを作れる販売サイトの空の欄を足したもの (よく使う所を最初から出しておく)。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {Array}
 */
export function padShopList( entries, ctx ) {
	const list = Array.isArray( entries ) ? entries : [];
	const missing = Object.keys( ctx.definitions ).filter( ( shop ) => ctx.definitions[ shop ].productId && ! list.some( ( entry ) => entry.shop === shop ) );
	return [ ...list, ...missing.map( emptyShop ) ];
}

/**
 * 並べた欄の名札 (React の key)。位置ではなく「その販売サイトの何件目か」なので、並べ替えても欄が作り直されない。
 *
 * @param {Array} entries 販売先。
 * @return {string[]}
 */
export function shopKeys( entries ) {
	const seen = {};
	return entries.map( ( { shop } ) => {
		seen[ shop ] = ( seen[ shop ] || 0 ) + 1;
		return `${ shop }-${ seen[ shop ] }`;
	} );
}

/**
 * 保存する形にする: 何も入っていない欄を落とし、使わない項目を空にする。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {Array}
 */
export function cleanShopList( entries, ctx ) {
	return ( entries || [] )
		.map( ( entry ) => {
			const id = productIdOf( entry, ctx );
			const url = id ? '' : String( entry.url || '' ).trim();
			return {
				...emptyShop( entry.shop ),
				product_id: id,
				release_at: entry.release_at || '',
				release_at_auto: !! entry.release_at && !! entry.release_at_auto,
				status_without_date: entry.release_at ? '' : entry.status_without_date || '',
				url,
				label: url ? entry.label || '' : '',
				sponsored: !! url && !! entry.sponsored,
			};
		} )
		.filter( ( entry ) => entry.product_id || entry.url || entry.release_at || entry.status_without_date );
}

/**
 * 保存の前の検査。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {string|null} 問題があればその文。
 */
export function shopListProblem( entries, ctx ) {
	const seen = new Set();
	for ( const entry of entries || [] ) {
		const definition = ctx.definitions[ entry.shop ] || {};
		const name = definition.name || '販売先';
		const typed = String( entry.product_id || '' ).trim();
		const id = productIdOf( entry, ctx );
		const url = String( entry.url || '' ).trim();
		if ( definition.productId && typed && ! id ) {
			return `${ name } の商品 ID の形が違います (${ typed })。例: ${ definition.productId.example }`;
		}
		if ( ! id && url && ! isHttpsUrl( url ) ) {
			return urlProblem( `${ name } `, url );
		}
		if ( entry.release_at && ! /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test( entry.release_at ) ) {
			return `${ name } の発売日時を確かめてください (年は 4 けた)。`;
		}
		const identity = `${ entry.shop } ${ id || url }`;
		if ( ( id || url ) && seen.has( identity ) ) {
			return `${ name } の同じ販売先が 2 件あります (${ id || url })。`;
		}
		seen.add( identity );
	}
	return null;
}

/**
 * 商品 ID が変わったときの差分。前の番号で販売サイトから読んだ日時は、もう別の商品のものなので消す (手で入れた日時は残す)。
 *
 * @param {Object} entry 販売先。
 * @param {string} text  商品 ID の欄に入った文字。
 * @param {Object} ctx   このファイルの先頭。
 * @return {Object}
 */
export function productIdPatch( entry, text, ctx ) {
	const id = readId( ctx.definitions[ entry.shop ].productId, text );
	return { product_id: id, ...( id !== entry.product_id && entry.release_at_auto ? { release_at: '', release_at_auto: false } : {} ) };
}

/**
 * 販売サイトから読んだ商品情報を、作品の未保存の編集にする (docs/domain.md §3.4)。
 *
 * 発売日時はその販売先に、題は作品に。どの販売サイトから読んでも同じ。空いている欄と、前に読んで入れたものだけを埋め、
 * 持ち主が入れたものは変えない。待つあいだに番号が変わっていたら、販売先と題には触らない。
 *
 * @param {Object} work     いまの作品 (題・meta)。通信のあとに読み直したもの。
 * @param {Object} info     読んだ情報 (shop・product_id・release_at・undecided・title・featured_media)。
 * @param {Object} ctx      このファイルの先頭。
 * @param {string} oldTitle 前に同じ販売サイトから読んで入れた題 (無ければ空)。
 * @return {{ edits: Object, matched: boolean }} editEntityRecord に渡す差分と、その番号の販売先がまだあるか。
 */
export function productEdits( work, info, ctx, oldTitle = '' ) {
	const entries = padShopList( work && work.meta && work.meta.doujin_profile_shops, ctx );
	const index = entries.findIndex( ( entry ) => entry.shop === info.shop && productIdOf( entry, ctx ) === info.product_id );
	const edits = info.featured_media ? { featured_media: info.featured_media } : {};
	if ( index < 0 ) {
		return { edits, matched: false };
	}

	const entry = entries[ index ];
	const isFree = entry.release_at ? entry.release_at_auto : entry.status_without_date !== 'released';
	if ( isFree && ( info.release_at || info.undecided ) ) {
		// 日付がまだ決まっていない (「下旬」「未定」) なら、日時なしの予告中。
		const filled = { ...entry, product_id: info.product_id, release_at: info.release_at || '', release_at_auto: !! info.release_at, status_without_date: info.release_at ? '' : 'upcoming' };
		edits.meta = { doujin_profile_shops: entries.map( ( old, i ) => ( i === index ? filled : old ) ) };
	}
	const title = String( ( work && work.title ) || '' ).trim();
	if ( info.title && ( ! title || title === oldTitle ) ) {
		edits.title = info.title;
	}
	return { edits, matched: true };
}

/**
 * 予告中の販売先の、販売サイトの名前 (作品の一覧の印に使う)。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @param {number} now     今 (秒)。
 * @return {string[]}
 */
export function upcomingShopNames( entries, ctx, now ) {
	const list = cleanShopList( Array.isArray( entries ) ? entries : [], ctx ); // 画面用に足した空の欄は数えない。
	const statuses = shopStatuses( list, now, ctx );
	return list.filter( ( _, i ) => statuses[ i ].upcoming ).map( ( entry ) => ( ctx.definitions[ entry.shop ] || {} ).name || entry.shop );
}
