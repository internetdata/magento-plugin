<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use InternetData\Client;
use InternetData\Options;
use InternetData\Result;
use Psr\Http\Message\RequestInterface;

/** One lookup by InternetData's PHP SDK, named as this module's. */
class Lookup
{
    public const VERSION = '1.0.0';

    /** A buyer is waiting: a lookup gets this many seconds, and no second try, which could wait as long as it is told. */
    private const TIMEOUT = 3.0;

    /** @throws \InternetData\InternetDataException */
    public function find(string $apiKey, string $apiUrl, string $ip): Result
    {
        $stack = HandlerStack::create();
        $stack->push(Middleware::mapRequest(static function (RequestInterface $request): RequestInterface {
            $agent = 'internetdata-magento/' . self::VERSION . ' ' . $request->getHeaderLine('User-Agent');
            return $request->withHeader('User-Agent', trim($agent));
        }));
        $client = new Client(new Options(
            apiKey: $apiKey,
            baseUrl: $apiUrl === '' ? Client::DEFAULT_BASE_URL : $apiUrl,
            retries: 0,
            timeout: self::TIMEOUT,
            httpClient: new HttpClient(['handler' => $stack]),
            cache: false,
        ));
        return $client->lookup($ip);
    }
}
