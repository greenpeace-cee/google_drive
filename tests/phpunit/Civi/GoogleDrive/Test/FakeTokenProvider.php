<?php

namespace Civi\GoogleDrive\Test;

use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\GenericProvider;
use Psr\Http\Message\RequestInterface;

/**
 * OAuth provider whose token endpoint answers with a set response.
 *
 * Registered as provider "fake_token" by GoogleDriveTestCase::useFakeTokenProvider().
 */
class FakeTokenProvider extends GenericProvider {

  public static function respond(int $status, array $body): void {
    \Civi::$statics[__CLASS__]['response'] = [$status, $body];
  }

  /**
   * Makes the token request fail without a response, e.g. a network error.
   */
  public static function failWith(\Exception $exception): void {
    \Civi::$statics[__CLASS__]['response'] = $exception;
  }

  public function getResponse(RequestInterface $request) {
    $response = \Civi::$statics[__CLASS__]['response'];
    if ($response instanceof \Exception) {
      throw $response;
    }
    [$status, $body] = $response;
    return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
  }

}
