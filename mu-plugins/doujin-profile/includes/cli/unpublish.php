<?php
/**
 * wp dp unpublish: 公開中のサイトを準備中に戻す。公開するのは wp dp publish (includes/cli/publish.php)。
 */

namespace DoujinProfile\Commands;

use function DoujinProfile\cli_set_coming_soon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Unpublish {

	/**
	 * 公開中のサイトを準備中に戻す。訪問者には「準備中です」だけが出る。
	 *
	 * 準備中に戻せるのは運営者 (このコマンド) だけ。持ち主のマイページからは戻せない。
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : サイトの名前 (<名前>.dp.no32.tk)。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp unpublish example
	 */
	public function __invoke( $args ) {
		cli_set_coming_soon( (string) $args[0], true );
	}
}
