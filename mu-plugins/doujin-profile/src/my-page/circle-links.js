/**
 * サークルのリンクの一覧の編集: 販売サイトのサークルページと、ソーシャルアカウント。作品の販売先は shops.js。
 *
 * 足す・消す・並べ替え (つまみをドラッグ、← → ボタン)。保存は呼ぶ側 (標準の REST)。行の決まりは lib/links.js。
 */

import { Button, SelectControl, TextControl, ToggleControl } from '@wordpress/components';

import { data } from './util';
import { readId } from './lib/id-format';
import { EMPTY_CIRCLE_PAGE, EMPTY_SOCIAL_ACCOUNT, circleIdFormat } from './lib/links';
import { move } from './lib/list';
import { useSortable } from './sortable';

/**
 * 1 列ずつの行と、並べ替え・消す・足すボタン。
 *
 * @param {Object}   props
 * @param {Array}    props.rows      一覧。
 * @param {Function} props.onChange  新しい一覧を受け取る。
 * @param {Object}   props.empty     足すときの空の行。
 * @param {Function} props.children  行の欄を描く (row, update)。
 * @param {boolean}  props.disabled  保存中など。
 */
function RowList( { rows, onChange, empty, children, disabled } ) {
	const list = Array.isArray( rows ) ? rows : [];
	const max = data.maxLinks || 30;
	const ref = useSortable( ( from, to ) => onChange( move( list, from, to ) ), { handle: '.doujin-profile-drag-handle' } );

	return (
		<div className="doujin-profile-link-list">
			<ul ref={ ref } className="doujin-profile-link-rows">
				{ list.map( ( row, index ) => (
					// 行に ID は無いので位置が key。並べ替えでは DOM を戻してから描き直すので問題ない (sortable.js)。
					<li key={ index } className="doujin-profile-link-row">
						<div className="doujin-profile-row-tools">
							<Button className="doujin-profile-drag-handle" icon="move" label="ドラッグで並べ替え" showTooltip={ false } disabled={ disabled } />
							<Button icon="arrow-left-alt2" label="前へ" onClick={ () => onChange( move( list, index, index - 1 ) ) } disabled={ disabled || index === 0 } />
							<Button icon="arrow-right-alt2" label="後ろへ" onClick={ () => onChange( move( list, index, index + 1 ) ) } disabled={ disabled || index === list.length - 1 } />
							<span className="doujin-profile-row-number">{ index + 1 }</span>
							<Button icon="no-alt" label="このリンクを消す" isDestructive onClick={ () => onChange( list.filter( ( _, i ) => i !== index ) ) } disabled={ disabled } className="doujin-profile-row-remove" />
						</div>
						<div className="doujin-profile-link-fields">
							{ children( row, ( patch ) => onChange( list.map( ( old, i ) => ( i === index ? { ...old, ...patch } : old ) ) ) ) }
						</div>
					</li>
				) ) }
			</ul>
			{ ! list.length && <p className="description">まだリンクがありません。</p> }
			<Button variant="secondary" __next40pxDefaultSize onClick={ () => onChange( [ ...list, { ...empty } ] ) } disabled={ disabled || list.length >= max }>
				リンクを足す
			</Button>
			{ list.length >= max && <p className="description">リンクは { max } 件までです。</p> }
		</div>
	);
}

/**
 * URL と表示名の欄 (共用)。
 *
 * @param {Object}   props
 * @param {Object}   props.row      行。
 * @param {Function} props.update   項目の変更を受け取る。
 * @param {string}   props.fallback 表示名が空のときの名前。
 * @param {boolean}  props.disabled 保存中など。
 */
function UrlFields( { row, update, fallback, disabled } ) {
	return (
		<>
			<TextControl __nextHasNoMarginBottom __next40pxDefaultSize label="URL" type="url" placeholder="https://" maxLength={ 2000 } value={ row.url || '' } onChange={ ( url ) => update( { url } ) } disabled={ disabled } />
			<TextControl __nextHasNoMarginBottom __next40pxDefaultSize label={ `表示名 (空なら${ fallback })` } maxLength={ 100 } value={ row.label || '' } onChange={ ( label ) => update( { label } ) } disabled={ disabled } />
		</>
	);
}

/**
 * 販売サイトのサークルページ (設定 doujin_profile_circle_pages)。
 *
 * @param {Object}   props
 * @param {Array}    props.pages    一覧。
 * @param {Function} props.onChange 新しい一覧を受け取る。
 * @param {boolean}  props.disabled 保存中など。
 */
export function CirclePagesField( { pages, onChange, disabled } ) {
	const definitions = data.shopDefinitions || {};
	const options = Object.keys( definitions ).map( ( value ) => ( { value, label: definitions[ value ].name } ) );
	return (
		<RowList rows={ pages } onChange={ onChange } empty={ EMPTY_CIRCLE_PAGE } disabled={ disabled }>
			{ ( page, update ) => {
				const format = circleIdFormat( definitions, page.shop );
				return (
					<>
						<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label="販売サイト" value={ page.shop } options={ options } onChange={ ( shop ) => update( { shop, circle_id: '' } ) } disabled={ disabled } />
						{ format && (
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label="サークル ID"
								help={ `例: ${ format.example }。サークルのページの URL を貼っても入ります。リンクは、下のアフィリエイト ID を使って自動で作ります。` }
								value={ page.circle_id || '' }
								onChange={ ( text ) => update( { circle_id: readId( format, text ) } ) }
								disabled={ disabled }
							/>
						) }
						{ ! page.circle_id && (
							<>
								<UrlFields row={ page } update={ update } fallback="販売サイトの名前" disabled={ disabled } />
								<ToggleControl __nextHasNoMarginBottom label="アフィリエイトのリンク" checked={ !! page.sponsored } onChange={ ( sponsored ) => update( { sponsored } ) } disabled={ disabled } />
							</>
						) }
					</>
				);
			} }
		</RowList>
	);
}

/**
 * ソーシャルアカウント (設定 doujin_profile_social_accounts)。
 *
 * @param {Object}   props
 * @param {Array}    props.accounts 一覧。
 * @param {Function} props.onChange 新しい一覧を受け取る。
 * @param {boolean}  props.disabled 保存中など。
 */
export function SocialAccountsField( { accounts, onChange, disabled } ) {
	const services = data.services || {};
	const options = Object.keys( services ).map( ( value ) => ( { value, label: services[ value ] } ) );
	return (
		<RowList rows={ accounts } onChange={ onChange } empty={ EMPTY_SOCIAL_ACCOUNT } disabled={ disabled }>
			{ ( account, update ) => (
				<>
					<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label="サービス" value={ account.service } options={ options } onChange={ ( service ) => update( { service } ) } disabled={ disabled } />
					<UrlFields row={ account } update={ update } fallback="サービスの名前" disabled={ disabled } />
				</>
			) }
		</RowList>
	);
}
