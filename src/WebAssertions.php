<?php
namespace Starbug\Testing;

use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Generic web assertions for acceptance tests.
 *
 * Tests use this trait to make assertions against the current
 * response state held by the driver. This keeps the driver layer
 * focused on queries and actions, not PHPUnit coupling.
 */
trait WebAssertions {

  /**
   * Assert the last response body contains the given text.
   *
   * @throws RuntimeException if no request has been made.
   */
  protected function assertPageContains(string $text): void {
    $body = $this->getDriver()->getResponseBody();
    Assert::assertStringContainsString($text, $body);
  }

  /**
   * Assert the last response body does not contain the given text.
   *
   * @throws RuntimeException if no request has been made.
   */
  protected function assertPageDoesNotContain(string $text): void {
    $body = $this->getDriver()->getResponseBody();
    Assert::assertStringNotContainsString($text, $body);
  }

  /**
   * Assert an element matching the CSS selector exists and contains text.
   *
   * @throws RuntimeException if the element is not found.
   */
  protected function assertElementContains(string $selector, string $text): void {
    $element = $this->getDriver()->filterOne($selector);
    Assert::assertStringContainsString($text, $element->text(''));
  }

  /**
   * Assert an element matching the CSS selector exists on the page.
   *
   * @throws RuntimeException if no request has been made.
   */
  protected function assertElementExists(string $selector): void {
    $elements = $this->getDriver()->filter($selector);
    Assert::assertGreaterThan(0, $elements->count(), "No element matching '{$selector}' found.");
  }

  /**
   * Assert the current request path matches the expected value.
   *
   * The expected path is normalized through the driver's build() method,
   * so it can be passed as an app-relative or root-relative path.
   */
  protected function assertPathEquals(string $expected): void {
    $expectedPath = $this->getDriver()->build($expected, false);
    $actualPath = $this->getDriver()->getUri()->getPath();
    Assert::assertSame(
      $expectedPath,
      $actualPath,
      "Expected path '{$expectedPath}' does not match actual path '{$actualPath}'."
    );
  }

  /**
   * Assert a link with the given visible text exists and points to the
   * expected app-relative path.
   *
   * Resolves the href against the current page (per RFC 3986) and compares
   * the resulting app-relative path. Use `selectLink` directly if you need
   * to inspect the raw `href` attribute or the resolved absolute URI.
   */
  protected function assertLinkHrefEquals(string $text, string $href): void {
    $link = $this->getDriver()->selectLink($text);
    Assert::assertGreaterThan(0, $link->count(), "Expected link '{$text}' not found.");
    $actual = $this->getDriver()->relativize($link->first()->link()->getUri());
    Assert::assertEquals($href, $actual);
  }

  /**
   * Assert a table contains the expected column headers.
   *
   * @param string $selector CSS selector for the table element.
   * @param array  $expected List of expected header text strings.
   */
  protected function assertTableColumns(string $selector, array $expected): void {
    $selectors = array_map(fn($part) => trim($part) . " th", explode(",", $selector));
    $headers = $this->getDriver()->filter(implode(", ", $selectors));
    $actual = [];
    foreach ($headers as $node) {
      $actual[] = trim($node->textContent);
    }
    foreach ($expected as $column) {
      Assert::assertContains($column, $actual, "Expected column '{$column}' not found in table.");
    }
  }

  /**
   * Assert a downloaded text file contains the expected strings.
   *
   * @param string $url      The URL to download.
   * @param array  $expected List of strings expected in the response.
   */
  protected function assertTextDownloadContains(string $url, array $expected): void {
    $body = $this->getDriver()->download($url);
    foreach ($expected as $text) {
      Assert::assertStringContainsString($text, $body);
    }
  }

  /**
   * Get the driver instance.
   *
   * Implementing classes must provide access to the driver
   * (typically via a protected $driver property).
   */
  abstract protected function getDriver(): WebDriverInterface;
}
