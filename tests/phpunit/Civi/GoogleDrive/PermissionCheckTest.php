<?php

namespace Civi\GoogleDrive;

use Civi\Api4\GoogleDriveFile;
use Civi\API\Exception\UnauthorizedException;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * Who can upload files.
 *
 * The action loads the File record and the token with permission checks,
 * whatever the caller's checkPermissions.
 *
 * @group headless
 */
class PermissionCheckTest extends GoogleDriveTestCase {

  private const PERMISSIONS = [
    'access CiviCRM',
    'access uploaded files',
    'administer CiviCRM',
    'manage OAuth client',
    'manage OAuth client secrets',
  ];

  private function upload(bool $checkPermissions): array {
    return GoogleDriveFile::create($checkPermissions)
      ->setValues([
        'token_id' => $this->createToken(),
        'parents' => ['folder-1'],
        'mime_type' => 'application/pdf',
        'file_id' => $this->createFile('%PDF-1.4'),
        'name' => 'contract.pdf',
      ])
      ->execute()
      ->single();
  }

  public function testUserWithAllPermissionsCanUpload(): void {
    $this->queueUploadResponse('drive-file-1');
    $this->loginWithPermissions(self::PERMISSIONS);

    $this->assertSame('drive-file-1', $this->upload(TRUE)['id']);
    $this->assertSame('Bearer ' . self::ACCESS_TOKEN, $this->googleApi->getRequests()[0]->getHeaderLine('Authorization'));
  }

  public function providerMissingPermission(): array {
    return [
      'entity default' => ['administer CiviCRM', TRUE],
      'File record, unchecked call' => ['access uploaded files', FALSE],
      'token, unchecked call' => ['manage OAuth client', FALSE],
    ];
  }

  /**
   * @dataProvider providerMissingPermission
   */
  public function testUploadNeedsPermission(string $missingPermission, bool $checkPermissions): void {
    $this->loginWithPermissions(array_values(array_diff(self::PERMISSIONS, [$missingPermission])));

    $this->expectException(UnauthorizedException::class);
    $this->upload($checkPermissions);
  }

}
