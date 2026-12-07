<?php

namespace Civi\Api4\Utils;

use Civi\Api4\OAuthSysToken;
use Google\Client;
use Google\Service\Drive\DriveFile;

trait GoogleDriveTrait {

  protected function getDriveService(array $item) {
    $client = new Client();
    if (isset(\Civi::$statics[__TRAIT__]['httpClient'])) {
      // Set by tests to fake Google's API.
      $client->setHttpClient(\Civi::$statics[__TRAIT__]['httpClient']);
    }
    $client->setConfig('retry', ['retries' => 2]);
    $client->addScope(\Google\Service\Drive::DRIVE);
    $client->setAccessToken($this->getAccessToken((int) $item['token_id']));
    return new \Google\Service\Drive($client);
  }

  /**
   * Returns a valid access token, refreshed if it is about to expire.
   *
   * The token is used, not shown, so the caller needs no OAuth permissions.
   */
  private function getAccessToken(int $tokenId): string {
    $refreshStart = \CRM_Utils_Time::time();
    $result = OAuthSysToken::refresh(FALSE)
      ->addWhere('id', '=', $tokenId)
      ->execute();
    $token = $result->first();
    if ($token === NULL) {
      // A failed refresh leaves the token out of the result and adds an error.
      $errors = $result->getErrors();
      if (!$errors) {
        throw new \CRM_Core_Exception("OAuth token $tokenId does not exist");
      }
      // If the provider rejected the token just now, its reason is stored on the token.
      $reason = $errors[0]->getMessage();
      $rejection = OAuthSysToken::get(FALSE)
        ->addSelect('error')
        ->addWhere('id', '=', $tokenId)
        ->execute()
        ->first()['error'] ?? NULL;
      if (($rejection['time'] ?? 0) >= $refreshStart && ($rejection['error'] ?? NULL) === $reason) {
        $reason = ($rejection['error_description'] ?? '') ?: $reason;
      }
      throw new \CRM_Core_Exception("Could not refresh OAuth token $tokenId: $reason");
    }
    if (empty($token['access_token']) || $token['expires'] < \CRM_Utils_Time::time()) {
      throw new \CRM_Core_Exception("OAuth token $tokenId is not valid");
    }
    return $token['access_token'];
  }

  protected function addFileToResponse(DriveFile $file, array &$item) {
    $item['id'] = $file->getId();
    $item['web_content_link'] = $file->getWebContentLink();
    $item['web_view_link'] = $file->getWebViewLink();
  }

}
