<?php

namespace Civi\GoogleDrive\Test;

use Civi\Api4\OAuthClient;
use Civi\Api4\OAuthSysToken;
use Civi\Test;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * Base class for headless google_drive tests.
 *
 * @group headless
 */
abstract class GoogleDriveTestCase extends TestCase implements HeadlessInterface, TransactionalInterface {

  protected const ACCESS_TOKEN = 'test-access-token';

  /**
   * @var \Civi\GoogleDrive\Test\FakeGoogleApi
   */
  protected $googleApi;

  /**
   * Original values of the upload dir settings.
   *
   * @var string[]
   */
  private $originalDirs = [];

  /**
   * Temporary upload dirs, by setting name.
   *
   * @var string[]
   */
  private $uploadDirs = [];

  /**
   * @var callable|null
   */
  private $tokenProviderListener;

  public function setUpHeadless() {
    // installMe() doesn't install requirements.
    return Test::headless()
      ->install(['oauth-client'])
      ->installMe(__DIR__)
      ->apply();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->googleApi = new FakeGoogleApi();
    $config = \CRM_Core_Config::singleton();
    // Private files are in customFileUploadDir, public ones in imageUploadDir.
    foreach (['customFileUploadDir', 'imageUploadDir'] as $setting) {
      $this->originalDirs[$setting] = $config->$setting;
      $this->uploadDirs[$setting] = sys_get_temp_dir() . '/google_drive_test_' . bin2hex(random_bytes(4)) . '/';
      mkdir($this->uploadDirs[$setting]);
      $config->$setting = $this->uploadDirs[$setting];
    }
  }

  protected function tearDown(): void {
    if ($this->tokenProviderListener) {
      \Civi::dispatcher()->removeListener('hook_civicrm_oauthProviders', $this->tokenProviderListener);
    }
    \Civi::cache('long')->delete('OAuthProvider_list');
    foreach ($this->uploadDirs as $setting => $dir) {
      \CRM_Core_Config::singleton()->$setting = $this->originalDirs[$setting];
      array_map('unlink', glob($dir . '*'));
      rmdir($dir);
    }
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    \CRM_Core_Session::singleton()->set('userID', NULL);
    parent::tearDown();
  }

  /**
   * Creates an OAuth client and a system token.
   *
   * @return int
   *   The token ID.
   */
  protected function createToken(string $provider = 'google_drive', int $expiresIn = 3600): int {
    $clientId = OAuthClient::create(FALSE)
      ->setValues([
        'provider' => $provider,
        'guid' => 'test-client-id',
        'secret' => 'test-client-secret',
      ])
      ->execute()
      ->single()['id'];
    return OAuthSysToken::create(FALSE)
      ->setValues([
        'client_id' => $clientId,
        'grant_type' => 'authorization_code',
        'token_type' => 'Bearer',
        'access_token' => self::ACCESS_TOKEN,
        'refresh_token' => 'test-refresh-token',
        'expires' => time() + $expiresIn,
      ])
      ->execute()
      ->single()['id'];
  }

  /**
   * Registers the OAuth provider "fake_token" (see FakeTokenProvider).
   */
  protected function useFakeTokenProvider(): void {
    $this->tokenProviderListener = function ($event) {
      $event->providers['fake_token'] = [
        'name' => 'fake_token',
        'title' => 'Fake token endpoint',
        'class' => FakeTokenProvider::class,
        'options' => [
          'urlAuthorize' => 'https://oauth.example.org/authorize',
          'urlAccessToken' => 'https://oauth.example.org/token',
          'urlResourceOwnerDetails' => 'https://oauth.example.org/me',
        ],
      ];
    };
    \Civi::dispatcher()->addListener('hook_civicrm_oauthProviders', $this->tokenProviderListener);
    \Civi::cache('long')->delete('OAuthProvider_list');
  }

  /**
   * Creates a File record with its content in the upload dir.
   *
   * @param string|null $content
   *   NULL creates the record without a file.
   * @param bool $isPublic
   *
   * @return int
   *   The file ID.
   */
  protected function createFile(?string $content, bool $isPublic = FALSE): int {
    $uri = 'test_' . bin2hex(random_bytes(4)) . '.pdf';
    if ($content !== NULL) {
      $dir = $this->uploadDirs[$isPublic ? 'imageUploadDir' : 'customFileUploadDir'];
      file_put_contents($dir . $uri, $content);
    }
    // API4 refuses to set uri since 6.13.
    return (int) \CRM_Core_BAO_File::writeRecord([
      'uri' => $uri,
      'mime_type' => 'application/pdf',
      'is_public' => $isPublic,
    ])->id;
  }

  /**
   * Queues Google's response to a file upload.
   */
  protected function queueUploadResponse(string $driveId): void {
    $this->googleApi->queue(200, [
      'id' => $driveId,
      'webViewLink' => "https://drive.google.com/file/d/$driveId/view?usp=drivesdk",
      'webContentLink' => "https://drive.google.com/uc?id=$driveId&export=download",
    ]);
  }

  /**
   * Logs in a new contact with the given permissions.
   */
  protected function loginWithPermissions(array $permissions): void {
    $contactId = \Civi\Api4\Contact::create(FALSE)
      ->setValues(['contact_type' => 'Individual', 'first_name' => 'Drive', 'last_name' => 'User'])
      ->execute()
      ->single()['id'];
    \CRM_Core_Session::singleton()->set('userID', $contactId);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
  }

}
