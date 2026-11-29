<?php
/**
 * 管理バーの「ちゃぶ台返し」ボタン
 *
 * @package VK_Chabudai_Gaeshi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 管理バーへのボタン追加と、ひっくり返す演出のスクリプト読み込みを行うクラス
 */
class VK_Chabudai_Gaeshi {

	/**
	 * 管理バーのノード ID（JavaScript 側のセレクタと値をそろえる）
	 *
	 * @var string
	 */
	const NODE_ID = 'vk-chabudai-gaeshi';

	/**
	 * スクリプト・スタイルのハンドル名
	 *
	 * @var string
	 */
	const HANDLE = 'vk-chabudai-gaeshi';

	/**
	 * フックを登録する
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_node' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * 翻訳ファイルを読み込む
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'vk-chabudai-gaeshi', false, dirname( plugin_basename( VK_CHABUDAI_GAESHI_FILE ) ) . '/languages' );
	}

	/**
	 * ボタンを使うのに必要な権限を返す
	 *
	 * 初期値はログインユーザー全員が持つ read。
	 * vk_chabudai_gaeshi_capability フィルターで変更できる。
	 *
	 * @return string 権限名。
	 */
	public static function get_required_capability() {
		/**
		 * ちゃぶ台返しボタンを使うのに必要な権限
		 *
		 * @param string $capability 権限名。
		 */
		return (string) apply_filters( 'vk_chabudai_gaeshi_capability', 'read' );
	}

	/**
	 * 現在のユーザーがボタンを使えるか判定する
	 *
	 * @return bool 使える場合は true。
	 */
	public static function is_current_user_allowed() {
		return is_user_logged_in() && current_user_can( self::get_required_capability() );
	}

	/**
	 * 管理バーにちゃぶ台返しボタンを追加する
	 *
	 * @param WP_Admin_Bar $wp_admin_bar 管理バーのオブジェクト.
	 * @return void
	 */
	public static function add_admin_bar_node( $wp_admin_bar ) {
		if ( ! self::is_current_user_allowed() ) {
			return;
		}

		// 顔文字は装飾なので読み上げから外し、ボタン名は文字で示す.
		$title  = '<span class="vk-chabudai-gaeshi__icon" aria-hidden="true">(╯°□°)╯︵ ┻━┻</span>';
		$title .= '<span class="vk-chabudai-gaeshi__label">' . esc_html__( 'Flip the Table', 'vk-chabudai-gaeshi' ) . '</span>';

		$wp_admin_bar->add_node(
			array(
				'id'    => self::NODE_ID,
				'title' => $title,
				'href'  => '#',
				'meta'  => array(
					'class' => 'vk-chabudai-gaeshi',
					'title' => __( 'Flip everything on this screen.', 'vk-chabudai-gaeshi' ),
				),
			)
		);
	}

	/**
	 * JavaScript に渡す設定値を返す
	 *
	 * @return array{nodeId: string, restoreLabel: string, flippedMessage: string, restoredMessage: string} 設定値。
	 */
	public static function get_script_data() {
		return array(
			'nodeId'          => self::NODE_ID,
			'restoreLabel'    => __( 'Put the dishes back', 'vk-chabudai-gaeshi' ),
			'flippedMessage'  => __( 'The table has been flipped. Press Escape or the button to put everything back.', 'vk-chabudai-gaeshi' ),
			'restoredMessage' => __( 'Everything is back in place.', 'vk-chabudai-gaeshi' ),
		);
	}

	/**
	 * ボタンが表示される画面でだけ、スクリプトとスタイルを読み込む
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( ! is_admin_bar_showing() || ! self::is_current_user_allowed() ) {
			return;
		}

		// 読み込むファイルを登録する.
		wp_enqueue_style(
			self::HANDLE,
			plugins_url( 'assets/css/chabudai-gaeshi.css', VK_CHABUDAI_GAESHI_FILE ),
			array( 'admin-bar' ),
			VK_CHABUDAI_GAESHI_VERSION
		);

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/chabudai-gaeshi.js', VK_CHABUDAI_GAESHI_FILE ),
			array(),
			VK_CHABUDAI_GAESHI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// 翻訳済みの文言などを JavaScript に渡す.
		wp_add_inline_script(
			self::HANDLE,
			'window.vkChabudaiGaeshi = ' . wp_json_encode( self::get_script_data() ) . ';',
			'before'
		);
	}
}
