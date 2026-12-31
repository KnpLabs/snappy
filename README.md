<div align="center">
    <img src="snappy_banner.png" alt="Snappy Banner">
    <p style="text-align: center;"><b>A PHP library for generating PDF files from HTML</b></p>
</div>

<p align="center">
    <a href=""><img src="https://github.com/KnpLabs/snappy/actions/workflows/build.yaml/badge.svg" alt="Build Status"></a>
    <a href="#contributors"><img src="https://img.shields.io/github/contributors/KnpLabs/snappy" alt="Contributors"></a>
    <a href="#license"><img src="https://img.shields.io/github/license/KnpLabs/snappy" alt="License"></a>
    <a href="https://phpunit.de/index.html"><img src="https://img.shields.io/badge/tested%20with-phpunit-green" alt="Tested with PHPUnit"></a>
</p>

<hr/>

> [!WARNING]
> You are on the v2 branch.
> That implies this version is under active development and has not been released yet: its API may change at any time and it is not ready for production.
> For the stable version, see the [`master`](https://github.com/KnpLabs/snappy/tree/master) branch (`1.x`).

## About Snappy

Snappy is a PHP library that allows you to generate PDF files from HTML.

## Table of contents

- [Installation](#installation)
- [Usage](#usage)
  - [Standalone PHP](#standalone-php)
  - [Symfony](#symfony)
- [Examples of use](#examples-of-use)
  - [Dompdf](#dompdf)
  - [wkhtmltopdf](#wkhtmltopdf)
  - [Writing a custom adapter](#writing-a-custom-adapter)
- [Bugs and Support](#bugs-and-support)
- [Contributing](#contributing)
- [Contributors](#contributors)
- [License](#license)

## Installation

To try the development branch, use PHP 8.2 or later and Composer in a new project.

```shell
composer require knplabs/knp-snappy:dev-v2-unstable nyholm/psr7
```

`knplabs/knp-snappy` includes all the components below. You do not need to install them separately.
The examples use `nyholm/psr7` for its PSR-17 stream and URI factories.

| Component | Purpose |
| --- | --- |
| [`knplabs/snappy-core`](src/Core) | Frontends, adapter interfaces and shared options |
| [`knplabs/snappy-dompdf`](src/Backend/Dompdf) | Render in PHP with Dompdf |
| [`knplabs/snappy-wkhtmltopdf`](src/Backend/WkHtmlToPdf) | Run a locally installed `wkhtmltopdf` executable |
| [`knplabs/snappy-bundle`](src/Framework/Symfony) | Configure named backends in Symfony |

## Usage

### Standalone PHP

Choose a frontend for your input and a backend to render it. Save this as `invoice.php` next to
`composer.json` and run `php invoice.php` to write a PDF.

```php
<?php

use KNPLabs\Snappy\Backend\Dompdf\DompdfFactory;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Frontend\HtmlToPdf;
use Nyholm\Psr7\Factory\Psr17Factory;

require __DIR__.'/vendor/autoload.php';

$psr17 = new Psr17Factory();
$dompdf = new DompdfFactory($psr17);
$options = Options::create()->withPageOrientation(PageOrientation::Portrait);
$pdf = new HtmlToPdf($dompdf->create($options), $psr17);

$stream = $pdf->generateFromHtml('<h1>Invoice 42</h1>');
file_put_contents(__DIR__.'/invoice.pdf', (string) $stream);
```

Each [frontend](src/Core/Frontend) takes an adapter and a stream factory. Its generation
method returns a PSR-7 `StreamInterface`. Choose a frontend that matches your input.

| Input | Frontend | Method |
| --- | --- | --- |
| HTML string | `HtmlToPdf` | `generateFromHtml()` |
| `SplFileInfo` | `HtmlFileToPdf` | `generateFromHtmlFile()` |
| `DOMDocument` | `DOMDocumentToPdf` | `generateFromDOMDocument()` |
| PSR-7 stream | `StreamToPdf` | `generateFromStream()` |
| PSR-7 URI | `UriToPdf` | `generateFromUri()` (requires a URI adapter such as wkhtmltopdf) |

### Symfony

Enable the bundle by adding this entry to the array in `config/bundles.php`.

```php
KNPLabs\Snappy\Framework\Symfony\SnappyBundle::class => ['all' => true],
```

Define a backend called `invoices` in `config/packages/snappy.yaml`. If your application
already provides a PSR-17 stream factory, you can omit the `services` section.

```yaml
services:
    Nyholm\Psr7\Factory\Psr17Factory: null
    Psr\Http\Message\StreamFactoryInterface: '@Nyholm\Psr7\Factory\Psr17Factory'

snappy:
    backends:
        invoices:
            dompdf:
                options:
                    pageOrientation: landscape
```

The bundle uses the argument name to select the backend. Type-hint the adapter **interface**
for the input you have and name the argument `$invoices` to select the backend above.

```php
<?php

namespace App\Service;

use KNPLabs\Snappy\Core\Backend\Adapter\HtmlToPdf;
use Psr\Http\Message\StreamInterface;

final readonly class InvoiceRenderer
{
    public function __construct(private HtmlToPdf $invoices) {}

    public function render(string $html): StreamInterface
    {
        return $this->invoices->generateFromHtml($html);
    }
}
```

## Examples of use

Append any of the following examples to `invoice.php`. `withOptions()` returns a new instance
and leaves the original settings intact. Pass an `Options` object to replace the settings or
a callback to update the current ones. Both backends support page orientation.
`withExtraOptions()` replaces the backend-specific options.

### Dompdf

Dompdf runs in PHP and needs no external executable. Composer installs `dompdf/dompdf` 3.x
and checks its required PHP extensions. Pass constructor settings under `construct` and
options for Dompdf's `output()` method under `output`.

```php
$landscape = $pdf->withOptions(static fn (Options $current) => $current
    ->withPageOrientation(PageOrientation::Landscape)
    ->withExtraOptions([
        'construct' => ['defaultPaperSize' => 'A4'],
        'output' => ['compress' => false],
    ]));

$stream = $landscape->generateFromHtml('<h1>Quarterly report</h1>');
file_put_contents(__DIR__.'/report.pdf', (string) $stream);
```

### wkhtmltopdf

[Install wkhtmltopdf](https://wkhtmltopdf.org/downloads.html) separately. Only render trusted
content. Put the executable on `PATH` or pass its full path as `binary`. The factory needs a
timeout in seconds and both a stream factory and a URI factory.

The example uses `HtmlFileToPdf` with an explicit `.html` extension. wkhtmltopdf 0.12.6.1
can fail to load the extensionless temporary file that `HtmlToPdf` creates for this backend.

Pass a list of [extra option objects](src/Backend/WkHtmlToPdf/ExtraOption). Each one
corresponds to a command-line option. For example, `PageSize` sets `--page-size`.

```php
use KNPLabs\Snappy\Backend\WkHtmlToPdf\ExtraOption\PageSize;
use KNPLabs\Snappy\Backend\WkHtmlToPdf\WkHtmlToPdfFactory;
use KNPLabs\Snappy\Core\Frontend\HtmlFileToPdf;

$wkhtmltopdf = new WkHtmlToPdfFactory(
    binary: 'wkhtmltopdf',
    timeout: 30,
    streamFactory: $psr17,
    uriFactory: $psr17,
);
$letter = $options->withExtraOptions([new PageSize('Letter')]);
$receipt = new HtmlFileToPdf($wkhtmltopdf->create($letter), $psr17);

$file = new SplFileInfo(__DIR__.'/receipt.html');
file_put_contents($file->getPathname(), '<h1>Receipt 42</h1>');
$stream = $receipt->generateFromHtmlFile($file);
file_put_contents(__DIR__.'/receipt.pdf', (string) $stream);
```

### Writing a custom adapter

Implement the [adapter interface](src/Core/Backend/Adapter) for the input your renderer accepts.
For example, a PDF service that accepts HTML and returns PDF bytes needs just two methods.

1. `generateFromHtml()` calls the renderer and wraps the bytes in a PSR-7 stream.
2. `withOptions()` returns an adapter with the new settings. If given a callback, apply it to
   the current options first.

This adapter takes a callback so you can try it locally before connecting a remote service.

```php
use KNPLabs\Snappy\Core\Backend\Adapter\HtmlToPdf as HtmlAdapter;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final readonly class ServiceAdapter implements HtmlAdapter
{
    /** @param Closure(string, Options): string $render */
    public function __construct(
        private Closure $render,
        private StreamFactoryInterface $streams,
        private Options $options,
    ) {}

    public function generateFromHtml(string $html): StreamInterface
    {
        $bytes = ($this->render)($html, $this->options);

        return $this->streams->createStream($bytes);
    }

    public function withOptions(callable|Options $options): static
    {
        $next = is_callable($options) ? $options($this->options) : $options;

        return new self($this->render, $this->streams, $next);
    }
}

$render = static fn (string $html, Options $settings): string =>
    (string) $dompdf->create($settings)->generateFromHtml($html);

$adapter = new ServiceAdapter($render, $psr17, $options);
$custom = new HtmlToPdf($adapter, $psr17);
$stream = $custom->generateFromHtml('<h1>Delivery note 42</h1>');
file_put_contents(__DIR__.'/delivery.pdf', (string) $stream);
```

To use a hosted renderer, replace `$render` with a call to its client. Translate
`$settings->pageOrientation` and the supported extra options into the client's parameters.
Check the response before returning the PDF bytes so a failed request raises an exception
instead of writing an error page to the PDF file.

## Bugs and Support

If you have any questions or problems with Snappy, please open a **detailed** issue and we will be happy to help you !

## Contributing

Any contribution is welcome, whether it is a bug report, a feature request, a pull request or simply a question.

### Contributing Guide

Read the [CONTRIBUTING.md](CONTRIBUTING.md) file to learn how to contribute to Snappy.

### Code of Conduct

This project and everyone participating in it is governed by the [Code of Conduct](CODE_OF_CONDUCT.md).

Contributing to Snappy means you agree to uphold this code.

## Contributors

![Contributors][gh-contributors-image]

[gh-contributors-image]: https://contrib.rocks/image?repo=KnpLabs/snappy


## License

Snappy is released under the MIT License. See the bundled [LICENSE](LICENSE) file for details.
