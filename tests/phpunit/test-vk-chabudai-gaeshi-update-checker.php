<?php
/**
 * VK_Chabudai_Gaeshi_Update_Checker のテスト
 *
 * @package VK_Chabudai_Gaeshi
 */

/**
 * VK_Chabudai_Gaeshi_Update_Checker のテストクラス
 *
 * GitHub への通信は行わず、pre_http_request フィルターで GitHub API の応答を差し替えて確かめる。
 */
class Test_VK_Chabudai_Gaeshi_Update_Checker extends WP_UnitTestCase {

	/**
	 * GitHub API の偽の応答（URL の一部 => 応答の本文）
	 *
	 * @var array
	 */
	private $fake_responses = array();

	/**
	 * 差し替えた通信先の URL の記録
	 *
	 * @var string[]
	 */
	private $requested_urls = array();

	/**
	 * 各テストの前に、GitHub への通信を差し替える
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->fake_responses = array();
		$this->requested_urls = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http_request' ), 10, 3 );
	}

	/**
	 * 各テストの後に、通信の差し替えを外す
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http_request' ), 10 );
		parent::tear_down();
	}

	/**
	 * 通信を偽の応答に差し替える（登録の無い URL は 404 を返す）
	 *
	 * @param false|array $preempt 既定の応答（false なら通信する）.
	 * @param array       $args    通信の設定.
	 * @param string      $url     通信先の URL.
	 * @return array 偽の応答
	 */
	public function fake_http_request( $preempt, $args, $url ) {
		$this->requested_urls[] = $url;
		foreach ( $this->fake_responses as $needle => $body ) {
			if ( false !== strpos( $url, $needle ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		}
		return array(
			'headers'  => array(),
			'body'     => '{"message":"Not Found"}',
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * プラグインのメインファイルの絶対パスを返す
	 *
	 * @return string メインファイルの絶対パス
	 */
	private static function main_file() {
		return dirname( dirname( __DIR__ ) ) . '/vk-chabudai-gaeshi.php';
	}

	/**
	 * オブジェクトの protected プロパティの値を読む
	 *
	 * @param object $instance 読む対象.
	 * @param string $name     プロパティ名.
	 * @return mixed プロパティの値
	 */
	private static function read_property( $instance, $name ) {
		$property = new ReflectionProperty( $instance, $name );
		$property->setAccessible( true );
		return $property->getValue( $instance );
	}

	/**
	 * GitHub の Release の偽データを作る
	 *
	 * @param string   $version     バージョン（タグ名）.
	 * @param string[] $asset_names 添付ファイル名.
	 * @return array Release のデータ
	 */
	private static function fake_release( $version, $asset_names ) {
		$assets = array();
		foreach ( $asset_names as $name ) {
			$assets[] = array(
				'name'                 => $name,
				'url'                  => 'https://api.github.com/repos/vektor-inc/vk-chabudai-gaeshi/releases/assets/1',
				'browser_download_url' => 'https://github.com/vektor-inc/vk-chabudai-gaeshi/releases/download/' . $version . '/' . $name,
				'download_count'       => 0,
			);
		}
		return array(
			'tag_name'    => $version,
			'draft'       => false,
			'prerelease'  => false,
			'zipball_url' => 'https://api.github.com/repos/vektor-inc/vk-chabudai-gaeshi/zipball/' . $version,
			'created_at'  => '2026-11-29T00:00:00Z',
			'body'        => '',
			'assets'      => $assets,
		);
	}

	/**
	 * プラグインの読み込み時に、GitHub リポジトリを見る更新チェッカーが構築されている
	 *
	 * @return void
	 */
	public function test_init_builds_checker_for_github_repository() {
		$checker = VK_Chabudai_Gaeshi_Update_Checker::get_checker();

		$this->assertNotNull( $checker );
		$this->assertSame( 'vk-chabudai-gaeshi', $checker->slug );
		$this->assertSame( self::main_file(), $checker->pluginAbsolutePath );
		$this->assertSame( 'https://github.com/vektor-inc/vk-chabudai-gaeshi/', $checker->getVcsApi()->getRepositoryUrl() );
		$this->assertFalse( $checker->debugMode );

		// もう 1 回 init() を呼んでも作り直されない.
		VK_Chabudai_Gaeshi_Update_Checker::init( self::main_file() );
		$this->assertSame( $checker, VK_Chabudai_Gaeshi_Update_Checker::get_checker() );
	}

	/**
	 * 更新ファイルを Release の zip に限る設定になっている
	 *
	 * @return void
	 */
	public function test_checker_requires_release_asset() {
		$api = VK_Chabudai_Gaeshi_Update_Checker::get_checker()->getVcsApi();

		$this->assertTrue( self::read_property( $api, 'releaseAssetsEnabled' ) );
		$this->assertSame( '/^vk-chabudai-gaeshi\.zip$/', self::read_property( $api, 'assetFilterRegex' ) );
		$this->assertSame( constant( get_class( $api ) . '::REQUIRE_RELEASE_ASSETS' ), self::read_property( $api, 'releaseAssetPreference' ) );
	}

	/**
	 * プラグインでもテーマでもない場所のファイルを渡した場合は、例外を出さずに null を返す
	 *
	 * @return void
	 */
	public function test_build_checker_returns_null_for_non_plugin_file() {
		$this->assertNull( VK_Chabudai_Gaeshi_Update_Checker::build_checker( '/tmp/vk-chabudai-gaeshi-not-a-plugin.php' ) );
	}

	/**
	 * 更新チェッカーが無い場合は、各設定処理が null を返す
	 *
	 * @return void
	 */
	public function test_setters_return_null_without_checker() {
		$this->assertNull( VK_Chabudai_Gaeshi_Update_Checker::limit_to_release_asset( null ) );
		$this->assertNull( VK_Chabudai_Gaeshi_Update_Checker::disable_debug_mode( null ) );
	}

	/**
	 * 探し方の一覧から、最新の Release だけを残す
	 *
	 * @return void
	 */
	public function test_filter_update_detection_strategies() {
		$strategies = array(
			'latest_release' => 'release',
			'latest_tag'     => 'tag',
			'branch'         => 'branch',
		);

		$this->assertSame( array( 'latest_release' => 'release' ), VK_Chabudai_Gaeshi_Update_Checker::filter_update_detection_strategies( $strategies ) );
		$this->assertSame( array(), VK_Chabudai_Gaeshi_Update_Checker::filter_update_detection_strategies( null ) );
	}

	/**
	 * 最新の Release に配布用 zip が付いている場合は、その zip を更新ファイルにした更新情報になる
	 *
	 * @return void
	 */
	public function test_update_uses_release_asset_zip() {
		$this->fake_responses['/releases/latest'] = self::fake_release( '9.9.9', array( 'vk-chabudai-gaeshi.zip' ) );

		$update = VK_Chabudai_Gaeshi_Update_Checker::get_checker()->requestUpdate();

		$this->assertNotNull( $update );
		$this->assertSame( '9.9.9', $update->version );
		$this->assertSame( 'https://github.com/vektor-inc/vk-chabudai-gaeshi/releases/download/9.9.9/vk-chabudai-gaeshi.zip', $update->download_url );
	}

	/**
	 * 最新の Release に配布用 zip が無い場合は、タグやブランチのソースコードの zip を使わず、更新情報なしになる
	 *
	 * @return void
	 */
	public function test_no_update_without_release_asset_zip() {
		$this->fake_responses['/releases/latest'] = self::fake_release( '9.9.9', array( 'other.zip' ) );
		$this->fake_responses['/tags']            = array(
			array(
				'name'        => '9.9.9',
				'zipball_url' => 'https://api.github.com/repos/vektor-inc/vk-chabudai-gaeshi/zipball/9.9.9',
			),
		);

		$update = VK_Chabudai_Gaeshi_Update_Checker::get_checker()->requestUpdate();

		$this->assertNull( $update );
		foreach ( $this->requested_urls as $url ) {
			$this->assertStringNotContainsString( '/tags', $url );
			$this->assertStringNotContainsString( '/branches', $url );
		}
	}
}
