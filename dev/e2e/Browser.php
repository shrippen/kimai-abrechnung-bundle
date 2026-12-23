<?php

/**
 * One logged-in browser: keeps its cookies, never follows a redirect, reads the CSRF token from the page.
 */
final class Browser
{
    private const PAGE = '/en/abrechnung';

    private \CurlHandle $curl;

    public function __construct(private readonly string $base, string $user, string $password)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => '']);

        preg_match('/name="_csrf_token" value="([^"]+)"/', $this->get('/en/login')['body'], $m);
        $this->send('/en/login_check', ['_username' => $user, '_password' => $password, '_csrf_token' => $m[1] ?? '']);
        if (str_contains($this->get(self::PAGE)['location'], '/login')) {
            throw new RuntimeException("login failed: $user");
        }
    }

    /**
     * @return array{status: int, location: string, body: string, json: array<string, mixed>}
     */
    public function get(string $path): array
    {
        return $this->send($path, null);
    }

    /**
     * The billing page: status, HTML and the ids of its rows, in the order of the page.
     *
     * @return array{status: int, body: string, ids: int[]}
     */
    public function page(string $filter = 'performSearch=1'): array
    {
        $page = $this->get(self::PAGE . '?' . $filter);
        preg_match_all('/<tr class="abrechnung-row" data-id="(\d+)"/', $page['body'], $m);

        return $page + ['ids' => array_map('intval', $m[1])];
    }

    /**
     * The entries behind every "bill" or "reopen" button of the page, from top to bottom.
     *
     * @return array<int, int[]>
     */
    public function buttons(string $action, string $filter = 'performSearch=1'): array
    {
        preg_match_all('/data-kpu-post="[^"]*action=' . $action . '"[^>]*data-kpu-ids="([\d,]+)"/', html_entity_decode($this->page($filter)['body']), $m);

        return array_map(fn (string $ids) => array_map('intval', explode(',', $ids)), $m[1]);
    }

    /**
     * Ticks ("1") or unticks (null) a box in the plugin's section of System > Settings.
     */
    public function saveSetting(string $setting, ?string $value): array
    {
        $form = 'system_configuration_form_abrechnung';
        preg_match('~name="' . $form . '\[_token]" value="([^"]+)"~', $this->get('/en/admin/system-config/edit/abrechnung')['body'], $m);

        return $this->send('/en/admin/system-config/update/abrechnung/1', [$form => ['configuration' => [['name' => $setting, 'value' => $value]], '_token' => $m[1] ?? '']]);
    }

    /** The number at the menu item, on any page; "" without one. */
    public function menuCount(string $path = self::PAGE): string
    {
        $menu = preg_match('~href="/en/abrechnung"[^>]*>(.*?)</a>~s', $this->get($path)['body'], $m) === 1 ? $m[1] : 'no menu item';

        return preg_match('~class="badge[^>]*>([^<]*)<~', $menu, $m) === 1 ? $m[1] : (str_contains($menu, 'no menu') ? $menu : '');
    }

    /**
     * The download of the page.
     *
     * @return string[] its lines
     */
    public function csv(string $filter = 'performSearch=1'): array
    {
        preg_match('~href="([^"]+/abrechnung/csv\?[^"]*)"~', $this->page($filter)['body'], $m);

        return explode("\n", rtrim($this->get(html_entity_decode($m[1] ?? 'no link'))['body']));
    }

    /** The token kit.js would send, from any page with an entry the user may change. */
    public function token(): string
    {
        $body = $this->page('state=all&performSearch=1')['body'];

        return preg_match('/data-kpu-token="([^"]+)"/', $body, $m) === 1 ? $m[1] : '';
    }

    /**
     * Bill (action=mark) or reopen (action=unmark), like kit.js.
     *
     * @param int[] $ids
     */
    public function set(string $action, array $ids, ?string $token = null): array
    {
        return $this->send(self::PAGE . '/mark?action=' . $action, ['ids' => $ids, '_token' => $token ?? $this->token()], true);
    }

    /**
     * @param array{url: string, token: string} $undo from the answer of set()
     * @param int[] $ids
     */
    public function undo(array $undo, array $ids = [], ?string $token = null): array
    {
        return $this->send($undo['url'], ['ids' => $ids, '_token' => $token ?? $undo['token']], true);
    }

    /**
     * The bulk form without JavaScript.
     *
     * @param int[] $ids
     */
    public function submitForm(string $query, array $ids): array
    {
        return $this->send(self::PAGE . '/mark?' . $query, ['ids' => $ids, '_token' => $this->token()]);
    }

    /**
     * @param array<string, mixed>|null $fields POST fields, null for GET
     */
    private function send(string $path, ?array $fields, bool $ajax = false): array
    {
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $this->base . $path,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => $ajax ? ['X-Requested-With: XMLHttpRequest'] : [],
        ]);
        if ($fields !== null) {
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        }

        $raw = curl_exec($this->curl);
        if (!\is_string($raw)) {
            throw new RuntimeException($path . ': ' . curl_error($this->curl));
        }

        $body = substr($raw, curl_getinfo($this->curl, CURLINFO_HEADER_SIZE));

        return [
            'status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            'location' => (string) curl_getinfo($this->curl, CURLINFO_REDIRECT_URL),
            'body' => $body,
            'json' => json_decode($body, true) ?: [],
        ];
    }
}
