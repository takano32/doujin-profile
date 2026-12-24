/**
 * 作品の販売先 (メタ doujin_shops。docs/shops-design.md §2.6)。
 *
 * どの店も同じ形の欄: 商品 ID (番号からリンクを作れない店は URL)・その店での発売日時・空なら予告中 / 発売済み・
 * 保存前のリンクの確認・店からの取り込み。よく使う店の欄は最初から並べ、「ほかの販売先を足す」で増やす。
 * 決まりは lib/shops.js、店からの取り込みは import.js。保存は呼ぶ側 (標準の REST)。
 */

import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, ExternalLink, SelectControl, TextControl, ToggleControl } from '@wordpress/components';

import { data } from './util';
import { ImportButtons, readProduct } from './import';
import { errorText } from './lib/errors';
import { move } from './lib/list';
import { releaseInput } from './lib/release';
import { changesAtRelease, emptyShop, formatTime, padShops, productId, readProductId, releaseStates, shopLinks } from './lib/shops';

// 商品 ID を打ち終わったとみなすまでの待ち (ミリ秒)。途中の番号も形としては正しいことがあるため (d_80 と d_801879)。
const READ_DELAY = 800;

/**
 * 保存前の確認: 作られるリンクと、切り替わる日時。
 *
 * @param {Object}  props
 * @param {Object}  props.links     shopLinks() の結果。
 * @param {Object}  props.state     releaseStates() の 1 件。
 * @param {boolean} props.changes   発売の前後でリンクが変わる店か。
 * @param {boolean} props.needsId   アフィリエイト ID が未設定か。
 * @param {string}  props.utcOffset サイトの時差。
 */
function LinkPreview( { links, state, changes, needsId, utcOffset } ) {
	const now = state.upcoming ? links.before : links.after;
	const row = ( label, link ) => (
		<li>
			{ label }「{ link.text }」 <ExternalLink href={ link.url }>{ link.url }</ExternalLink>
		</li>
	);
	return (
		<div className="doujin-profile-shop-preview">
			<ul>
				{ changes ? (
					<>
						{ row( state.at ? `${ formatTime( state.at, utcOffset ) }より前: ` : '予告中: ', links.before ) }
						{ row( state.at ? `${ formatTime( state.at, utcOffset ) }から: ` : '発売済み: ', links.after ) }
					</>
				) : (
					row( 'リンク: ', links.after )
				) }
			</ul>
			<p className="description">
				{ changes && <>いま出るのは「{ now.text }」です。 </> }
				{ needsId && <>アフィリエイト ID が未設定なので、発売後もアフィリエイトなしのリンクです (「リンク集」で設定できます)。</> }
			</p>
		</div>
	);
}

/**
 * 販売先 1 件。
 *
 * @param {Object}   props
 * @param {Object}   props.entry      販売先。
 * @param {Object}   props.state      releaseStates() の 1 件。
 * @param {boolean}  props.hasOthers  ほかの販売先に日時か状態があるか。
 * @param {Object}   props.ctx        店の定義など (lib/shops.js)。
 * @param {number}   props.workId     作品の投稿 ID。
 * @param {string}   props.title      入力中の題。
 * @param {Function} props.onChange   項目の変更を受け取る。
 * @param {Function} props.onProduct  店から読んだ情報を受け取る。
 * @param {Function} props.onSamples  取り込んだサンプルの添付 ID を受け取り、足したあとの枚数を返す。
 * @param {Function|null} props.onUp   上へ動かす。動かせなければ null。
 * @param {Function|null} props.onDown 下へ動かす。動かせなければ null。
 * @param {Function} props.onRemove   欄を消す (最初から並ぶ店では、中身を空にする)。
 * @param {boolean}  props.disabled   保存中など。
 */
function ShopRow( { entry, state, hasOthers, ctx, workId, title, onChange, onProduct, onSamples, onUp, onDown, onRemove, disabled } ) {
	const definition = ctx.shops[ entry.service ];
	const name = ctx.services[ entry.service ] || '';
	const id = productId( definition, entry.product_id );
	const links = shopLinks( entry, ctx );
	const filled = !! ( entry.product_id || entry.url || entry.release_at || entry.state );
	const byUrl = ! definition || ( ! entry.product_id && !! entry.url );
	const [ reading, setReading ] = useState( '' ); // 店から読んでいる・読んだ結果の文

	// 商品 ID が入ったら、その店の発売日時などを読む (空いている欄だけを埋める)。開いたときに入っていた番号では読まない。
	const lastRead = useRef( id );
	useEffect( () => {
		if ( ! id || id === lastRead.current ) {
			return undefined;
		}
		let stale = false;
		const read = async () => {
			lastRead.current = id;
			setReading( `${ name } から発売日時を読んでいます…` );
			let text = '';
			try {
				const info = await readProduct( workId, id );
				if ( stale ) {
					return;
				}
				onProduct( info );
				text = info.release_at ? `${ name } の発売日時を読みました。違っていたら直してください。` : `${ name } から発売日時を読めませんでした。手で入れてください。`;
			} catch ( error ) {
				text = errorText( error, `${ name } から読めませんでした。手で入れてください。` );
			}
			if ( ! stale ) {
				setReading( text );
			}
		};
		const timer = setTimeout( read, READ_DELAY );
		return () => {
			stale = true;
			clearTimeout( timer );
		};
	}, [ id ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const others = Object.keys( ctx.services ).filter( ( service ) => ! ctx.shops[ service ] );
	return (
		<li className="doujin-profile-link-row">
			<div className="doujin-profile-row-tools">
				<h4 className="doujin-profile-shop-title">{ definition ? name : '販売先' }</h4>
				{ filled && ( links || state.at || entry.state ) && (
					<span className={ `doujin-profile-status doujin-profile-status-${ state.upcoming ? 'upcoming' : 'publish' }` }>{ state.upcoming ? '予告' : '発売済み' }</span>
				) }
				<span className="doujin-profile-row-remove">
					<Button icon="arrow-up-alt2" label={ `${ name }を上へ` } onClick={ onUp } disabled={ disabled || ! onUp } />
					<Button icon="arrow-down-alt2" label={ `${ name }を下へ` } onClick={ onDown } disabled={ disabled || ! onDown } />
					<Button icon="no-alt" label={ definition ? `${ name }の欄を空にする` : 'この販売先を消す' } isDestructive onClick={ onRemove } disabled={ disabled || ( !! definition && ! filled ) } />
				</span>
			</div>
			<div className="doujin-profile-link-fields">
				{ definition && ! byUrl && (
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label="商品 ID"
						help={ `例: ${ definition.id_example }。作品のページの URL を貼っても入ります。` }
						value={ entry.product_id }
						onChange={ ( text ) => onChange( { product_id: readProductId( definition, text ) } ) }
						disabled={ disabled }
					/>
				) }
				{ byUrl && (
					<>
						{ ! definition && (
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label="店"
								value={ entry.service }
								options={ others.map( ( value ) => ( { value, label: ctx.services[ value ] } ) ) }
								onChange={ ( service ) => onChange( { service } ) }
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
							onChange={ ( label ) => onChange( { label } ) }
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
					label={ definition ? `${ name } の発売日時 (日本時間)` : '発売日時 (日本時間)' }
					type="datetime-local"
					help="例: 2026年12月24日 0時00分"
					value={ releaseInput( entry.release_at ) }
					onChange={ ( release ) => onChange( { release_at: release, state: '' } ) }
					disabled={ disabled }
				/>
				{ ! entry.release_at && filled && (
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label="発売日時が空のとき"
						help="既刊は「発売済み」にすれば、日付を調べなくて済みます。"
						value={ entry.state }
						options={ [
							{ value: '', label: changesAtRelease( definition ) && id ? '選んでください' : hasOthers ? 'ほかの販売先と同じ' : '指定なし (発売済みとみなす)' },
							{ value: 'upcoming', label: '予告中' },
							{ value: 'released', label: '発売済み' },
						] }
						onChange={ ( value ) => onChange( { state: value } ) }
						disabled={ disabled }
					/>
				) }
			</div>
			{ reading && (
				<p className="description" role="status">
					{ reading }
				</p>
			) }
			{ links && (
				<LinkPreview
					links={ links }
					state={ state }
					changes={ changesAtRelease( definition ) && !! id }
					needsId={ !! id && ! ( ctx.affiliateIds && ctx.affiliateIds[ entry.service ] ) }
					utcOffset={ ctx.utcOffset }
				/>
			) }
			{ id && <ImportButtons workId={ workId } title={ title } productId={ id } name={ name } onProduct={ onProduct } onSamples={ onSamples } disabled={ disabled } /> }
		</li>
	);
}

/**
 * 販売先の一覧。
 *
 * @param {Object}   props
 * @param {Array}    props.entries   販売先。
 * @param {Object}   props.ctx       店の定義など (lib/shops.js)。
 * @param {number}   props.workId    作品の投稿 ID。
 * @param {string}   props.title     入力中の題。
 * @param {Function} props.onChange  新しい一覧を受け取る。
 * @param {Function} props.onProduct 店から読んだ情報を受け取る。
 * @param {Function} props.onSamples 取り込んだサンプルの添付 ID を受け取り、足したあとの枚数を返す。
 * @param {boolean}  props.disabled  保存中など。
 */
export function ShopsField( { entries, ctx, workId, title, onChange, onProduct, onSamples, disabled } ) {
	const list = padShops( entries, ctx );
	const states = releaseStates( list, Date.now() / 1000, ctx.utcOffset );
	const max = data.maxShops || 30;
	const update = ( index, patch ) => onChange( list.map( ( entry, i ) => ( i === index ? { ...entry, ...patch } : entry ) ) );
	const remove = ( index ) =>
		onChange( ctx.shops[ list[ index ].service ] ? list.map( ( entry, i ) => ( i === index ? emptyShop( entry.service ) : entry ) ) : list.filter( ( _, i ) => i !== index ) );
	const mover = ( index, to ) => ( to >= 0 && to < list.length ? () => onChange( move( list, index, to ) ) : null );

	return (
		<section className="doujin-profile-section">
			<h3>販売先</h3>
			<p className="description">
				この作品を売っている店を、店ごとに入れます。リンクは商品 ID から自動で作り、発売日時になったら自動で切り替わります。発売前の店には「予告」の印が付きます。
			</p>
			<ul className="doujin-profile-link-rows">
				{ list.map( ( entry, index ) => (
					<ShopRow
						key={ `${ index }-${ ctx.shops[ entry.service ] ? entry.service : '' }` }
						entry={ entry }
						state={ states[ index ] }
						hasOthers={ list.some( ( other, i ) => i !== index && ( other.release_at || other.state ) ) }
						ctx={ ctx }
						workId={ workId }
						title={ title }
						onChange={ ( patch ) => update( index, patch ) }
						onProduct={ onProduct }
						onSamples={ onSamples }
						onUp={ mover( index, index - 1 ) }
						onDown={ mover( index, index + 1 ) }
						onRemove={ () => remove( index ) }
						disabled={ disabled }
					/>
				) ) }
			</ul>
			<Button variant="secondary" __next40pxDefaultSize onClick={ () => onChange( [ ...list, emptyShop() ] ) } disabled={ disabled || list.length >= max }>
				ほかの販売先を足す
			</Button>
		</section>
	);
}
