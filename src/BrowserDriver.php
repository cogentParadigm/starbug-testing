<?php
namespace Starbug\Testing;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Starbug\Http\UriBuilderInterface;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Panther\Client as PantherClient;
use Throwable;

/**
 * BrowserDriver runs requests through a real browser using Symfony Panther.
 */
class BrowserDriver extends AbstractWebDriver {

  protected ?PantherClient $client = null;
  protected bool $shutdownRegistered = false;

  /**
   * @param UriBuilderInterface $uriBuilder The URI builder for the app.
   * @param string[]|null $chromeArguments Chrome arguments. Null uses Panther defaults.
   * @param array<string, string> $headers Extra HTTP headers sent with every browser request.
   */
  public function __construct(
    UriBuilderInterface $uriBuilder,
    protected ?array $chromeArguments = null,
    protected array $headers = []
  ) {
    parent::__construct($uriBuilder);
  }

  public function request(
    string $method,
    string $path,
    array $data = [],
    array $headers = []
  ): ResponseInterface {
    if (strtoupper($method) !== 'GET') {
      throw new RuntimeException('BrowserDriver requests must use browser form actions.');
    }

    $this->getClient()->request($method, $this->build($path, true));
    $this->syncState();

    return $this->lastResponse;
  }

  public function getCookie(string $name): ?string {
    return $this->getClient()->getCookieJar()->get($name)?->getValue();
  }

  public function pressButton(string $button): void {
    $client = $this->getClient();
    $btn = $client->getCrawler()->selectButton($button);
    if ($btn->count() === 0) {
      throw new RuntimeException("Button '{$button}' not found.");
    }

    $values = $this->formValues;
    $this->formValues = [];
    $this->submitAndWait($btn->first()->form(), $values);
  }

  public function submitForm(string $path, array $data, ?string $formSelector = null): void {
    $this->request('GET', $path);
    $client = $this->getClient();
    $crawler = $client->getCrawler();
    $formNode = $formSelector === null
      ? $crawler->filter('form')
      : $crawler->filter($formSelector);

    if ($formNode->count() === 0) {
      throw new RuntimeException(
        "No form found" . ($formSelector ? " matching '{$formSelector}'" : "") . " on page {$path}."
      );
    }

    $formCrawler = $formNode->first();
    $submit = $formCrawler->filter('button[type="submit"], input[type="submit"], button:not([type])');
    $form = $submit->count() > 0 ? $submit->first()->form() : $formCrawler->form();
    $this->submitAndWait($form, $data);
  }

  public function reset(): void {
    if ($this->client !== null) {
      $this->client->quit();
      $this->client = null;
    }
    parent::reset();
  }

  public function __destruct() {
    try {
      $this->reset();
    } catch (Throwable) {
    }
  }

  protected function submitAndWait(Form $form, array $values): void {
    $webDriver = $this->getClient()->getWebDriver();
    $webDriver->executeScript('window.__starbugPendingSubmit = true;');
    $this->getClient()->submit($form, $values);

    $deadline = microtime(true) + 10;
    do {
      try {
        $ready = $webDriver->executeScript(
          'return !window.__starbugPendingSubmit && document.readyState === "complete";'
        );
      } catch (Throwable) {
        $ready = false;
      }
      if ($ready) {
        break;
      }
      usleep(100000);
    } while (microtime(true) < $deadline);

    $this->syncState();
  }

  protected function getClient(): PantherClient {
    if ($this->client === null) {
      $this->client = PantherClient::createChromeClient(
        null,
        $this->chromeArguments,
        [],
        (string) $this->uriBuilder->getBaseUri()
      );
      if (!$this->shutdownRegistered) {
        register_shutdown_function(function () {
          try {
            $this->reset();
          } catch (Throwable) {
          }
        });
        $this->shutdownRegistered = true;
      }
      $this->applyHeaders();
    }
    return $this->client;
  }

  protected function applyHeaders(): void {
    if (empty($this->headers)) {
      return;
    }

    $webDriver = $this->getClient()->getWebDriver();
    $webDriver->executeCustomCommand(
      '/session/:sessionId/goog/cdp/execute',
      'POST',
      ['cmd' => 'Network.enable', 'params' => (object) []]
    );
    $webDriver->executeCustomCommand(
      '/session/:sessionId/goog/cdp/execute',
      'POST',
      [
        'cmd' => 'Network.setExtraHTTPHeaders',
        'params' => (object) ['headers' => (object) $this->headers],
      ]
    );
  }

  protected function syncState(): void {
    $webDriver = $this->getClient()->getWebDriver();
    $this->uri = new Uri($webDriver->getCurrentURL());
    $this->lastBody = $webDriver->getPageSource();
    $this->lastResponse = new Response(200, [], $this->lastBody);
    $this->invalidateDomState();
  }
}
