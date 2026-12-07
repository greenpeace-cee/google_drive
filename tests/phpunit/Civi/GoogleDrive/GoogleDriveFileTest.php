<?php

namespace Civi\GoogleDrive;

use Civi\Api4\GoogleDriveFile;
use Civi\GoogleDrive\Test\FakeGoogleApi;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * @group headless
 */
class GoogleDriveFileTest extends GoogleDriveTestCase {

  /**
   * Uploads a File record and shares it in a chained call.
   *
   * IDs are passed as strings and the result is read after a JSON round trip.
   */
  public function testUploadsFileRecordAndSharesIt(): void {
    $tokenId = $this->createToken();
    $fileId = $this->createFile('%PDF-1.4 contract');
    $this->queueUploadResponse('drive-file-1');
    $this->googleApi->queue(200, ['id' => 'permission-1']);

    $result = civicrm_api4('GoogleDriveFile', 'create', [
      'values' => [
        'token_id' => (string) $tokenId,
        'parents' => ['folder-1'],
        'mime_type' => 'application/pdf',
        'file_id' => (string) $fileId,
        'name' => '4711.pdf',
      ],
      'chain' => [
        'CreatePermission' => [
          'GoogleDrivePermission',
          'create',
          ['values' => ['id' => '$id', 'token_id' => (string) $tokenId, 'type' => 'anyone', 'role' => 'reader']],
        ],
      ],
    ]);

    [$upload, $share] = $this->googleApi->getRequests();
    $this->assertSame('POST', $upload->getMethod());
    $this->assertSame(
      [
        'https://www.googleapis.com/upload/drive/v3/files',
        ['fields' => 'id,webViewLink,webContentLink', 'uploadType' => 'multipart'],
      ],
      FakeGoogleApi::getUrlAndQuery($upload)
    );
    $this->assertSame('Bearer ' . self::ACCESS_TOKEN, $upload->getHeaderLine('Authorization'));
    [$metadata, $media] = FakeGoogleApi::getMultipartParts($upload);
    $this->assertEquals(['name' => '4711.pdf', 'parents' => ['folder-1']], json_decode($metadata['body'], TRUE));
    $this->assertSame('application/pdf', $media['headers']['content-type']);
    $this->assertSame('%PDF-1.4 contract', $media['body']);

    $this->assertSame('POST', $share->getMethod());
    $this->assertSame(
      [
        'https://www.googleapis.com/drive/v3/files/drive-file-1/permissions',
        ['fields' => 'id', 'sendNotificationEmail' => 'false'],
      ],
      FakeGoogleApi::getUrlAndQuery($share)
    );
    $this->assertSame('Bearer ' . self::ACCESS_TOKEN, $share->getHeaderLine('Authorization'));
    $this->assertEquals(['type' => 'anyone', 'role' => 'reader'], json_decode((string) $share->getBody(), TRUE));

    $record = json_decode(json_encode($result), TRUE)[0];
    $this->assertSame('drive-file-1', $record['id']);
    $this->assertSame('https://drive.google.com/uc?id=drive-file-1&export=download', $record['web_content_link']);
    $this->assertSame('https://drive.google.com/file/d/drive-file-1/view?usp=drivesdk', $record['web_view_link']);
    $this->assertSame('drive-file-1', $record['CreatePermission'][0]['id']);
  }

  public function testUploadsBase64Content(): void {
    $tokenId = $this->createToken();
    $this->queueUploadResponse('drive-file-2');

    $result = GoogleDriveFile::create(FALSE)
      ->setValues([
        'token_id' => $tokenId,
        'parents' => ['folder-1', 'folder-2'],
        'mime_type' => 'text/plain',
        'file_base64' => base64_encode('plain text'),
        'name' => 'notes.txt',
      ])
      ->execute()
      ->single();

    [$upload] = $this->googleApi->getRequests();
    [$metadata, $media] = FakeGoogleApi::getMultipartParts($upload);
    $this->assertEquals(
      ['name' => 'notes.txt', 'parents' => ['folder-1', 'folder-2']],
      json_decode($metadata['body'], TRUE)
    );
    $this->assertSame('text/plain', $media['headers']['content-type']);
    $this->assertSame('plain text', $media['body']);
    $this->assertSame('drive-file-2', $result['id']);
  }

  /**
   * file_id takes precedence over file_base64.
   */
  public function testPrefersFileRecordOverBase64(): void {
    $tokenId = $this->createToken();
    $fileId = $this->createFile('from the file record');
    $this->queueUploadResponse('drive-file-3');

    GoogleDriveFile::create(FALSE)
      ->setValues([
        'token_id' => $tokenId,
        'parents' => ['folder-1'],
        'mime_type' => 'application/pdf',
        'file_id' => $fileId,
        'file_base64' => base64_encode('from base64'),
        'name' => 'both.pdf',
      ])
      ->execute();

    [$upload] = $this->googleApi->getRequests();
    $this->assertSame('from the file record', FakeGoogleApi::getMultipartParts($upload)[1]['body']);
  }

  public function testUploadsPublicFile(): void {
    $tokenId = $this->createToken();
    $fileId = $this->createFile('public content', TRUE);
    $this->queueUploadResponse('drive-file-5');

    GoogleDriveFile::create(FALSE)
      ->setValues([
        'token_id' => $tokenId,
        'parents' => ['folder-1'],
        'mime_type' => 'application/pdf',
        'file_id' => $fileId,
        'name' => 'public.pdf',
      ])
      ->execute();

    [$upload] = $this->googleApi->getRequests();
    $this->assertSame('public content', FakeGoogleApi::getMultipartParts($upload)[1]['body']);
  }

  public static function providerMissingFile(): array {
    return [
      'no file on disk' => [FALSE, 'File %d is missing on disk'],
      'no File record' => [TRUE, 'File %d does not exist'],
    ];
  }

  /**
   * @dataProvider providerMissingFile
   */
  public function testRejectsMissingFile(bool $unknownId, string $expectedMessage): void {
    $tokenId = $this->createToken();
    $fileId = $this->createFile(NULL) + ($unknownId ? 1000 : 0);

    $error = NULL;
    try {
      GoogleDriveFile::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'parents' => ['folder-1'],
          'mime_type' => 'application/pdf',
          'file_id' => $fileId,
          'name' => 'missing.pdf',
        ])
        ->execute();
    }
    catch (\CRM_Core_Exception $e) {
      $error = $e->getMessage();
    }
    $this->assertSame(sprintf($expectedMessage, $fileId), $error);
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public static function providerMissingContent(): array {
    return [
      'neither file_id nor file_base64' => [[]],
      'empty base64' => [['file_base64' => '']],
      'empty file' => [['file_id' => 'empty']],
    ];
  }

  /**
   * @dataProvider providerMissingContent
   */
  public function testRejectsMissingContent(array $values): void {
    $tokenId = $this->createToken();
    if (($values['file_id'] ?? NULL) === 'empty') {
      $values['file_id'] = $this->createFile('');
    }

    $error = NULL;
    try {
      GoogleDriveFile::create(FALSE)
        ->setValues($values + [
          'token_id' => $tokenId,
          'parents' => ['folder-1'],
          'mime_type' => 'application/pdf',
          'name' => 'missing.pdf',
        ])
        ->execute();
    }
    catch (\CRM_Core_Exception $e) {
      $error = $e->getMessage();
    }
    $this->assertSame('No file provided', $error);
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public function testRequiresName(): void {
    $tokenId = $this->createToken();

    try {
      GoogleDriveFile::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'parents' => ['folder-1'],
          'mime_type' => 'text/plain',
          'file_base64' => base64_encode('content'),
        ])
        ->execute();
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('mandatory_missing', $e->getErrorCode());
      $this->assertSame(['name'], $e->getErrorData()['fields']);
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public function testFailsOnGoogleError(): void {
    $tokenId = $this->createToken();
    $this->googleApi->queue(404, [
      'error' => [
        'code' => 404,
        'message' => 'File not found: folder-x.',
        'errors' => [['reason' => 'notFound', 'message' => 'File not found: folder-x.']],
      ],
    ]);

    try {
      GoogleDriveFile::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'parents' => ['folder-x'],
          'mime_type' => 'text/plain',
          'file_base64' => base64_encode('content'),
          'name' => 'lost.txt',
        ])
        ->execute();
      $this->fail('Expected an exception');
    }
    catch (\Google\Service\Exception $e) {
      $this->assertSame(404, $e->getCode());
      $this->assertStringContainsString('File not found: folder-x.', $e->getMessage());
    }
    $this->assertCount(1, $this->googleApi->getRequests());
  }

  /**
   * Server errors are retried twice, then the call fails.
   */
  public function testRetriesServerErrorsTwice(): void {
    $tokenId = $this->createToken();
    for ($i = 0; $i < 3; $i++) {
      $this->googleApi->queue(503, ['error' => ['code' => 503, 'message' => 'Backend Error']]);
    }
    $this->queueUploadResponse('never-reached');

    try {
      GoogleDriveFile::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'parents' => ['folder-1'],
          'mime_type' => 'text/plain',
          'file_base64' => base64_encode('content'),
          'name' => 'retry.txt',
        ])
        ->execute();
      $this->fail('Expected an exception');
    }
    catch (\Google\Service\Exception $e) {
      $this->assertSame(503, $e->getCode());
    }
    $this->assertCount(3, $this->googleApi->getRequests());
    $this->assertSame(1, $this->googleApi->countPendingResponses());
  }

}
