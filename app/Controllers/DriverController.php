<?php

namespace App\Controllers;

use App\Services\CabPush;
use App\Services\CabRecord;
use App\Services\CabService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * The cab driver's phone app. No CRM login: the private link is the key, and it opens
 * only that driver's own cab days.
 *
 *   GET  /driver/{token}                   the app
 *   GET  /driver/{token}/app.webmanifest   lets the phone install it, with this link inside
 *   GET  /driver/{token}/data              the days, as JSON
 *   POST /driver/{token}/save              answers: {items: [{day, leg, v, why, age}], lang, push}
 *   GET  /driver/{token}/save?day=…        the same for one answer, used only when the host's firewall
 *                                          turns a POST away (it has done that on some mobile networks)
 *
 * Saving twice is harmless, which is what makes the GET form and the offline queue safe.
 */
class DriverController
{
    private CabRecord $rec;

    public function __construct()
    {
        $this->rec = (new CabService())->record();
    }

    private function driver(array $args): ?object
    {
        return CabService::ready() ? $this->rec->byToken((string) ($args['token'] ?? '')) : null;
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    private function page(Response $response, string $__view, array $__data = []): Response
    {
        extract($__data);
        ob_start();
        require __DIR__ . '/../Views/driver/' . $__view;
        $response->getBody()->write((string) ob_get_clean());
        return $response;
    }

    public function app(Request $request, Response $response, array $args): Response
    {
        $driver = $this->driver($args);
        if (!$driver) {
            return $this->page($response, 'gone.php')->withStatus(404);
        }
        // Not counted as "opened" here: WhatsApp and others fetch a link just to show a preview. /data is only asked by the app itself.
        return $this->page($response, 'app.php', ['token' => $args['token'], 'driver' => $driver, 'pushKey' => CabPush::publicKey()]);
    }

    public function manifest(Request $request, Response $response, array $args): Response
    {
        $driver = $this->driver($args);
        if (!$driver) {
            return $this->json($response, ['ok' => false], 404);
        }
        $home = '/driver/' . $args['token'];
        $response->getBody()->write((string) json_encode([
            'id' => $home, 'name' => ['pa' => 'ਕੈਬ', 'hi' => 'कैब', 'en' => 'Cab'][$driver->lang] ?? 'Cab', 'short_name' => ['pa' => 'ਕੈਬ', 'hi' => 'कैब', 'en' => 'Cab'][$driver->lang] ?? 'Cab',
            'start_url' => $home, 'scope' => '/driver/', 'display' => 'standalone', 'orientation' => 'portrait', 'background_color' => '#155e75', 'theme_color' => '#155e75', 'lang' => $driver->lang,
            'icons' => [
                ['src' => '/assets/driver/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/driver/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/driver/icon-mask-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $response->withHeader('Content-Type', 'application/manifest+json');
    }

    public function data(Request $request, Response $response, array $args): Response
    {
        $driver = $this->driver($args);
        if (!$driver) {
            return $this->json($response, ['ok' => false, 'gone' => true], 404);
        }
        $this->rec->seen($driver);
        return $this->json($response, $this->rec->forDriver($driver));
    }

    public function save(Request $request, Response $response, array $args): Response
    {
        $driver = $this->driver($args);
        if (!$driver) {
            return $this->json($response, ['ok' => false, 'gone' => true], 404);
        }
        if ($request->getMethod() === 'GET') {
            $q = $request->getQueryParams();
            $b = isset($q['day']) ? ['items' => [$q]] : [];
            $b['lang'] = $q['lang'] ?? null;
        } else {
            $b = $request->getParsedBody();
            $b = is_array($b) ? $b : [];
        }
        $done = [];
        foreach (array_slice(is_array($b['items'] ?? null) ? array_values($b['items']) : [], 0, 60) as $i => $item) {
            try {
                $done[$i] = $this->rec->answer($driver, is_array($item) ? $item : []);
            } catch (\DomainException $e) {
                // Known refusals are final (the phone drops the answer). "Someone else is saving" is not: try again later.
                $done[$i] = in_array($e->getMessage(), ['bad_request', 'not_asked', 'too_soon'], true) ? $e->getMessage() : 'again';
            }
            if ($done[$i] === 'again') {
                break;   // busy, or over the limit: don't hold the server up for the rest, the phone will try again
            }
        }
        $this->rec->setLang($driver, $b['lang'] ?? null);
        $push = isset($b['push']) && $this->rec->setPush($driver, $b['push']);
        return $this->json($response, ['done' => $done, 'push' => $push] + $this->rec->forDriver($driver));
    }
}
