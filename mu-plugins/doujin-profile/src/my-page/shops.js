/**
 * 作品の販売先 (メタ doujin_profile_shops。docs/domain.md §3)。
 *
 * どの販売サイトも同じ形の欄: 商品 ID (か URL)・発売日時・日時が無いときの状態・保存前のリンクの確認・販売サイトからの取り込み。
 * よく使う販売サイトの欄は最初から並べ、「ほかの販売先を足す」で増やす。
 * 決まりは lib/shop-list.js、取り込みは import.js。保存は呼ぶ側 (標準の REST)。
 */

import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, ExternalLink, SelectControl, TextControl, ToggleControl } from '@wordpress/components';

import { data } from './util';
import { ImportButtons, readProduct } from './import';
import { dateInput } from './lib/date-input';
import { errorText } from './lib/errors';
import { readNotice } from './lib/import';
import { move } from './lib/list';
import { emptyShop, formatTime, hasAnnouncePage, padShopList, productIdOf, productIdPatch, shopKeys, shopLinks, shopStatuses } from './lib/shop-list';

// 商品 ID を打ち終わったとみなすまでの待ち (ミリ秒)。途中の番号も形としては正しいことがあるため (RJ017261 と RJ01726121)。
const READ_DELAY = 800;

/**
 * 保存前の確認: ボタンの文言とリンク、切り替わる日時。
 *
 * @param {Object}  props
 * @param {Object}  props.links   shopLinks() の結果。
 * @param {Object}  props.status  shopStatuses() の 1 件。
 * @param {boolean} props.changes 発売の前後でリンクが変わるか。
 */
function LinkPreview( { links, status, changes } ) {
	const row = ( label, link ) => (
		<li>
			{ label }「{ link.text }」 <ExternalLink href={ link.url }>{ link.url }</ExternalLink>
		</li>
	);
	const at = status.changesAt ? formatTime( status.changesAt ) : '';
	return (
		<div className="doujin-profile-shop-preview">
			<ul>
				{ changes && status.upcoming && row( at ? `${ at }より前: ` : '予告中: ', links.upcoming ) }
				{ row( changes && status.upcoming ? ( at ? `${ at }から: ` : '発売されたら: ' ) : 'いまのリンク: ', links.released ) }
			</ul>
			{ ! links.released.sponsored && changes && (
				<p className="description">アフィリエイト ID が未設定なので、アフィリエイトなしのリンクです (「リンク集」で設定できます)。</p>
			) }
		</div>
	);
}

/**
 * 商品 ID が入ったら、販売サイトから発売日時などを読む (空いている欄だけを埋める)。開いたときに入っていた番号では読まない。
 *
 * @param {string}   shop      販売サイト。
 * @param {string}   productId 商品 ID (形は検査済み。違えば空)。
 * @param {string}   name      販売サイトの名前。
 * @param {number}   workId    作品の投稿 ID。
 * @param {Function} onProduct 読んだ情報を受け取り、発売日時を欄に入れたかを返す。
 * @return {string} 知らせの文。
 */
function useProductReader( shop, productId, name, workId, onProduct ) {
	const [ text, setText ] = useState( '' );
	const read = useRef( productId ); // 読み終わった (か、読まなくてよい) 番号。
	const receive = useRef( onProduct );
	receive.current = onProduct;

	useEffect( () => {
		if ( productId === read.current ) {
			return undefined;
		}
		read.current = ''; // 番号が変わった時点で、前の番号で読んだ日時は消えている (productIdPatch)。元の番号に戻しても、もう一度読む。
		setText( '' );
		if ( ! productId ) {
			return undefined;
		}
		let cancelled = false; // また番号が変わったら、この番号の応答は捨てる。
		const timer = setTimeout( async () => {
			setText( `${ name } から発売日時を読んでいます…` );
			let result;
			try {
				const info = await readProduct( workId, shop, productId );
				if ( cancelled ) {
					return;
				}
				result = readNotice( info, receive.current( info ), name );
			} catch ( error ) {
				result = errorText( error, `${ name } から読めませんでした。手で入れてください。` );
			}
			if ( ! cancelled ) {
				read.current = productId;
				setText( result );
			}
		}, READ_DELAY );
		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ shop, productId, name, workId ] );

	return text;
}

/**
 * 販売先 1 件。
 *
 * @param {Object}        props
 * @param {Object}        props.entry         販売先。
 * @param {Object}        props.status        shopStatuses() の 1 件。
 * @param {Object}        props.ctx           販売サイトの定義など (lib/shop-list.js)。
 * @param {number}        props.workId        作品の投稿 ID。
 * @param {string}        props.title         入力中の題。
 * @param {Function}      props.onChange      項目の変更を受け取る。
 * @param {Function}      props.onProduct     販売サイトから読んだ情報を受け取る。
 * @param {Function}      props.onSamplePages 取り込んだサンプルのページの添付 ID を受け取り、足したあとの並びを返す。
 * @param {Function|null} props.onUp          上へ動かす。動かせなければ null。
 * @param {Function|null} props.onDown        下へ動かす。動かせなければ null。
 * @param {Function}      props.onRemove      欄を消す (最初から並ぶ欄では、中身を空にする)。
 * @param {boolean}       props.isFixed       最初から並ぶ欄か (消さずに空にする)。
 * @param {boolean}       props.disabled      保存中など。
 */
function ShopRow( { entry, status, ctx, workId, title, onChange, onProduct, onSamplePages, onUp, onDown, onRemove, isFixed, disabled } ) {
	const definition = ctx.definitions[ entry.shop ] || { name: entry.shop };
	const { name } = definition;
	const [ byUrl, setByUrl ] = useState( ! definition.productId || ( ! entry.product_id && !! entry.url ) );
	const useUrl = ! definition.productId || byUrl;
	const id = definition.productId ? productIdOf( entry, ctx ) : '';
	const links = shopLinks( entry, ctx );
	const filled = !! ( entry.product_id || entry.url || entry.release_at || entry.status_without_date );
	const changes = hasAnnouncePage( entry, ctx );
	const text = useProductReader( entry.shop, definition.readable ? id : '', name, workId, onProduct );
	const label = definition.productId ? name : '販売先';

	return (
		<li className="doujin-profile-link-row">
			<div className="doujin-profile-row-tools">
				<h4 className="doujin-profile-shop-title">{ label }</h4>
				{ filled && (
					<span className={ `doujin-profile-status doujin-profile-status-${ status.upcoming ? 'upcoming' : 'publish' }` }>{ status.upcoming ? '予告中' : '発売済み' }</span>
				) }
				<span className="doujin-profile-row-remove">
					<Button icon="arrow-up-alt2" label={ `${ label }を上へ` } onClick={ onUp } disabled={ disabled || ! onUp } />
					<Button icon="arrow-down-alt2" label={ `${ label }を下へ` } onClick={ onDown } disabled={ disabled || ! onDown } />
					<Button
						icon="no-alt"
						label={ isFixed ? `${ name }の欄を空にする` : 'この販売先を消す' }
						isDestructive
						onClick={ onRemove }
						disabled={ disabled || ( isFixed && ! filled ) }
					/>
				</span>
			</div>
			<div className="doujin-profile-link-fields">
				{ ! useUrl && (
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label="商品 ID"
						help={ `例: ${ definition.productId.example }。作品のページの URL を貼っても入ります。` }
						value={ entry.product_id }
						onChange={ ( value ) => onChange( productIdPatch( entry, value, ctx ) ) }
						disabled={ disabled }
					/>
				) }
				{ useUrl && (
					<>
						{ ! definition.productId && (
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label="販売サイト"
								value={ entry.shop }
								options={ Object.keys( ctx.definitions ).map( ( value ) => ( { value, label: ctx.definitions[ value ].name } ) ) }
								onChange={ ( shop ) => onChange( { shop } ) }
								disabled={ disabled }
							/>
						) }
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label="作品のページの URL"
							type="url"
							placeholder="https://"
							maxLength={ 2000 }
							value={ entry.url }
							onChange={ ( url ) => onChange( { url } ) }
							disabled={ disabled }
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label="ボタンの文言 (空なら「〜で見る」)"
							maxLength={ 100 }
							value={ entry.label }
							onChange={ ( value ) => onChange( { label: value } ) }
							disabled={ disabled }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label="アフィリエイトのリンク"
							checked={ !! entry.sponsored }
							onChange={ ( sponsored ) => onChange( { sponsored } ) }
							disabled={ disabled }
						/>
					</>
				) }
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label="発売日時 (日本時間)"
					type="datetime-local"
					max="9999-12-31T23:59"
					help={ entry.release_at_auto ? '販売サイトから読んだ日時です。延期されたら自動で直ります。' : '例: 2026年12月24日 0時00分' }
					value={ dateInput( entry.release_at ) }
					onChange={ ( value ) => onChange( { release_at: value, release_at_auto: false, status_without_date: '' } ) }
					disabled={ disabled }
				/>
				{ ! entry.release_at && filled && (
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label="発売日時が空のとき"
						help="昔の作品は「発売済み」にすれば、日付を調べなくて済みます。"
						value={ entry.status_without_date }
						options={ [
							{ value: '', label: changes ? '販売サイトで日時が分かるまで予告中' : 'ほかの販売先に合わせる' },
							{ value: 'upcoming', label: '予告中' },
							{ value: 'released', label: '発売済み' },
						] }
						onChange={ ( value ) => onChange( { status_without_date: value } ) }
						disabled={ disabled }
					/>
				) }
			</div>
			{ definition.productId && ! entry.product_id && ! entry.url && (
				<Button variant="link" onClick={ () => setByUrl( ! byUrl ) } disabled={ disabled }>
					{ byUrl ? '商品 ID で入れる' : '商品 ID が無いときは、URL で入れる' }
				</Button>
			) }
			{ text && (
				<p className="description" role="status">
					{ text }
				</p>
			) }
			{ links && <LinkPreview links={ links } status={ status } changes={ changes } /> }
			{ id && definition.readable && (
				<ImportButtons key={ id } workId={ workId } title={ title } shop={ entry.shop } productId={ id } name={ name } onProduct={ onProduct } onSamplePages={ onSamplePages } disabled={ disabled } />
			) }
		</li>
	);
}

/**
 * 販売先の一覧。
 *
 * @param {Object}   props
 * @param {Array}    props.entries       販売先。
 * @param {Object}   props.ctx           販売サイトの定義など (lib/shop-list.js)。
 * @param {number}   props.workId        作品の投稿 ID。
 * @param {string}   props.title         入力中の題。
 * @param {Function} props.onChange      新しい一覧を受け取る。
 * @param {Function} props.onProduct     販売サイトから読んだ情報を受け取り、発売日時を欄に入れたかを返す。
 * @param {Function} props.onSamplePages 取り込んだサンプルのページの添付 ID を受け取り、足したあとの並びを返す。
 * @param {boolean}  props.disabled      保存中など。
 */
export function ShopsField( { entries, ctx, workId, title, onChange, onProduct, onSamplePages, disabled } ) {
	const list = padShopList( entries, ctx );
	const keys = shopKeys( list );
	const statuses = shopStatuses( list, Date.now() / 1000, ctx );
	const update = ( index, patch ) => onChange( list.map( ( entry, i ) => ( i === index ? { ...entry, ...patch } : entry ) ) );
	// 商品 ID からリンクを作れる販売サイトの欄は、いつも 1 つは並べておく。
	const isFixed = ( { shop } ) => !! ctx.definitions[ shop ]?.productId && list.filter( ( entry ) => entry.shop === shop ).length === 1;
	const remove = ( index ) => {
		const { shop } = list[ index ];
		onChange( isFixed( list[ index ] ) ? list.map( ( entry, i ) => ( i === index ? emptyShop( shop ) : entry ) ) : list.filter( ( _, i ) => i !== index ) );
	};
	const mover = ( index, to ) => ( to >= 0 && to < list.length ? () => onChange( move( list, index, to ) ) : null );

	return (
		<section className="doujin-profile-section">
			<h3>販売先</h3>
			<p className="description">
				この作品を売っている販売サイトを、1 つずつ入れます。リンクは商品 ID から自動で作り、発売日時になったら自動で切り替わります。発売前の販売先には「予告」の印が付きます。
			</p>
			<ul className="doujin-profile-link-rows">
				{ list.map( ( entry, index ) => (
					<ShopRow
						key={ keys[ index ] }
						entry={ entry }
						status={ statuses[ index ] }
						ctx={ ctx }
						workId={ workId }
						title={ title }
						onChange={ ( patch ) => update( index, patch ) }
						onProduct={ onProduct }
						onSamplePages={ onSamplePages }
						onUp={ mover( index, index - 1 ) }
						onDown={ mover( index, index + 1 ) }
						onRemove={ () => remove( index ) }
						isFixed={ isFixed( entry ) }
						disabled={ disabled }
					/>
				) ) }
			</ul>
			<Button variant="secondary" __next40pxDefaultSize onClick={ () => onChange( [ ...list, emptyShop() ] ) } disabled={ disabled || list.length >= ( data.maxShops || 30 ) }>
				ほかの販売先を足す
			</Button>
		</section>
	);
}
