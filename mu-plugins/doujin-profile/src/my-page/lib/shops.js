/**
 * 作品の販売先 (メタ doujin_shops) の決まり (docs/shops-design.md)。どの店も同じ形の 1 件で、店の名前では分岐しない。
 *
 * 店ごとの違い (商品 ID の形・リンクのひな形) は PHP の lib/Shops/Definitions.php が持ち、画面には data.shops として届く。
 * リンクの組み立てと発売前後の規則は、公開側 (lib/Shops/Shop.php・Release.php) と同じ。両方を tests/fixtures/shops.json で試験する。
 *
 * ctx = { shops (店の定義), services (店 → 表示名), affiliateIds (店 → ID), utcOffset (サイトの時差。例 +09:00) }
 */

const OTHER = 'other';

/**
 * 空の 1 件。
 *
 * @param {string} service 店。
 * @return {Object}
 */
export function emptyShop( service = OTHER ) {
	return { service, product_id: '', release_at: '', state: '', url: '', label: '', sponsored: false };
}

/**
 * 商品 ID を整える。
 *
 * @param {Object|undefined} definition 店の定義。
 * @param {*}                value      入力値。
 * @return {string} 形が違えば空。
 */
export function productId( definition, value ) {
	const text = String( value || '' ).trim();
	const id = definition && definition.id_case === 'upper' ? text.toUpperCase() : text.toLowerCase();
	return definition && new RegExp( definition.id_pattern ).test( id ) ? id : '';
}

/**
 * 店の作品の URL (アフィリエイトの URL も) から商品 ID を取り出す。
 *
 * @param {Object|undefined} definition 店の定義。
 * @param {string}           url        URL。
 * @return {string} 無ければ空。
 */
export function productIdFromUrl( definition, url ) {
	if ( ! definition ) {
		return '';
	}
	let text = String( url || '' );
	try {
		text = decodeURIComponent( text );
	} catch {
		// 壊れたエンコードは、そのまま探す。
	}
	const found = text.match( new RegExp( definition.id_in_url, 'i' ) );
	return found ? productId( definition, found[ 1 ] ) : '';
}

/**
 * 商品 ID の欄に入った文字を読む。URL を貼っても番号になる。どちらでもなければ、入れたまま (保存の前に知らせる)。
 *
 * @param {Object} definition 店の定義。
 * @param {string} text       入力。
 * @return {string}
 */
export function readProductId( definition, text ) {
	return productId( definition, text ) || productIdFromUrl( definition, text ) || text;
}

/**
 * 発売の前後でリンクが変わる店か。
 *
 * @param {Object|undefined} definition 店の定義。
 * @return {boolean}
 */
export function changesAtRelease( definition ) {
	return !! ( definition && definition.before );
}

/**
 * 販売先 1 件のリンク (発売前と発売後)。
 *
 * @param {Object} entry 販売先。
 * @param {Object} ctx   このファイルの先頭。
 * @return {{ before: Object, after: Object }|null} リンクを作れなければ null。
 */
export function shopLinks( entry, ctx ) {
	const definition = ctx.shops[ entry.service ];
	const name = ctx.services[ entry.service ] || ctx.services[ OTHER ];
	const see = entry.service === OTHER ? '販売ページを見る' : `${ name }で見る`;
	const id = productId( definition, entry.product_id );
	if ( ! id ) {
		if ( ! entry.url ) {
			return null;
		}
		const link = { url: entry.url, text: entry.label || see, sponsored: !! entry.sponsored };
		return { before: link, after: link };
	}
	const aid = ( ctx.affiliateIds && ctx.affiliateIds[ entry.service ] ) || '';
	const fill = ( template ) => template.replaceAll( '{id}', id ).replaceAll( '{aid}', aid );
	const after = { url: fill( aid ? definition.after : definition.page ), text: see, sponsored: !! aid };
	return {
		before: changesAtRelease( definition ) ? { url: fill( definition.before ), text: `${ name }で予告を見る`, sponsored: false } : after,
		after,
	};
}

/**
 * 発売日時を UNIX 時刻 (秒) にする。入力欄の値 (時差なし) はサイトの時差で読む。
 *
 * @param {string} value     ISO 8601 か、入力欄の値 (2026-12-24T00:00)。
 * @param {string} utcOffset サイトの時差。
 * @return {number|null}
 */
export function releaseTime( value, utcOffset = '+09:00' ) {
	const text = String( value || '' );
	const time = Date.parse( /(Z|[+-]\d{2}:?\d{2})$/.test( text ) ? text : text + utcOffset );
	return text && ! Number.isNaN( time ) ? Math.floor( time / 1000 ) : null;
}

/**
 * 販売先ごとの、発売前か・いつ切り替わるか。規則は PHP の lib/Shops/Release.php と同じ。
 *
 * @param {Array}  entries   販売先。
 * @param {number} now       今 (秒)。
 * @param {string} utcOffset サイトの時差。
 * @return {Array<{ upcoming: boolean, at: number|null }>}
 */
export function releaseStates( entries, now, utcOffset ) {
	const times = entries.map( ( entry ) => releaseTime( entry.release_at, utcOffset ) );
	const known = times.filter( ( time ) => time !== null );
	const explicit = entries.filter( ( entry, i ) => times[ i ] === null && entry.state ).map( ( entry ) => entry.state );
	const earliest = known.length ? Math.min( ...known ) : null;
	const shared = {
		upcoming: earliest !== null ? earliest > now : explicit.length > 0 && ! explicit.includes( 'released' ),
		at: earliest,
	};
	return entries.map( ( entry, i ) => {
		if ( times[ i ] !== null ) {
			return { upcoming: times[ i ] > now, at: times[ i ] };
		}
		return entry.state ? { upcoming: entry.state === 'upcoming', at: null } : shared;
	} );
}

/**
 * 時刻の表記 (サイトの時差で「2026年12月24日 0時00分」)。
 *
 * @param {number} at        UNIX 時刻 (秒)。
 * @param {string} utcOffset サイトの時差。
 * @return {string}
 */
export function formatTime( at, utcOffset = '+09:00' ) {
	const [ , sign, hours, minutes ] = utcOffset.match( /^([+-])(\d{2}):(\d{2})$/ ) || [ '', '+', '00', '00' ];
	const shift = ( sign === '-' ? -1 : 1 ) * ( Number( hours ) * 60 + Number( minutes ) ) * 60;
	const date = new Date( ( at + shift ) * 1000 );
	return `${ date.getUTCFullYear() }年${ date.getUTCMonth() + 1 }月${ date.getUTCDate() }日 ${ date.getUTCHours() }時${ String( date.getUTCMinutes() ).padStart( 2, '0' ) }分`;
}

/**
 * 画面に並べる販売先: いまの一覧に、番号からリンクを作れる店の空の欄を足したもの (よく使う店を最初から出しておく)。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {Array}
 */
export function padShops( entries, ctx ) {
	const list = Array.isArray( entries ) ? entries : [];
	const missing = Object.keys( ctx.shops ).filter( ( service ) => ! list.some( ( entry ) => entry.service === service ) );
	return [ ...list, ...missing.map( emptyShop ) ];
}

/**
 * 保存する形にする: 何も入っていない欄を落とし、使わない項目を空にする。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {Array}
 */
export function cleanShops( entries, ctx ) {
	return ( entries || [] )
		.map( ( entry ) => {
			const id = productId( ctx.shops[ entry.service ], entry.product_id );
			const url = id ? '' : String( entry.url || '' ).trim();
			return {
				...emptyShop( entry.service ),
				product_id: id,
				release_at: entry.release_at || '',
				state: entry.release_at ? '' : entry.state || '',
				url,
				label: url ? entry.label || '' : '',
				sponsored: !! url && !! entry.sponsored,
			};
		} )
		.filter( ( entry ) => entry.product_id || entry.url || entry.release_at || entry.state );
}

/**
 * 保存の前の検査。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @return {string|null} 問題があればその文。
 */
export function shopsProblem( entries, ctx ) {
	for ( const entry of entries || [] ) {
		const definition = ctx.shops[ entry.service ];
		const name = ctx.services[ entry.service ] || '';
		const id = String( entry.product_id || '' ).trim();
		if ( definition && id && ! productId( definition, id ) ) {
			return `${ name } の商品 ID の形が違います (${ id })。例: ${ definition.id_example }`;
		}
		const url = String( entry.url || '' ).trim();
		if ( ! id && url && ! /^https:\/\/\S+$/.test( url ) ) {
			return `${ name } の URL は https:// から始まるように入れてください (${ url })。`;
		}
		// 発売の前後でリンクが変わる店は、いつ変わるかが要る。ほかの店の日時に黙って合わせない。
		if ( id && changesAtRelease( definition ) && ! entry.release_at && ! entry.state ) {
			return `${ name } の発売日時を入れるか、「予告中」「発売済み」のどちらかを選んでください。`;
		}
	}
	return null;
}

/**
 * 店から読んだ情報を、作品の未保存の編集にする。空いている欄だけを埋める。
 * 発売日時はその店の販売先に、題は作品に入れる (どの店から読んでも同じ。docs/shops-design.md §2.7)。
 *
 * @param {Object} work いまの作品 (題・meta)。通信のあとに読み直したもの。
 * @param {Object} info 店から読んだ情報 (service・product_id・release_at・title・featured_media)。
 * @param {Object} ctx  このファイルの先頭。
 * @return {Object} editEntityRecord に渡す差分。
 */
export function productEdits( work, info, ctx ) {
	const entries = padShops( work && work.meta && work.meta.doujin_shops, ctx );
	const same = ( entry ) => entry.service === info.service && productId( ctx.shops[ entry.service ], entry.product_id ) === info.product_id;
	let index = entries.findIndex( same );
	if ( index < 0 ) {
		index = entries.findIndex( ( entry ) => entry.service === info.service && ! entry.product_id && ! entry.url );
	}
	const found = index < 0 ? emptyShop( info.service ) : entries[ index ];
	const entry = {
		...found,
		product_id: info.product_id,
		release_at: found.release_at || found.state ? found.release_at : info.release_at || '',
	};
	const edits = { meta: { doujin_shops: index < 0 ? [ ...entries, entry ] : entries.map( ( old, i ) => ( i === index ? entry : old ) ) } };
	if ( info.featured_media ) {
		edits.featured_media = info.featured_media;
	}
	if ( info.title && ! String( ( work && work.title ) || '' ).trim() ) {
		edits.title = info.title;
	}
	return edits;
}

/**
 * 発売前の店の表示名の一覧 (作品の一覧の印に使う)。
 *
 * @param {Array}  entries 販売先。
 * @param {Object} ctx     このファイルの先頭。
 * @param {number} now     今 (秒)。
 * @return {string[]}
 */
export function upcomingShops( entries, ctx, now ) {
	const list = Array.isArray( entries ) ? entries : [];
	const states = releaseStates( list, now, ctx.utcOffset );
	return list.filter( ( _, i ) => states[ i ].upcoming ).map( ( entry ) => ( entry.service === OTHER ? '' : ctx.services[ entry.service ] || '' ) );
}
