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
   * @var string
   */
  private $originalUploadDir;

  /**
   * @var string
   */
  protected $uploadDir;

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
    $this->originalUploadDir = $config->customFileUploadDir;
    $this->uploadDir = sys_get_temp_dir() . '/google_drive_test_' . bin2hex(random_bytes(4)) . '/';
    mkdir($this->uploadDir);
    $config->customFileUploadDir = $this->uploadDir;
  }

  protected function tearDown(): void {
    \CRM_Core_Config::singleton()->customFileUploadDir = $this->originalUploadDir;
    array_map('unlink', glob($this->uploadDir . '*'));
    rmdir($this->uploadDir);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    \CRM_Core_Session::singleton()->set('userID', NULL);
    parent::tearDown();
  }

  /**
   * Creates an OAuth client for the google_drive provider with a valid token.
   *
   * @return int
   *   The token ID.
   */
  protected function createToken(): int {
    $clientId = OAuthClient::create(FALSE)
      ->setValues([
        'provider' => 'google_drive',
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
        'expires' => time() + 3600,
      ])
      ->execute()
      ->single()['id'];
  }

  /**
   * Creates a File record with its content in the upload dir.
   *
   * @return int
   *   The file ID.
   */
  protected function createFile(string $content): int {
    $uri = 'test_' . bin2hex(random_bytes(4)) . '.pdf';
    file_put_contents($this->uploadDir . $uri, $content);
    return \Civi\Api4\File::create(FALSE)
      ->setValues(['uri' => $uri, 'mime_type' => 'application/pdf'])
      ->execute()
      ->single()['id'];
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
