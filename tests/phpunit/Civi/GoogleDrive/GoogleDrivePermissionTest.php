<?php

namespace Civi\GoogleDrive;

use Civi\Api4\GoogleDrivePermission;
use Civi\GoogleDrive\Test\FakeGoogleApi;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * @group headless
 */
class GoogleDrivePermissionTest extends GoogleDriveTestCase {

  public static function providerPermissions(): array {
    return [
      'user, notified' => [
        ['type' => 'user', 'role' => 'writer', 'email' => 'someone@example.org', 'send_notification_email' => TRUE],
        ['type' => 'user', 'role' => 'writer', 'emailAddress' => 'someone@example.org'],
        'true',
      ],
      'group' => [
        ['type' => 'group', 'role' => 'commenter', 'email' => 'team@example.org'],
        ['type' => 'group', 'role' => 'commenter', 'emailAddress' => 'team@example.org'],
        'false',
      ],
      'domain' => [
        ['type' => 'domain', 'role' => 'reader', 'domain' => 'example.org'],
        ['type' => 'domain', 'role' => 'reader', 'domain' => 'example.org'],
        'false',
      ],
      'anyone' => [
        ['type' => 'anyone', 'role' => 'reader'],
        ['type' => 'anyone', 'role' => 'reader'],
        'false',
      ],
    ];
  }

  /**
   * @dataProvider providerPermissions
   */
  public function testCreatesPermission(array $values, array $expectedBody, string $expectedNotification): void {
    $tokenId = $this->createToken();
    $this->googleApi->queue(200, ['id' => 'permission-1']);

    $result = GoogleDrivePermission::create(FALSE)
      ->setValues($values + ['token_id' => $tokenId, 'id' => 'drive-file-1'])
      ->execute()
      ->single();

    [$request] = $this->googleApi->getRequests();
    $this->assertSame('POST', $request->getMethod());
    $this->assertSame(
      [
        'https://www.googleapis.com/drive/v3/files/drive-file-1/permissions',
        ['fields' => 'id', 'sendNotificationEmail' => $expectedNotification],
      ],
      FakeGoogleApi::getUrlAndQuery($request)
    );
    $this->assertSame('Bearer ' . self::ACCESS_TOKEN, $request->getHeaderLine('Authorization'));
    $this->assertEquals($expectedBody, json_decode((string) $request->getBody(), TRUE));
    // The result is the input; the permission ID isn't returned.
    $this->assertSame('drive-file-1', $result['id']);
    $this->assertSame($values['type'], $result['type']);
  }

  public function testSendsExpirationAsRfc3339(): void {
    $tokenId = $this->createToken();
    $this->googleApi->queue(200, ['id' => 'permission-1']);

    GoogleDrivePermission::create(FALSE)
      ->setValues([
        'token_id' => $tokenId,
        'id' => 'drive-file-1',
        'type' => 'user',
        'role' => 'reader',
        'email' => 'someone@example.org',
        'expiration' => '2027-01-15 10:30:00',
      ])
      ->execute();

    [$request] = $this->googleApi->getRequests();
    $expiration = json_decode((string) $request->getBody(), TRUE)['expirationTime'];
    $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $expiration);
    $this->assertSame(strtotime('2027-01-15 10:30:00'), strtotime($expiration));
  }

  public function testRejectsInvalidExpiration(): void {
    $tokenId = $this->createToken();

    try {
      GoogleDrivePermission::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'id' => 'drive-file-1',
          'type' => 'user',
          'role' => 'reader',
          'email' => 'someone@example.org',
          'expiration' => 'next blursday',
        ])
        ->execute();
      $this->fail('Expected an exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Invalid expiration: next blursday', $e->getMessage());
    }
    $this->assertSame([], $this->googleApi->getRequests());
  }

  public function testFailsOnGoogleError(): void {
    $tokenId = $this->createToken();
    $this->googleApi->queue(400, [
      'error' => [
        'code' => 400,
        'message' => 'Expiration dates cannot be set on this item.',
        'errors' => [['reason' => 'expirationDatesMustBeSetOnUserOrGroup']],
      ],
    ]);

    try {
      GoogleDrivePermission::create(FALSE)
        ->setValues([
          'token_id' => $tokenId,
          'id' => 'drive-file-1',
          'type' => 'anyone',
          'role' => 'reader',
          'expiration' => '2027-01-15',
        ])
        ->execute();
      $this->fail('Expected an exception');
    }
    catch (\Google\Service\Exception $e) {
      $this->assertSame(400, $e->getCode());
      $this->assertStringContainsString('Expiration dates cannot be set on this item.', $e->getMessage());
    }
  }

}
