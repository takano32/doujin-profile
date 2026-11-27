/**
 * リンクボタン (エディタ側)。属性は「どちらの一覧か」だけ。中身はサーバの描画を見せる。
 * ボタンかカード (アイコン付き) かは、ブロックの表示の種類 (block.json の styles) で選ぶ。
 */

import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RadioControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';
import './style.css'; // build/blocks/links/style-index.css になる (表示の種類「カード」の形。表示側とエディタの両方で読まれる)。

function Edit( { attributes, setAttributes } ) {
	return (
		<>
			<InspectorControls>
				<PanelBody title="一覧">
					<RadioControl
						label="どちらの一覧を出すか"
						help="中身はマイページの「リンク集」で編集します。"
						selected={ attributes.list }
						options={ [
							{ label: '販売ページ', value: 'shops' },
							{ label: 'お知らせ・活動情報', value: 'accounts' },
						] }
						onChange={ ( list ) => setAttributes( { list } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				{ /* 色などは外側の useBlockProps() が付けるので送らない。表示の種類 (className の is-style-cards) は描き方が変わるので送る。 */ }
				<ServerSideRender
					block={ metadata.name }
					attributes={ { list: attributes.list, className: attributes.className } }
				/>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
