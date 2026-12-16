<?php

namespace App\Controllers;

use App\Services\CabLogin;
use App\Services\CabPortal;
use App\Services\CabPush;
use App\Services\CabService;
use App\Services\CabVendors;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * The cab app for the vendor and the staff who ride. Its own sign-in: no CRM login, no CRM session.
 *
 *   GET  /ride, /ride/join/{link}    the app (one page; app.js fills it in)
 *   ANY  /ride/api/{do}              JSON. See api() for the list
 *   POST /ride/upload                one file from the vendor
 *   GET  /ride/file/{id}?k=…         one file, with a signed address that lasts two hours
 *
 * Every API call must carry the header X-Ride: 1. Another website can't add that to a request,
 * which is what protects the sign-in cookie from being used behind someone's back.
 * The host's firewall turns some phones' POSTs away, so the app may send the same data with a GET,
 * in the header X-Ride-Data. Never in the address: addresses end up in logs.
 */
class RideController
{
    private const COOKIE = 'ride';

    private CabPortal $portal;
    private CabVendors $vendors;

    public function __construct()
    {
        $this->portal  = new CabPortal(new CabService());
        $this->vendors = $this->portal->vendors();
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    private static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    private static function cookie(string $value): string
    {
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return self::COOKIE . '=' . $value . '; Path=/ride; Max-Age=' . ($value === '' ? 0 : 34560000) . '; HttpOnly; SameSite=Lax' . ($https ? '; Secure' : '');
    }

    public function app(Request $request, Response $response): Response
    {
        $pushKey = CabVendors::ready() ? CabPush::publicKey() : null;
        ob_start();
        require __DIR__ . '/../Views/ride/app.php';
        $response->getBody()->write((string) ob_get_clean());
        return $response;
    }

    public function manifest(Request $request, Response $response): Response
    {
        $icon = fn(string $f, string $s, string $p): array => ['src' => "/assets/ride/{$f}.png", 'sizes' => $s, 'type' => 'image/png', 'purpose' => $p];
        $response->getBody()->write((string) json_encode(['id' => '/ride', 'name' => 'Cab', 'short_name' => 'Cab', 'start_url' => '/ride', 'scope' => '/ride', 'display' => 'standalone',
            'background_color' => '#ffffff', 'theme_color' => '#1f3f8f', 'icons' => [$icon('icon-192', '192x192', 'any'), $icon('icon-512', '512x512', 'any'), $icon('icon-mask-512', '512x512', 'maskable')]], JSON_UNESCAPED_SLASHES));
        return $response->withHeader('Content-Type', 'application/manifest+json');
    }

    /** Runs $work and turns a refusal into words the app knows ("code") or can show as they are ("text"). */
    private function answer(Response $response, callable $work): Response
    {
        try {
            return $this->json($response, ['ok' => true] + $work());
        } catch (\DomainException $e) {
            $m = $e->getMessage();
            return $this->json($response, ['ok' => false] + ($m !== '' && $m[0] === '@' ? ['code' => substr($m, 1)] : ['text' => $m]), 200);
        }
    }

    public function api(Request $request, Response $response, array $args): Response
    {
        if ($request->getHeaderLine('X-Ride') !== '1') {
            return $this->json($response, ['ok' => false, 'code' => 'bad'], 403);
        }
        if (!CabVendors::ready()) {
            return $this->json($response, ['ok' => false, 'code' => 'soon'], 503);
        }
        $in = $request->getMethod() === 'POST' ? $request->getParsedBody() : json_decode((string) base64_decode($request->getHeaderLine('X-Ride-Data'), true), true);
        $in = is_array($in) ? $in : [];
        $do = $args['do'];
        $ip = self::ip();

        // Without being signed in
        if ($do === 'peek') {
            return $this->answer($response, fn() => CabLogin::peek($in['link'] ?? null));
        }
        if ($do === 'join' || $do === 'login') {
            $token = null;
            $r = $this->answer($response, function () use ($do, $in, $ip, &$token) {
                $token = $do === 'join' ? CabLogin::join($in['link'] ?? null, $in['pin'] ?? null, $in['lang'] ?? null) : CabLogin::signIn($in['phone'] ?? null, $in['pin'] ?? null, $ip);
                $me = CabLogin::who($token);
                CabLogin::setLang($me, $in['lang'] ?? null);   // the one they tapped on the sign-in page
                return ['state' => $this->portal->state($me)];
            });
            return $token === null ? $r : $r->withHeader('Set-Cookie', self::cookie($token));
        }

        $me = CabLogin::who($request->getCookieParams()[self::COOKIE] ?? null);
        if (!$me) {
            return $this->json($response, ['ok' => false, 'code' => 'out'], 401);
        }
        if ($do === 'logout') {
            CabLogin::signOut($me);
            return $this->json($response, ['ok' => true])->withHeader('Set-Cookie', self::cookie(''));
        }
        return $this->answer($response, function () use ($do, $in, $ip, $me) {
            $extra = [];
            switch ($do) {
                case 'state':   break;
                case 'notices': return ['notices' => CabLogin::notices($me, 3, true)];   // asked by the phone when an alert arrives
                case 'money':   return ['months' => $this->portal->money($me)];
                case 'seen':    CabLogin::seen($me, (int) ($in['id'] ?? 0)); break;
                case 'lang':    CabLogin::setLang($me, $in['lang'] ?? null); break;
                case 'push':    CabLogin::setPush($me, $in['push'] ?? null); break;
                case 'cancel':  $this->portal->cancel($me, $in['day'] ?? null, $in['leg'] ?? null, ($in['off'] ?? null) === true); break;
                case 'problem': $extra = ['told' => $this->portal->problem($me, $in)]; break;
                case 'driver':  $extra = ['id' => $this->portal->saveDriver($me, $in)]; break;
                case 'driver-do': $this->portal->driverAction($me, (int) ($in['id'] ?? 0), $in['do'] ?? null); break;
                case 'person':
                case 'details':
                case 'bank':
                    if ($me->kind !== 'vendor') {
                        throw new \DomainException('@bad');
                    }
                    if ($do === 'person') {
                        $this->vendors->answer($me->owner, (int) ($in['id'] ?? 0), $in['say'] ?? null, $in['rate'] ?? null, $in['why'] ?? '');
                    } elseif ($do === 'details') {
                        $this->vendors->saveOwn($me->owner, $in);
                    } else {
                        CabLogin::checkPin($me, $in['pin'] ?? null, $ip);
                        $this->vendors->askBank($me->owner, array_map(fn($v) => is_string($v) ? $v : '', $in));
                    }
                    break;
                default:
                    throw new \DomainException('@bad');
            }
            $me->owner = CabLogin::owner($me->kind, (int) $me->ref_id) ?? $me->owner;   // with what was just changed
            return $extra + ['state' => $this->portal->state($me)];
        });
    }

    public function upload(Request $request, Response $response): Response
    {
        if ($request->getHeaderLine('X-Ride') !== '1' || !CabVendors::ready()) {
            return $this->json($response, ['ok' => false, 'code' => 'bad'], 403);
        }
        $me = CabLogin::who($request->getCookieParams()[self::COOKIE] ?? null);
        if (!$me) {
            return $this->json($response, ['ok' => false, 'code' => 'out'], 401);
        }
        return $this->answer($response, function () use ($request, $me) {
            $b = $request->getParsedBody();
            $this->portal->upload($me, is_array($b) ? $b : [], $request->getUploadedFiles()['file'] ?? null);
            return ['state' => $this->portal->state($me)];
        });
    }

    public function file(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $f  = CabVendors::ready() && CabVendors::signed($id, $request->getQueryParams()['k'] ?? null) ? $this->vendors->file($id) : null;
        return $f ? self::send($response, $this->vendors, $f) : $this->json($response, ['ok' => false], 404);
    }

    /** Pictures and PDFs open in the browser; sheets are downloaded. Also used by the office pages. */
    public static function send(Response $response, CabVendors $vendors, object $file): Response
    {
        $show = str_starts_with($file->mime, 'image/') || $file->mime === 'application/pdf';
        $response->getBody()->write($vendors->read($file));
        return $response->withHeader('Content-Type', $file->mime)
            ->withHeader('Content-Disposition', ($show ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^A-Za-z0-9._ -]/', '_', $file->name) . "\"; filename*=UTF-8''" . rawurlencode($file->name));
    }
}
