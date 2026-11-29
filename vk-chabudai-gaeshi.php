<?php
/**
 * Plugin Name: VK Chabudai Gaeshi
 * Plugin URI: https://github.com/vektor-inc/vk-chabudai-gaeshi
 * Description: 管理バーに「ちゃぶ台返し」ボタンを追加します。押すと表示中の画面の要素がひっくり返って落ちていきます。
 * Version: 0.1.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: Vektor,Inc.
 * Author URI: https://www.vektor-inc.co.jp/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vk-chabudai-gaeshi
 * Domain Path: /languages
 *
 * @package VK_Chabudai_Gaeshi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VK_CHABUDAI_GAESHI_VERSION', '0.1.0' );
define( 'VK_CHABUDAI_GAESHI_FILE', __FILE__ );

require_once __DIR__ . '/inc/class-vk-chabudai-gaeshi.php';

VK_Chabudai_Gaeshi::init();
