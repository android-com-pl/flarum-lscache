<?php

namespace Acpl\FlarumLSCache\Middleware;

use Acpl\FlarumLSCache\LSCache;
use Dflydev\FigCookies\FigResponseCookies;
use Flarum\Http\CookieFactory;
use Flarum\Http\SessionConfig;
use Illuminate\Contracts\Session\Session;
use Psr\Http\Message\{ResponseInterface, ResponseInterface as Response, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

class LoginMiddleware implements MiddlewareInterface
{
    public function __construct(protected CookieFactory $cookie, protected SessionConfig $sessionConfig)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (
            $request->getAttribute('routeName') === 'login'
            && $request->getMethod() === 'POST'
            && $response->getStatusCode() === 200
        ) {
            return $this->withVaryCookie($response, $request->getAttribute('session'));
        }

        return $response;
    }

    private function withVaryCookie(Response $response, Session $session): Response
    {
        $maxAge = $this->sessionConfig->cookieExpiresOnClose()
            ? null
            : $this->sessionConfig->lifetime() * 60;

        return FigResponseCookies::set(
            $response,
            $this->cookie->make(LSCache::VARY_COOKIE, $session->token(), $maxAge),
        );
    }
}
