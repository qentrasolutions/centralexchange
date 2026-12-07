<?php

declare(strict_types=1);

namespace Tx9\Webclient;

use Tx9\Http\Request;
use Tx9\Http\Response;
use Tx9\Provisioning\AddressBook;
use Tx9\Provisioning\Provisioning;
use Tx9\Telephony\MobileDevices;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Telefonbuch der Anlage per CardDAV (RFC 6352), nur lesend, unter /carddav.
 *
 * Gedacht für per QR-Code verbundene Smartphones: Linphone sucht darin über
 * remote_contact_directory (REPORT addressbook-query), andere Apps können das
 * Adressbuch auch ganz abgleichen (PROPFIND, addressbook-multiget,
 * sync-collection). Anmeldung mit dem SIP-Zugang des Smartphones, per Digest
 * (verlangt Linphone) oder Basic. Ein gesperrtes Smartphone verliert damit
 * auch den Zugriff auf das Telefonbuch.
 */
final class CardDavController
{
    public const PATH = '/carddav';
    public const REALM = 'TX9';
    /** Realm vor der Umbenennung: Antworten damit werden weiter angenommen */
    public const LEGACY_REALM = 'CENX';
    private const NONCE_SECONDS = 300;
    private const MAX_RESULTS = 500;

    private const NS_DAV = 'DAV:';
    private const NS_CARD = 'urn:ietf:params:xml:ns:carddav';
    private const NS_CS = 'http://calendarserver.org/ns/';

    public function __construct(
        private readonly MobileDevices $devices,
        private readonly AddressBook $book,
        private readonly Provisioning $provisioning,
        private readonly string $secret,
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($request->method === 'OPTIONS') {
            return self::options();
        }
        $account = $this->authenticate($request);
        if ($account instanceof Response) {
            return $account;
        }
        $userId = $account['device']['user_id'] === null ? null : (int) $account['device']['user_id'];
        $cards = $this->book->cards($userId, $this->provisioning->host((string) $request->header('Host')));
        $card = null;
        if ($request->path !== self::PATH) {
            $uid = preg_match('#^' . self::PATH . '/([a-z]+-[0-9]+)\.vcf$#', $request->path, $m) === 1 ? $m[1] : '';
            foreach ($cards as $candidate) {
                if ($candidate['uid'] === $uid) {
                    $card = $candidate;
                }
            }
            if ($card === null) {
                return self::text('Not Found', 404);
            }
        }

        return match ($request->method) {
            'GET', 'HEAD' => $card === null
                ? self::text("CardDAV\n", 200)
                : new Response($card['vcard'], 200, [
                    'Content-Type' => 'text/vcard; charset=utf-8',
                    'ETag' => $card['etag'],
                    'Cache-Control' => 'no-store',
                ]),
            'PROPFIND' => $this->propfind($request, $cards, $card),
            'REPORT' => $card === null ? $this->report($request, $cards) : self::text('Bad Request', 400),
            'PUT', 'DELETE', 'MKCOL', 'PROPPATCH', 'MOVE', 'COPY', 'POST' => self::text(
                "Das Telefonbuch ist nur lesbar.\n",
                403,
            ),
            default => self::text('Method Not Allowed', 405),
        };
    }

    // --------------------------------------------------------------- Anmeldung

    /**
     * @return array{device: array<string, mixed>, extension: array<string, mixed>}|Response
     */
    private function authenticate(Request $request): array|Response
    {
        $header = (string) ($request->header('Authorization')
            ?? $request->server('REDIRECT_HTTP_AUTHORIZATION')
            ?? '');
        $digest = $request->server('PHP_AUTH_DIGEST');
        if ($digest !== null && $digest !== '') {
            $header = 'Digest ' . $digest;
        }

        $stale = false;
        if (stripos($header, 'Digest ') === 0) {
            $params = self::parseDigest(substr($header, 7));
            $account = $this->devices->active((string) ($params['username'] ?? ''));
            if ($account !== null) {
                $result = $this->verifyDigest($params, $request, (string) $account['device']['sip_secret']);
                if ($result === true) {
                    return $account;
                }
                $stale = $result === 'stale';
            }
        } elseif ($request->basicAuth() !== null) {
            [$user, $password] = $request->basicAuth();
            $account = $this->devices->active($user);
            if ($account !== null && hash_equals((string) $account['device']['sip_secret'], $password)) {
                return $account;
            }
        }

        $challenge = sprintf(
            'Digest realm="%s", qop="auth", algorithm=MD5, nonce="%s", opaque="%s"%s',
            self::REALM,
            $this->nonce(time()),
            md5(self::REALM),
            $stale ? ', stale=true' : '',
        );

        return new Response("Unauthorized\n", 401, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'WWW-Authenticate' => $challenge,
        ]);
    }

    private function nonce(int $time): string
    {
        return $time . '.' . substr(hash_hmac('sha256', (string) $time, $this->secret), 0, 32);
    }

    /**
     * @param array<string, string> $p
     */
    private function verifyDigest(array $p, Request $request, string $password): bool|string
    {
        foreach (['username', 'realm', 'nonce', 'uri', 'response'] as $key) {
            if (!isset($p[$key])) {
                return false;
            }
        }
        if (
            !in_array($p['realm'], [self::REALM, self::LEGACY_REALM], true)
            || preg_match('/^([0-9]{1,12})\.[0-9a-f]{32}$/', $p['nonce'], $m) !== 1
        ) {
            return false;
        }
        if (!hash_equals($this->nonce((int) $m[1]), $p['nonce'])) {
            return false;
        }
        // Die angegebene URI muss zu dieser Anfrage gehören
        $uriPath = Request::normalizePath((string) parse_url($p['uri'], PHP_URL_PATH));
        if ($uriPath !== $request->path) {
            return false;
        }
        $ha1 = md5($p['username'] . ':' . $p['realm'] . ':' . $password);
        $ha2 = md5($request->method . ':' . $p['uri']);
        $expected = isset($p['qop'])
            ? md5(implode(':', [$ha1, $p['nonce'], $p['nc'] ?? '', $p['cnonce'] ?? '', $p['qop'], $ha2]))
            : md5($ha1 . ':' . $p['nonce'] . ':' . $ha2);
        if (!hash_equals($expected, strtolower($p['response']))) {
            return false;
        }

        return time() - (int) $m[1] > self::NONCE_SECONDS ? 'stale' : true;
    }

    /**
     * @return array<string, string>
     */
    private static function parseDigest(string $header): array
    {
        preg_match_all('/([a-zA-Z]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^\s,]+))/', $header, $matches, PREG_SET_ORDER);
        $params = [];
        foreach ($matches as $match) {
            $params[strtolower($match[1])] = ($match[2] ?? '') !== '' ? stripslashes($match[2]) : ($match[3] ?? '');
        }

        return $params;
    }

    // ---------------------------------------------------------------- PROPFIND

    /**
     * @param list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}> $cards
     * @param array{uid: string, vcard: string, etag: string}|null $card
     */
    private function propfind(Request $request, array $cards, ?array $card): Response
    {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $root = self::multistatus($xml);
        if ($card !== null) {
            $root->appendChild(self::cardResponse($xml, $card, false));

            return self::xmlResponse($xml);
        }

        $ctag = AddressBook::ctag($cards);
        $collection = $xml->createElementNS(self::NS_DAV, 'd:response');
        $collection->appendChild($xml->createElementNS(self::NS_DAV, 'd:href', self::PATH . '/'));
        $prop = self::propstat($xml, $collection);
        $type = $xml->createElementNS(self::NS_DAV, 'd:resourcetype');
        $type->appendChild($xml->createElementNS(self::NS_DAV, 'd:collection'));
        $type->appendChild($xml->createElementNS(self::NS_CARD, 'card:addressbook'));
        $prop->appendChild($type);
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:displayname', 'Telefonbuch'));
        foreach (['current-user-principal', 'principal-URL', 'owner'] as $name) {
            $el = $xml->createElementNS(self::NS_DAV, 'd:' . $name);
            $el->appendChild($xml->createElementNS(self::NS_DAV, 'd:href', self::PATH . '/'));
            $prop->appendChild($el);
        }
        $home = $xml->createElementNS(self::NS_CARD, 'card:addressbook-home-set');
        $home->appendChild($xml->createElementNS(self::NS_DAV, 'd:href', self::PATH . '/'));
        $prop->appendChild($home);
        $prop->appendChild($xml->createElementNS(self::NS_CS, 'cs:getctag', $ctag));
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:sync-token', self::syncToken($ctag)));
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:getetag', '"' . $ctag . '"'));
        $reports = $xml->createElementNS(self::NS_DAV, 'd:supported-report-set');
        foreach (
            [
                [self::NS_CARD, 'card:addressbook-query'],
                [self::NS_CARD, 'card:addressbook-multiget'],
                [self::NS_DAV, 'd:sync-collection'],
            ] as [$ns, $name]
        ) {
            $report = $xml->createElementNS(self::NS_DAV, 'd:supported-report');
            $inner = $xml->createElementNS(self::NS_DAV, 'd:report');
            $inner->appendChild($xml->createElementNS($ns, $name));
            $report->appendChild($inner);
            $reports->appendChild($report);
        }
        $prop->appendChild($reports);
        $privileges = $xml->createElementNS(self::NS_DAV, 'd:current-user-privilege-set');
        $privilege = $xml->createElementNS(self::NS_DAV, 'd:privilege');
        $privilege->appendChild($xml->createElementNS(self::NS_DAV, 'd:read'));
        $privileges->appendChild($privilege);
        $prop->appendChild($privileges);
        $root->appendChild($collection);

        if ($request->header('Depth') === '1') {
            foreach ($cards as $c) {
                $root->appendChild(self::cardResponse($xml, $c, false));
            }
        }

        return self::xmlResponse($xml);
    }

    // ------------------------------------------------------------------ REPORT

    /**
     * @param list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}> $cards
     */
    private function report(Request $request, array $cards): Response
    {
        $body = new DOMDocument();
        if (trim($request->body()) === '' || !@$body->loadXML($request->body(), LIBXML_NONET)) {
            return self::text('Bad Request', 400);
        }
        $xpath = new DOMXPath($body);
        $xpath->registerNamespace('d', self::NS_DAV);
        $xpath->registerNamespace('card', self::NS_CARD);
        $root = $body->documentElement;
        if ($root === null) {
            return self::text('Bad Request', 400);
        }
        $withData = $xpath->query('//card:address-data')?->length > 0 || $root->localName === 'addressbook-multiget';

        $selected = match ($root->localName) {
            'addressbook-query' => self::query($xpath, $cards),
            'addressbook-multiget' => self::multiget($xpath, $cards),
            'sync-collection' => $cards,
            default => null,
        };
        if ($selected === null) {
            return self::text('Unsupported report', 403);
        }

        $xml = new DOMDocument('1.0', 'UTF-8');
        $out = self::multistatus($xml);
        foreach ($selected as $card) {
            $out->appendChild(self::cardResponse($xml, $card, $withData));
        }
        if ($root->localName === 'sync-collection') {
            $token = self::syncToken(AddressBook::ctag($cards));
            $out->appendChild($xml->createElementNS(self::NS_DAV, 'd:sync-token', $token));
        }

        return self::xmlResponse($xml);
    }

    /**
     * addressbook-query (RFC 6352, 8.6): prop-filter mit text-match, anyof/allof, Limit.
     *
     * @param list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}> $cards
     * @return list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}>
     */
    private static function query(DOMXPath $xpath, array $cards): array
    {
        $filter = $xpath->query('/card:addressbook-query/card:filter')?->item(0);
        $limitNode = $xpath->query('/card:addressbook-query/card:limit/card:nresults')?->item(0);
        $limit = $limitNode !== null
            ? max(1, min(self::MAX_RESULTS, (int) $limitNode->textContent))
            : self::MAX_RESULTS;
        $propFilters = [];
        if ($filter instanceof DOMElement) {
            foreach ($xpath->query('card:prop-filter', $filter) ?: [] as $node) {
                if ($node instanceof DOMElement) {
                    $propFilters[] = $node;
                }
            }
        }
        $allOf = $filter instanceof DOMElement && $filter->getAttribute('test') === 'allof';

        $result = [];
        foreach ($cards as $card) {
            if ($propFilters !== []) {
                $matches = array_map(
                    static fn (DOMElement $f): bool => self::matchProp($xpath, $f, $card),
                    $propFilters,
                );
                $ok = $allOf ? !in_array(false, $matches, true) : in_array(true, $matches, true);
                if (!$ok) {
                    continue;
                }
            }
            $result[] = $card;
            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    /**
     * @param array{fields: array<string, list<string>>} $card
     */
    private static function matchProp(DOMXPath $xpath, DOMElement $filter, array $card): bool
    {
        $values = $card['fields'][strtoupper($filter->getAttribute('name'))] ?? [];
        if (($xpath->query('card:is-not-defined', $filter)?->length ?? 0) > 0) {
            return $values === [];
        }
        $tests = [];
        foreach ($xpath->query('card:text-match', $filter) ?: [] as $match) {
            if (!$match instanceof DOMElement) {
                continue;
            }
            $needle = self::fold($match->textContent);
            $type = $match->getAttribute('match-type') ?: 'contains';
            $hit = false;
            foreach ($values as $value) {
                $hay = self::fold($value);
                $hit = $hit || match ($type) {
                    'equals' => $hay === $needle,
                    'starts-with' => str_starts_with($hay, $needle),
                    'ends-with' => str_ends_with($hay, $needle),
                    default => str_contains($hay, $needle),
                };
            }
            $tests[] = $match->getAttribute('negate-condition') === 'yes' ? !$hit : $hit;
        }
        if ($tests === []) {
            return $values !== [];
        }

        return $filter->getAttribute('test') === 'allof'
            ? !in_array(false, $tests, true)
            : in_array(true, $tests, true);
    }

    /** Groß- und Kleinschreibung sowie Trennzeichen in Nummern ignorieren */
    private static function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));

        if (preg_match('/^[0-9+\s\/()-]+$/', $value) === 1) {
            return (string) preg_replace('/[\s\/()-]/', '', $value);
        }

        return $value;
    }

    /**
     * @param list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}> $cards
     * @return list<array{uid: string, fields: array<string, list<string>>, vcard: string, etag: string}>
     */
    private static function multiget(DOMXPath $xpath, array $cards): array
    {
        $byHref = [];
        foreach ($cards as $card) {
            $byHref[self::href($card)] = $card;
        }
        $result = [];
        foreach ($xpath->query('/card:addressbook-multiget/d:href') ?: [] as $href) {
            $path = Request::normalizePath(rawurldecode((string) parse_url(trim($href->textContent), PHP_URL_PATH)));
            if (isset($byHref[$path])) {
                $result[] = $byHref[$path];
            }
        }

        return $result;
    }

    // ------------------------------------------------------------- XML-Antwort

    private static function multistatus(DOMDocument $xml): DOMElement
    {
        $root = $xml->createElementNS(self::NS_DAV, 'd:multistatus');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:card', self::NS_CARD);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cs', self::NS_CS);
        $xml->appendChild($root);

        return $root;
    }

    private static function propstat(DOMDocument $xml, DOMElement $response): DOMElement
    {
        $propstat = $xml->createElementNS(self::NS_DAV, 'd:propstat');
        $prop = $xml->createElementNS(self::NS_DAV, 'd:prop');
        $propstat->appendChild($prop);
        $propstat->appendChild($xml->createElementNS(self::NS_DAV, 'd:status', 'HTTP/1.1 200 OK'));
        $response->appendChild($propstat);

        return $prop;
    }

    /**
     * @param array{uid: string, vcard: string, etag: string} $card
     */
    private static function cardResponse(DOMDocument $xml, array $card, bool $withData): DOMElement
    {
        $response = $xml->createElementNS(self::NS_DAV, 'd:response');
        $response->appendChild($xml->createElementNS(self::NS_DAV, 'd:href', self::href($card)));
        $prop = self::propstat($xml, $response);
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:getetag', $card['etag']));
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:getcontenttype', 'text/vcard; charset=utf-8'));
        $prop->appendChild($xml->createElementNS(self::NS_DAV, 'd:resourcetype'));
        if ($withData) {
            $data = $xml->createElementNS(self::NS_CARD, 'card:address-data');
            $data->appendChild($xml->createTextNode($card['vcard']));
            $prop->appendChild($data);
        }

        return $response;
    }

    /**
     * @param array{uid: string} $card
     */
    private static function href(array $card): string
    {
        return self::PATH . '/' . $card['uid'] . '.vcf';
    }

    private static function syncToken(string $ctag): string
    {
        return 'https://tx9.invalid/carddav/sync/' . $ctag;
    }

    private static function xmlResponse(DOMDocument $xml): Response
    {
        return new Response((string) $xml->saveXML(), 207, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function options(): Response
    {
        return new Response('', 200, [
            'DAV' => '1, 3, addressbook',
            'Allow' => 'OPTIONS, GET, HEAD, PROPFIND, REPORT',
        ]);
    }

    private static function text(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
