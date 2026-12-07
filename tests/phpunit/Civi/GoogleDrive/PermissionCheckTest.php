<?php

namespace Civi\GoogleDrive;

use Civi\Api4\GoogleDriveFile;
use Civi\API\Exception\UnauthorizedException;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * Who can upload files.
 *
 * The File record is loaded with the caller's checkPermissions. The token is
 * used without OAuth permissions.
 *
 * @group headless
 */
class PermissionCheckTest extends GoogleDriveTestCase {

  private const PERMISSIONS = [
    'access CiviCRM',
    'access uploaded files',
    'administer CiviCRM',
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

  public function testUncheckedCallNeedsNoPermissions(): void {
    $this->queueUploadResponse('drive-file-1');
    $this->loginWithPermissions([]);

    $this->assertSame('drive-file-1', $this->upload(FALSE)['id']);
  }

  public static function providerMissingPermission(): array {
    return [
      'entity default' => ['administer CiviCRM'],
      'File record' => ['access uploaded files'],
    ];
  }

  /**
   * @dataProvider providerMissingPermission
   */
  public function testUploadNeedsPermission(string $missingPermission): void {
    $this->loginWithPermissions(array_values(array_diff(self::PERMISSIONS, [$missingPermission])));

    $this->expectException(UnauthorizedException::class);
    $this->upload(TRUE);
  }

}
