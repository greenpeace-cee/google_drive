<?php

namespace Civi\GoogleDrive;

use Civi\Api4\OAuthClient;
use Civi\GoogleDrive\Test\GoogleDriveTestCase;

/**
 * @group headless
 */
class OAuthProviderTest extends GoogleDriveTestCase {

  /**
   * The provider asks Google for offline access to Drive, so a refresh token
   * is issued and the user can pick the account.
   */
  public function testAuthorizationUrlRequestsOfflineDriveAccess(): void {
    $client = OAuthClient::create(FALSE)
      ->setValues(['provider' => 'google_drive', 'guid' => 'test-client-id', 'secret' => 'test-client-secret'])
      ->execute()
      ->single();

    $provider = \Civi::service('oauth2.league')->createProvider($client);
    $url = $provider->getAuthorizationUrl(['redirect_uri' => 'https://civicrm.example.org/civicrm/oauth-client/return']);

    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    $this->assertSame('test-client-id', $params['client_id']);
    $this->assertSame('offline', $params['access_type']);
    $this->assertSame('select_account consent', $params['prompt']);
    $this->assertContains('https://www.googleapis.com/auth/drive', explode(' ', $params['scope']));
  }

}
