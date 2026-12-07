<?php

namespace Civi\GoogleDrive\Test;

use Civi\Api4\Utils\GoogleDriveTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Replaces Google's API with queued responses and records the requests.
 *
 * Requests are recorded by the innermost handler, after the Google client's
 * middleware has added the Authorization header.
 */
class FakeGoogleApi {

  /**
   * @var \GuzzleHttp\Handler\MockHandler
   */
  private $handler;

  /**
   * @var \Psr\Http\Message\RequestInterface[]
   */
  private $requests = [];

  public function __construct() {
    $this->handler = new MockHandler();
    $recordingHandler = function (RequestInterface $request, array $options) {
      $this->requests[] = $request;
      return ($this->handler)($request, $options);
    };
    // Same options as Google\Client::createDefaultHttpClient().
    \Civi::$statics[GoogleDriveTrait::class]['httpClient'] = new Client([
      'base_uri' => \Google\Client::API_BASE_PATH,
      'http_errors' => FALSE,
      'handler' => HandlerStack::create($recordingHandler),
    ]);
  }

  public function queue(int $status, array $body): void {
    $this->handler->append(
      new Response($status, ['Content-Type' => 'application/json; charset=UTF-8'], json_encode($body))
    );
  }

  /**
   * @return \Psr\Http\Message\RequestInterface[]
   */
  public function getRequests(): array {
    return $this->requests;
  }

  public function countPendingResponses(): int {
    return $this->handler->count();
  }

  /**
   * Returns the URL without query and the parsed query of a request.
   */
  public static function getUrlAndQuery(RequestInterface $request): array {
    $uri = $request->getUri();
    parse_str($uri->getQuery(), $query);
    ksort($query);
    return [(string) $uri->withQuery(''), $query];
  }

  /**
   * Splits a multipart/related request body into its parts.
   *
   * @return array[]
   *   Each part with 'headers' (lowercase names) and the decoded 'body'.
   */
  public static function getMultipartParts(RequestInterface $request): array {
    if (!preg_match('/boundary=([^;]+)/', $request->getHeaderLine('Content-Type'), $matches)) {
      throw new \RuntimeException('Request is not multipart: ' . $request->getHeaderLine('Content-Type'));
    }
    $boundary = trim($matches[1], '"');
    $body = (string) $request->getBody();
    $chunks = explode('--' . $boundary, $body);
    $parts = [];
    // Skip the preamble and the closing "--".
    foreach (array_slice($chunks, 1, -1) as $chunk) {
      [$rawHeaders, $content] = explode("\r\n\r\n", ltrim($chunk, "\r\n"), 2);
      $headers = [];
      foreach (explode("\r\n", $rawHeaders) as $line) {
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower(trim($name))] = trim($value);
      }
      $content = preg_replace('/\r\n$/', '', $content);
      if (($headers['content-transfer-encoding'] ?? '') === 'base64') {
        $content = base64_decode($content);
      }
      $parts[] = ['headers' => $headers, 'body' => $content];
    }
    return $parts;
  }

}
