<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/** Reads a page of this installation. Redirects are followed only to its own sites, and no more than the limit is kept in memory. */
final class PageReader
{
    /**
     * @param string[] $own addresses a redirect may lead to
     * @return array{int,string,bool} status code, HTML and whether the byte limit was reached
     */
    public static function read(ClientInterface $client, string $url, array $own, int $limit): array
    {
        $allowed = array_filter(array_map(static fn(string $u): ?string => self::origin(new Uri($u)), $own));
        if (!in_array(self::origin(new Uri($url)), $allowed, true)) {
            throw new \RuntimeException('The page is outside the configured sites.');
        }
        $code = 0;
        $html = '';
        $cut = false;
        $sink = FnStream::decorate(Utils::streamFor(''), ['write' => static function (string $part) use (&$html, &$cut, $limit): int {
            $room = $limit - strlen($html);
            if (strlen($part) > $room) {
                $html .= substr($part, 0, $room);
                $cut = true;
                return 0; // ends the download
            }
            $html .= $part;
            return strlen($part);
        }]);
        try {
            $client->request('GET', $url, [
                'headers' => ['Accept' => 'text/html'],
                'http_errors' => false,
                'sink' => $sink,
                'on_headers' => static function (ResponseInterface $response) use (&$code, &$html): void {
                    $code = $response->getStatusCode();
                    $html = '';
                },
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => static function ($request, $response, UriInterface $to) use ($allowed): void {
                        if (!in_array(self::origin($to), $allowed, true)) {
                            throw new \RuntimeException('The page leads to another address.');
                        }
                    },
                ],
            ]);
        } catch (\Throwable $e) {
            if (!$cut) {
                throw $e;
            }
        }
        return [$code, $html, $cut];
    }

    private static function origin(UriInterface $uri): ?string
    {
        $scheme = $uri->getScheme();
        $host = $uri->getHost();
        return $host !== '' && $uri->getUserInfo() === '' && in_array($scheme, ['http', 'https'], true)
            ? $scheme . '://' . $host . ':' . ($uri->getPort() ?? ($scheme === 'https' ? 443 : 80))
            : null;
    }
}
