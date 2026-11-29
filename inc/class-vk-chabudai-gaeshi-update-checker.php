<?php
/**
 * GitHub Release からの更新チェック処理
 *
 * @package VK_Chabudai_Gaeshi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GitHub の最新 Release に新しいバージョンがあるかを確認し、管理画面から更新できるようにするクラス
 *
 * 更新の確認には同梱ライブラリの plugin-update-checker（以下 PUC）を使う。
 * 更新ファイルには、Release に添付した配布用 zip（vk-chabudai-gaeshi.zip）だけを使う。
 */
class VK_Chabudai_Gaeshi_Update_Checker {

	/**
	 * プラグインのスラッグ
	 *
	 * @var string
	 */
	const SLUG = 'vk-chabudai-gaeshi';

	/**
	 * 更新を確認する GitHub リポジトリの URL
	 *
	 * @var string
	 */
	const REPOSITORY_URL = 'https://github.com/vektor-inc/vk-chabudai-gaeshi/';

	/**
	 * 更新ファイルとして使う Release の添付ファイル名の正規表現（release.yml が添付する zip 名とそろえる）
	 *
	 * @var string
	 */
	const RELEASE_ASSET_REGEX = '/^vk-chabudai-gaeshi\.zip$/';

	/**
	 * PUC の更新チェッカー（init() で 1 回だけ構築する）
	 *
	 * @var object|null
	 */
	private static $checker = null;

	/**
	 * 更新チェッカーを構築して保持する
	 *
	 * 2 回目以降の呼び出しでは何もしない（更新チェックの処理が二重に登録されないようにするため）。
	 *
	 * @param string $plugin_file プラグインのメインファイルの絶対パス.
	 * @return void
	 */
	public static function init( $plugin_file ) {
		if ( null !== self::$checker ) {
			return;
		}
		self::$checker = self::build_checker( $plugin_file );
	}

	/**
	 * PUC の更新チェッカーを構築する
	 *
	 * 呼ぶたびに新しい更新チェッカーを作り、更新チェックのフックを登録する。
	 * 二重に登録しないよう、通常は init() を使う。
	 * 次の順に処理する。
	 * 1. PUC で GitHub リポジトリを見る更新チェッカーを作る
	 * 2. limit_to_release_asset() で、更新ファイルを最新の Release の zip に限る
	 * 3. disable_debug_mode() で、デバッグモードを無効にする
	 *
	 * PUC が読み込まれていない場合（vendor が無い場合など）や、構築中に PUC がエラー・例外を
	 * 出した場合（渡されたファイルをプラグインと判定できない場合など）は、構築せずに null を返す。
	 *
	 * @param string $plugin_file プラグインのメインファイルの絶対パス.
	 * @return object|null PUC の更新チェッカー。構築できない場合は null
	 */
	public static function build_checker( $plugin_file ) {
		if ( ! class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ) {
			return null;
		}

		// PUC はプラグインかテーマか判定できないファイルに例外を投げる. プラグインの読み込み中に
		// 例外やエラーが出るとサイト全体が Fatal になるため、ここで受け止めて更新チェックだけを諦める.
		try {
			$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
				self::REPOSITORY_URL,
				$plugin_file,
				self::SLUG
			);
		} catch ( \Throwable $e ) {
			return null;
		}

		return self::disable_debug_mode( self::limit_to_release_asset( $checker ) );
	}

	/**
	 * 更新ファイルを、最新の Release に添付した配布用 zip に限る
	 *
	 * GitHub が自動で作るソースコードの zip には同梱ライブラリ（vendor）が入っておらず、開発用のファイルが入る。
	 * PUC は既定で、最新の Release に添付ファイルが無いとタグやブランチのソースコードの zip を使うため、次の 2 つを設定する。
	 * - 最新の Release に添付ファイルが無ければ、その Release を更新の対象にしない
	 * - filter_update_detection_strategies() で、タグやブランチを見に行かないようにする
	 *
	 * @param object|null $checker PUC の更新チェッカー.
	 * @return object|null 設定した更新チェッカー。null を渡した場合は null
	 */
	public static function limit_to_release_asset( $checker ) {
		if ( ! is_object( $checker ) || ! method_exists( $checker, 'getVcsApi' ) ) {
			return null;
		}
		$api = $checker->getVcsApi();
		$api->enableReleaseAssets( self::RELEASE_ASSET_REGEX, constant( get_class( $api ) . '::REQUIRE_RELEASE_ASSETS' ) );
		$checker->addFilter( 'vcs_update_detection_strategies', array( __CLASS__, 'filter_update_detection_strategies' ) );
		return $checker;
	}

	/**
	 * 新しいバージョンの探し方を、最新の Release だけに絞る
	 *
	 * PUC は「最新の Release → 最も新しいタグ → ブランチ」の順に探す。
	 * タグとブランチはソースコードの zip しか取れないため外す。
	 *
	 * @param array $strategies 探し方の一覧（キーが探し方の名前、値が処理）.
	 * @return array 最新の Release の探し方だけを残した一覧
	 */
	public static function filter_update_detection_strategies( $strategies ) {
		if ( ! is_array( $strategies ) ) {
			return array();
		}
		return array_intersect_key( $strategies, array( 'latest_release' => true ) );
	}

	/**
	 * 更新チェッカーのデバッグモード（debugMode）を無効にする
	 *
	 * PUC は debugMode が未指定だと WP_DEBUG と同じ値になり、GitHub API の利用回数の上限に達したときや
	 * 通信に失敗したときに E_USER_WARNING を出す。WP_DEBUG が有効なサイトでは管理画面に Warning と
	 * headers already sent が表示されてしまうため、このプラグインの更新チェッカーでは出さない。
	 * debugMode は PUC の triggerError() が PHP のエラーを出すかどうかだけを左右し、更新の有無の判定には影響しない。
	 *
	 * @param object|null $checker PUC の更新チェッカー.
	 * @return object|null デバッグモードを無効にした更新チェッカー。null を渡した場合は null
	 */
	public static function disable_debug_mode( $checker ) {
		if ( ! is_object( $checker ) ) {
			return null;
		}
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PUC のプロパティ名.
		$checker->debugMode = false;
		return $checker;
	}

	/**
	 * 構築済みの更新チェッカーを取得する（init() で構築したもの）
	 *
	 * @return object|null PUC の更新チェッカー。未構築または構築できなかった場合は null
	 */
	public static function get_checker() {
		return self::$checker;
	}
}
