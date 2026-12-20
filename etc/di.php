<?php
namespace Starbug\Testing;

use Psr\Container\ContainerInterface;
use Starbug\Http\UriBuilderInterface;
use function DI\autowire;
use function DI\factory;
use function DI\get;

return [
  DirectDriver::class => autowire()
    ->constructorParameter('jar', get('http.cookie_jar')),
  BrowserDriver::class => factory(function (ContainerInterface $c) {
    $headers = [];
    if ($c->has('testing') && $c->get('testing')) {
      $headers['X-Starbug-Testing'] = 'true';
    }
    return new BrowserDriver(
      $c->get(UriBuilderInterface::class),
      [
        '--headless',
        '--window-size=1200,1100',
        '--disable-gpu',
        '--no-sandbox',
        '--ignore-certificate-errors'
      ],
      $headers
    );
  }),
  WebDriverInterface::class => get(DirectDriver::class),
  ShellDriverInterface::class => get(ShellDriver::class)
];
