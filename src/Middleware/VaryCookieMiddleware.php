<?php

namespace Acpl\FlarumLSCache\Middleware;

use Acpl\FlarumLSCache\CacheHeader;
use Acpl\FlarumLSCache\LSCache;
use Dflydev\FigCookies\FigResponseCookies;
use Flarum\Http\CookieFactory;
use Flarum\Http\RequestUtil;
use Flarum\Http\SessionConfig;
use Illuminate\Contracts\Session\Session;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

class VaryCookieMiddleware implements MiddlewareInterface
{
    public function __construct(protected CookieFactory $cookie, protected SessionConfig $sessionConfig)
    {
    }

    /**
     * @see https://docs.litespeedtech.com/lscache/devguide/advanced/#cache-varies
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $request->getAttribute('session');
        $response = $handler->handle($request);

        $response = $response->withHeader(
            CacheHeader::VARY,
            "cookie={$this->cookie->getName(LSCache::VARY_COOKIE)},cookie={$this->cookie->getName('remember')},cookie=locale",
        );

        $user = RequestUtil::getActor($request);

        if ($user->isGuest() || in_array($request->getAttribute('routeName'), ['logout', 'globalLogout'], true)) {
            return $response;
        }

        return $this->withVaryCookie($response, $session);
    }

    private function withVaryCookie(ResponseInterface $response, ?Session $session): ResponseInterface
    {
        if (! $session) {
            return $response;
        }

        $maxAge = $this->sessionConfig->cookieExpiresOnClose()
            ? null
            : $this->sessionConfig->lifetime() * 60;

        return FigResponseCookies::set(
            $response,
            $this->cookie->make(LSCache::VARY_COOKIE, $session->token(), $maxAge),
        );
    }
}
