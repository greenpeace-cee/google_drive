<?php

namespace Civi\GoogleDrive;

use Civi\Api4\GoogleDriveFile;
use Civi\Api4\OAuthSysToken;
use Civi\GoogleDrive\Test\FakeTokenProvider;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * How the actions get their access token.
 *
 * @group headless
 */
class OAuthTokenTest extends GoogleDriveTestCase {

  private function upload(int $tokenId): array {
    return GoogleDriveFile::create(FALSE)
      ->setValues([
        'token_id' => $tokenId,
        'parents' => ['folder-1'],
        'mime_type' => 'text/plain',
        'file_base64' => base64_encode('content'),
        'name' => 'token.txt',
      ])
      ->execute()
      ->single();
  }

  public function testUsesRefreshedToken(): void {
    $this->useFakeTokenProvider();
    $tokenId = $this->createToken('fake_token', -10);
    FakeTokenProvider::respond(200, ['access_token' => 'refreshed-token', 'expires_in' => 3600, 'token_type' => 'Bearer']);
    $this->queueUploadResponse('drive-file-1');

    $this->upload($tokenId);

    $this->assertSame('Bearer refreshed-token', $this->googleApi->getRequests()[0]->getHeaderLine('Authorization'));
  }

  public function testReportsRejectedRefresh(): void {
    $this->useFakeTokenProvider();
    $tokenId = $this->createToken('fake_token', -10);
    FakeTokenProvider::respond(400, ['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.']);

    try {
      $this->upload($tokenId);
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame("Could not refresh OAuth token $tokenId: Token has been expired or revoked.", $e->getMessage());
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

  /**
   * Other failures are reported as they are, not as an earlier rejection.
   */
  public function testReportsFailedRefresh(): void {
    $this->useFakeTokenProvider();
    $tokenId = $this->createToken('fake_token', -10);
    OAuthSysToken::update(FALSE)
      ->addWhere('id', '=', $tokenId)
      ->addValue('error', ['error' => 'invalid_grant', 'error_description' => 'Old rejection', 'time' => time() - 86400])
      ->execute();
    FakeTokenProvider::failWith(new \RuntimeException('Connection timed out'));

    try {
      $this->upload($tokenId);
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame("Could not refresh OAuth token $tokenId: Connection timed out", $e->getMessage());
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public function testRejectsExpiredToken(): void {
    $this->useFakeTokenProvider();
    $tokenId = $this->createToken('fake_token', -10);
    FakeTokenProvider::respond(200, ['access_token' => 'stale-token', 'expires_in' => -60, 'token_type' => 'Bearer']);

    try {
      $this->upload($tokenId);
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame("OAuth token $tokenId is not valid", $e->getMessage());
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public function testReportsUnknownToken(): void {
    $tokenId = $this->createToken();

    try {
      $this->upload($tokenId + 1000);
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('OAuth token ' . ($tokenId + 1000) . ' does not exist', $e->getMessage());
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

}
