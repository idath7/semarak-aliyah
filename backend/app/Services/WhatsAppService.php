<?php

namespace App\Services;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\WaLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    public const CACHE_KEY_LOG_STATS = 'wa_logs_stats_summary';

    /**
     * Check if WhatsApp Gateway is enabled globally.
     */
    public static function isEnabled(): bool
    {
        $val = Setting::get('wa_gateway_enabled');
        if ($val !== null && $val !== '') {
            return $val === '1';
        }
        return (bool) config('whatsapp.enabled', true);
    }

    /**
     * Get all WhatsApp Gateway configuration settings (supports optional unsaved overrides for testing).
     */
    public static function getConfig(?array $overrides = null): array
    {
        $gatewayUrl = Setting::get('wa_gateway_url');
        if (empty($gatewayUrl) || $gatewayUrl === 'http://localhost:8085') {
            $gatewayUrl = config('whatsapp.gateway_url', 'https://wacld.maswahas.sch.id');
        }

        $apiKey = Setting::get('wa_api_key');
        if (empty($apiKey)) {
            $apiKey = config('whatsapp.api_key', 'owa_k1_42615b3b5088559ee636063f25e8ca7e801057e5a43091aae5ff55eb7a59dd68');
        }

        $senderSession = Setting::get('wa_sender_session');
        if (empty($senderSession) || $senderSession === 'default') {
            $senderSession = config('whatsapp.sender_session', '0571fd01-e2d4-495e-9cf7-1c3c272b7b6b');
        }

        $enabledVal = Setting::get('wa_gateway_enabled');
        $enabled = ($enabledVal !== null && $enabledVal !== '')
            ? ($enabledVal === '1')
            : (bool) config('whatsapp.enabled', true);

        $config = [
            'enabled' => $enabled,
            'provider' => Setting::get('wa_gateway_provider', config('whatsapp.provider', 'openwa')),
            'gateway_url' => rtrim(trim((string) $gatewayUrl), '/'),
            'host_ip' => trim((string) Setting::get('wa_gateway_host_ip', config('whatsapp.host_ip', ''))),
            'internal_url' => rtrim(trim((string) Setting::get('wa_gateway_internal_url', config('whatsapp.internal_url', ''))), '/'),
            'api_key' => $apiKey,
            'sender_session' => $senderSession,
            'endpoint_send' => Setting::get('wa_endpoint_send', config('whatsapp.endpoint_send', '/sendText')),
            'endpoint_status' => Setting::get('wa_endpoint_status', config('whatsapp.endpoint_status', '/check-auth')),
            'auth_header_type' => Setting::get('wa_auth_header_type', config('whatsapp.auth_header_type', 'api_key')),
            'chat_id_format' => Setting::get('wa_chat_id_format', config('whatsapp.chat_id_format', 'c_us')),
            'ssl_bypass' => Setting::get('wa_ssl_bypass', config('whatsapp.ssl_bypass', true) ? '1' : '0') === '1',
            'connect_timeout' => max(1, min(15, (int) Setting::get('wa_connect_timeout', config('whatsapp.connect_timeout', 3)))),
            'request_timeout' => max(2, min(30, (int) Setting::get('wa_request_timeout', config('whatsapp.request_timeout', 8)))),
            'circuit_breaker_ttl' => max(10, min(300, (int) config('whatsapp.circuit_breaker_ttl', 45))),
            'queue_enabled' => (bool) config('whatsapp.queue_enabled', true),
            'notify_new_registration' => Setting::get('wa_notify_new_registration', '1') === '1',
            'notify_admin_new_registration' => Setting::get('wa_notify_admin_new_registration', '1') === '1',
            'admin_notification_numbers' => Setting::get('wa_admin_notification_numbers', config('whatsapp.admin_notification_numbers', '083850070767')),
            'admin_group_id' => Setting::get('wa_admin_group_id', ''),
            'notify_admin_group' => Setting::get('wa_notify_admin_group', '0') === '1',
            'notify_verified_registration' => Setting::get('wa_notify_verified_registration', '1') === '1',
            'notify_verified_payment' => Setting::get('wa_notify_verified_payment', '1') === '1',
            'tpl_new_registration' => Setting::get('wa_tpl_new_registration', ''),
            'tpl_admin_notification' => Setting::get('wa_tpl_admin_notification', ''),
            'tpl_verified_registration' => Setting::get('wa_tpl_verified_registration', ''),
            'tpl_verified_payment' => Setting::get('wa_tpl_verified_payment', ''),
            'tpl_direct_registration' => Setting::get('wa_tpl_direct_registration', ''),
        ];

        if (!empty($overrides)) {
            $map = [
                'wa_gateway_url' => 'gateway_url',
                'gateway_url' => 'gateway_url',
                'wa_gateway_host_ip' => 'host_ip',
                'host_ip' => 'host_ip',
                'wa_gateway_internal_url' => 'internal_url',
                'internal_url' => 'internal_url',
                'wa_api_key' => 'api_key',
                'api_key' => 'api_key',
                'wa_sender_session' => 'sender_session',
                'sender_session' => 'sender_session',
                'wa_endpoint_send' => 'endpoint_send',
                'wa_endpoint_status' => 'endpoint_status',
                'wa_auth_header_type' => 'auth_header_type',
                'wa_chat_id_format' => 'chat_id_format',
            ];

            foreach ($map as $inputKey => $cfgKey) {
                if (array_key_exists($inputKey, $overrides) && $overrides[$inputKey] !== null) {
                    $val = trim((string) $overrides[$inputKey]);
                    if (in_array($cfgKey, ['gateway_url', 'internal_url'], true)) {
                        $val = rtrim($val, '/');
                    }
                    $config[$cfgKey] = $val;
                }
            }

            if (array_key_exists('wa_ssl_bypass', $overrides)) {
                $config['ssl_bypass'] = in_array((string) $overrides['wa_ssl_bypass'], ['1', 'true', 'on'], true);
            } elseif (array_key_exists('ssl_bypass', $overrides)) {
                $config['ssl_bypass'] = (bool) $overrides['ssl_bypass'];
            }

            if (array_key_exists('wa_connect_timeout', $overrides) && is_numeric($overrides['wa_connect_timeout'])) {
                $config['connect_timeout'] = max(1, min(15, (int) $overrides['wa_connect_timeout']));
            }
            if (array_key_exists('wa_request_timeout', $overrides) && is_numeric($overrides['wa_request_timeout'])) {
                $config['request_timeout'] = max(2, min(30, (int) $overrides['wa_request_timeout']));
            }
        }

        return $config;
    }

    /**
     * Check if a given string is a WhatsApp Group ID.
     */
    public static function isGroupId(?string $target): bool
    {
        if (empty($target)) {
            return false;
        }
        $target = trim($target);
        return str_ends_with($target, '@g.us')
            || preg_match('/^120363\d{10,20}(?:@g\.us)?$/', $target)
            || preg_match('/^\d{9,16}-\d{8,14}(?:@g\.us)?$/', $target);
    }

    /**
     * Normalize Indonesian phone number to international 628xxx format or group ID.
     */
    public static function normalizePhone(?string $phone): string
    {
        if (empty($phone)) {
            return '';
        }

        $raw = trim($phone);

        if (self::isGroupId($raw)) {
            return str_ends_with($raw, '@g.us') ? $raw : ($raw . '@g.us');
        }

        if (preg_match('/(?:(?:\+?62)|0)?8[0-9\s-]{7,15}/', $raw, $matches)) {
            $raw = $matches[0];
        }

        $digits = preg_replace('/\D/', '', $raw);
        if (empty($digits)) {
            return '';
        }

        if (str_starts_with($digits, '620')) {
            return '62' . substr($digits, 3);
        }

        if (str_starts_with($digits, '0')) {
            return '62' . ltrim($digits, '0');
        }

        if (!str_starts_with($digits, '62')) {
            return '62' . $digits;
        }

        return $digits;
    }

    /**
     * Format phone number or group ID to OpenWA chatId according to format settings.
     */
    public static function formatChatId(string $phone, ?string $format = null): string
    {
        if (self::isGroupId($phone)) {
            return str_ends_with($phone, '@g.us') ? $phone : ($phone . '@g.us');
        }

        $clean = self::normalizePhone($phone);
        if (empty($clean)) {
            return '';
        }

        $format = $format ?? Setting::get('wa_chat_id_format', 'c_us');

        if ($format === 'c_us') {
            $clean = str_replace('@c.us', '', $clean);
            return $clean . '@c.us';
        }

        return $clean;
    }

    /**
     * Build HTTP headers for OpenWA API request.
     */
    protected static function buildHeaders(array $config): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        $apiKey = trim($config['api_key'] ?? '');
        if (!empty($apiKey)) {
            $headers['X-API-Key'] = $apiKey;
            $headers['api_key'] = $apiKey;
            $headers['api-key'] = $apiKey;

            $headerType = $config['auth_header_type'] ?? 'api_key';
            if ($headerType === 'bearer') {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            }
        }

        return $headers;
    }

    protected static function gatewayCacheScope(array $config): string
    {
        $target = ($config['internal_url'] ?? '') ?: ($config['gateway_url'] ?? '');
        return md5($target . '|' . ($config['host_ip'] ?? '') . '|' . ($config['api_key'] ?? ''));
    }

    protected static function getSessionsCacheKey(array $config): string
    {
        return 'openwa_sessions_' . self::gatewayCacheScope($config);
    }

    protected static function getSessionsNegativeCacheKey(array $config): string
    {
        return 'openwa_sessions_fail_' . self::gatewayCacheScope($config);
    }

    protected static function getGroupsCacheKey(array $config, ?string $resolvedSession = null): string
    {
        $target = ($config['internal_url'] ?? '') ?: ($config['gateway_url'] ?? '');
        return 'openwa_groups_' . md5($target . '|' . ($config['host_ip'] ?? '') . '|' . ($resolvedSession ?? ''));
    }

    protected static function getGroupsNegativeCacheKey(array $config, ?string $resolvedSession = null): string
    {
        $target = ($config['internal_url'] ?? '') ?: ($config['gateway_url'] ?? '');
        return 'openwa_groups_fail_' . md5($target . '|' . ($config['host_ip'] ?? '') . '|' . ($resolvedSession ?? ''));
    }

    protected static function getBestRouteCacheKey(string $baseUrl): string
    {
        return 'openwa_best_route_' . md5(rtrim($baseUrl, '/'));
    }

    protected static function getCircuitBreakerKey(array $config): string
    {
        $target = ($config['internal_url'] ?? '') ?: ($config['gateway_url'] ?? '');
        return 'openwa_circuit_open_' . md5($target . '|' . ($config['host_ip'] ?? ''));
    }

    /**
     * Resolve effective base URL: prefer direct internal_url when configured.
     */
    public static function getEffectiveBaseUrl(array $config): string
    {
        if (!empty($config['internal_url'])) {
            return rtrim($config['internal_url'], '/');
        }
        return rtrim((string) ($config['gateway_url'] ?? ''), '/');
    }

    /**
     * Check whether circuit breaker is currently open for OpenWA server.
     */
    public static function isCircuitOpen(?array $config = null): bool
    {
        $config = $config ?: self::getConfig();
        return Cache::has(self::getCircuitBreakerKey($config));
    }

    /**
     * Open circuit breaker for configurable cooldown duration.
     */
    protected static function openCircuit(array $config, string $reason): void
    {
        $ttl = max(10, (int) ($config['circuit_breaker_ttl'] ?? 45));
        Cache::put(self::getCircuitBreakerKey($config), [
            'reason' => substr($reason, 0, 250),
            'opened_at' => now()->format('d/m/Y H:i:s'),
            'base_url' => self::getEffectiveBaseUrl($config),
        ], now()->addSeconds($ttl));
    }

    /**
     * Reset circuit breaker after a successful network response.
     */
    public static function resetCircuit(?array $config = null): void
    {
        $config = $config ?: self::getConfig();
        Cache::forget(self::getCircuitBreakerKey($config));
    }

    /**
     * Resolve IPv4 address from explicit IP or hostname (such as host.docker.internal).
     */
    protected static function resolveIpv4Address(?string $ipOrHost): ?string
    {
        $target = trim((string) $ipOrHost);
        if ($target === '') {
            return null;
        }

        if (filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $target;
        }

        $resolved = @gethostbyname($target);
        if ($resolved && $resolved !== $target && filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $resolved;
        }

        return null;
    }

    /**
     * Build cURL options with strict IPv4 & optional CURLOPT_RESOLVE override (SNI & Host intact).
     */
    protected static function buildCurlOptions(string $url, ?string $resolveIp = null): array
    {
        $curlOpts = [];
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $curlOpts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        if (defined('CURLOPT_TCP_KEEPALIVE')) {
            $curlOpts[CURLOPT_TCP_KEEPALIVE] = 1;
        }

        if (!empty($resolveIp) && defined('CURLOPT_RESOLVE')) {
            $parsed = parse_url($url);
            $host = $parsed['host'] ?? null;
            if ($host && !filter_var($host, FILTER_VALIDATE_IP)) {
                $scheme = strtolower($parsed['scheme'] ?? 'https');
                $port = $parsed['port'] ?? ($scheme === 'https' ? 443 : 80);
                $numericIp = self::resolveIpv4Address($resolveIp);
                if ($numericIp) {
                    $curlOpts[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$numericIp}"];
                }
            }
        }

        return $curlOpts;
    }

    /**
     * Execute an HTTP request with fast connect timeout, IPv4 pinning,
     * host IP override, and automatic host.docker.internal fallback for Hairpin NAT.
     */
    protected static function sendHttpRequest(
        string $method,
        string $pathOrUrl,
        array $headers,
        array $config,
        ?array $payload = null,
        ?int $timeoutOverride = null,
        bool $allowFallback = true,
        bool $allowCircuitOpen = true
    ): array {
        $baseUrl = self::getEffectiveBaseUrl($config);
        $url = str_starts_with($pathOrUrl, 'http://') || str_starts_with($pathOrUrl, 'https://')
            ? $pathOrUrl
            : $baseUrl . '/' . ltrim($pathOrUrl, '/');

        $connectTimeout = max(1, (int) ($config['connect_timeout'] ?? 3));
        $requestTimeout = max(2, (int) ($timeoutOverride ?? ($config['request_timeout'] ?? 8)));
        $usingInternalUrl = !empty($config['internal_url']);
        $explicitHostIp = trim((string) ($config['host_ip'] ?? ''));

        $bestRouteKey = self::getBestRouteCacheKey($baseUrl);
        $cachedBestIp = (!$usingInternalUrl && $explicitHostIp === '') ? Cache::get($bestRouteKey) : null;

        $initialResolve = $usingInternalUrl ? null : ($explicitHostIp !== '' ? $explicitHostIp : $cachedBestIp);
        $routeLabel = $usingInternalUrl
            ? 'internal_url'
            : ($explicitHostIp !== '' ? "host_ip_override ({$explicitHostIp})" : ($cachedBestIp ? "cached_route ({$cachedBestIp})" : 'dns_default'));

        $makeRequest = function (?string $resolveIp) use ($method, $url, $headers, $config, $payload, $connectTimeout, $requestTimeout) {
            $req = Http::withHeaders($headers)
                ->connectTimeout($connectTimeout)
                ->timeout($requestTimeout);

            if ($config['ssl_bypass'] ?? true) {
                $req = $req->withoutVerifying();
            }

            $curlOpts = self::buildCurlOptions($url, $resolveIp);
            if (!empty($curlOpts)) {
                $req = $req->withOptions(['curl' => $curlOpts]);
            }

            return strtoupper($method) === 'POST'
                ? $req->post($url, $payload ?? [])
                : $req->get($url);
        };

        try {
            $response = $makeRequest($initialResolve);
            self::resetCircuit($config);

            return [
                'response' => $response,
                'connection_error' => false,
                'route' => $routeLabel,
                'resolved_ip' => $initialResolve ? self::resolveIpv4Address($initialResolve) : null,
                'error' => null,
            ];
        } catch (ConnectionException $e) {
            // If cached best route failed, forget it immediately
            if ($cachedBestIp) {
                Cache::forget($bestRouteKey);
            }

            // Auto-fallback via host.docker.internal when on same host behind Hairpin NAT router
            $fallbackHost = (string) config('whatsapp.fallback_host', 'host.docker.internal');
            $fallbackIp = ($allowFallback && !$usingInternalUrl && $explicitHostIp === '')
                ? self::resolveIpv4Address($fallbackHost)
                : null;

            if ($fallbackIp) {
                try {
                    $fbResponse = $makeRequest($fallbackIp);
                    Cache::put($bestRouteKey, $fallbackIp, now()->addMinutes(30));
                    self::resetCircuit($config);

                    Log::info("OpenWA auto-fallback via {$fallbackHost} ({$fallbackIp}) berhasil untuk {$url}");

                    return [
                        'response' => $fbResponse,
                        'connection_error' => false,
                        'route' => "auto_fallback ({$fallbackHost} -> {$fallbackIp})",
                        'resolved_ip' => $fallbackIp,
                        'error' => null,
                    ];
                } catch (ConnectionException $fbEx) {
                    $e = $fbEx;
                }
            }

            if ($allowCircuitOpen) {
                self::openCircuit($config, $e->getMessage());
            }

            return [
                'response' => null,
                'connection_error' => true,
                'route' => $routeLabel,
                'resolved_ip' => $initialResolve ? self::resolveIpv4Address($initialResolve) : null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Zero-blocking read of cached sessions for instant page load.
     */
    public static function getCachedSessions(): array
    {
        $config = self::getConfig();
        $cached = Cache::get(self::getSessionsCacheKey($config), []);
        return is_array($cached) ? $cached : [];
    }

    /**
     * Zero-blocking read of cached groups for instant page load.
     */
    public static function getCachedGroups(?string $sessionInput = null): array
    {
        $config = self::getConfig();
        $sessionInput = $sessionInput ?: ($config['sender_session'] ?? 'default');
        $resolvedSession = self::resolveSessionUuid($sessionInput, $config, false, false);
        $cached = Cache::get(self::getGroupsCacheKey($config, $resolvedSession), []);
        return is_array($cached) ? $cached : [];
    }

    /**
     * Get compact gateway health & queue telemetry without triggering outbound HTTP.
     */
    public static function getGatewayHealthSnapshot(): array
    {
        $config = self::getConfig();
        $baseUrl = self::getEffectiveBaseUrl($config);
        $circuitInfo = Cache::get(self::getCircuitBreakerKey($config));
        $bestRouteIp = Cache::get(self::getBestRouteCacheKey($baseUrl));

        return [
            'circuit_open' => is_array($circuitInfo),
            'circuit_reason' => is_array($circuitInfo) ? ($circuitInfo['reason'] ?? null) : null,
            'circuit_opened_at' => is_array($circuitInfo) ? ($circuitInfo['opened_at'] ?? null) : null,
            'effective_base_url' => $baseUrl,
            'host_ip' => $config['host_ip'] ?? '',
            'internal_url' => $config['internal_url'] ?? '',
            'best_route_ip' => $bestRouteIp,
            'queue_worker_active' => Cache::has('semarak_queue_worker_heartbeat'),
            'queue_connection' => (string) config('queue.default', 'database'),
            'sessions_cached' => Cache::has(self::getSessionsCacheKey($config)),
        ];
    }

    /**
     * Clear all cached OpenWA state when server configuration changes.
     */
    public static function clearCache(): void
    {
        $config = self::getConfig();
        $baseUrl = self::getEffectiveBaseUrl($config);

        Cache::forget(self::getSessionsCacheKey($config));
        Cache::forget(self::getSessionsNegativeCacheKey($config));
        Cache::forget(self::getBestRouteCacheKey($baseUrl));
        Cache::forget(self::getBestRouteCacheKey($config['gateway_url'] ?? ''));
        Cache::forget(self::getCircuitBreakerKey($config));

        $sessionInput = $config['sender_session'] ?? 'default';
        $resolved = self::resolveSessionUuid($sessionInput, $config, false, false);
        Cache::forget(self::getGroupsCacheKey($config, $resolved));
        Cache::forget(self::getGroupsNegativeCacheKey($config, $resolved));
        Cache::forget('openwa_resolved_uuid_' . md5(trim((string) $sessionInput) . ($config['gateway_url'] ?? '')));
        Cache::forget(self::CACHE_KEY_LOG_STATS);
    }

    /**
     * Parse raw OpenWA session list into UI options format.
     */
    protected static function formatSessionsList(array $data): array
    {
        return array_values(array_map(function ($s) {
            $status = $s['status'] ?? 'unknown';
            $isReady = in_array(strtolower($status), ['ready', 'connected', 'authenticated', 'islogged'], true)
                || ($s['engineLoaded'] ?? false);
            $name = $s['name'] ?? ($s['id'] ?? 'default');
            $phone = $s['phone'] ?? null;
            $pushName = $s['pushName'] ?? null;

            return [
                'id' => $s['id'] ?? ($s['name'] ?? ''),
                'name' => $name,
                'status' => $status,
                'phone' => $phone,
                'pushName' => $pushName,
                'is_ready' => $isReady,
                'label' => $name . ($pushName ? " - {$pushName}" : '') . ($phone ? " ({$phone})" : '') . ($isReady ? ' [Ready 🟢]' : ' [Off 🔴]'),
            ];
        }, $data));
    }

    /**
     * Fetch list of sessions from OpenWA server with negative caching and fast-fail.
     */
    public static function fetchSessions(bool $forceFresh = false, ?array $overrideConfig = null): array
    {
        $config = $overrideConfig ?: self::getConfig();
        $baseUrl = self::getEffectiveBaseUrl($config);
        if (empty($baseUrl)) {
            return [];
        }

        $cacheKey = self::getSessionsCacheKey($config);
        $failKey = self::getSessionsNegativeCacheKey($config);

        if (!$forceFresh) {
            if (Cache::has($cacheKey)) {
                return Cache::get($cacheKey);
            }
            if (Cache::has($failKey) || self::isCircuitOpen($config)) {
                return [];
            }
        } else {
            Cache::forget($failKey);
            self::resetCircuit($config);
        }

        $headers = self::buildHeaders($config);
        $endpoints = ['/api/sessions', '/sessions'];

        foreach ($endpoints as $ep) {
            $res = self::sendHttpRequest('GET', $ep, $headers, $config, null, min(6, (int) ($config['request_timeout'] ?? 6)));

            if ($res['connection_error']) {
                // Jangan mengulang endpoint lain ketika host mengalami timeout/unreachable
                Log::warning("Error fetching OpenWA sessions ({$ep}): " . ($res['error'] ?? 'connection error'));
                break;
            }

            $response = $res['response'];
            if ($response && $response->successful() && is_array($response->json())) {
                $sessions = self::formatSessionsList($response->json());
                Cache::put($cacheKey, $sessions, now()->addMinutes(5));
                Cache::forget($failKey);
                return $sessions;
            }

            if ($response && $response->status() !== 404) {
                break;
            }
        }

        // Negative cache singkat (60 detik) agar tidak terjadi retry storm
        Cache::put($failKey, true, now()->addSeconds(60));
        return [];
    }

    /**
     * Fetch list of WhatsApp groups from OpenWA server for the active session.
     */
    public static function fetchGroups(?string $sessionInput = null, bool $forceFresh = false, ?array $overrideConfig = null): array
    {
        $config = $overrideConfig ?: self::getConfig();
        $baseUrl = self::getEffectiveBaseUrl($config);
        if (empty($baseUrl)) {
            return [];
        }

        $sessionInput = $sessionInput ?: ($config['sender_session'] ?? 'default');
        $resolvedSession = self::resolveSessionUuid($sessionInput, $config, $forceFresh, $forceFresh);

        $cacheKey = self::getGroupsCacheKey($config, $resolvedSession);
        $failKey = self::getGroupsNegativeCacheKey($config, $resolvedSession);

        if (!$forceFresh) {
            if (Cache::has($cacheKey)) {
                return Cache::get($cacheKey);
            }
            if (Cache::has($failKey) || self::isCircuitOpen($config)) {
                return [];
            }
        } else {
            Cache::forget($failKey);
            self::resetCircuit($config);
        }

        $headers = self::buildHeaders($config);

        $pathsToTry = [];
        if (!empty($resolvedSession)) {
            $pathsToTry[] = "/api/sessions/{$resolvedSession}/groups";
            $pathsToTry[] = "/sessions/{$resolvedSession}/groups";
        }
        $pathsToTry[] = '/api/groups';
        $pathsToTry[] = '/getGroups';
        $pathsToTry = array_unique($pathsToTry);

        foreach ($pathsToTry as $path) {
            $res = self::sendHttpRequest('GET', $path, $headers, $config, null, min(6, (int) ($config['request_timeout'] ?? 6)));

            if ($res['connection_error']) {
                Log::warning("Error fetching OpenWA groups ({$path}): " . ($res['error'] ?? 'connection error'));
                break;
            }

            $response = $res['response'];
            if ($response && $response->successful() && is_array($response->json())) {
                $groups = array_values(array_map(function ($g) {
                    $id = $g['id'] ?? '';
                    $name = $g['name'] ?? ($g['subject'] ?? $id);
                    return [
                        'id' => $id,
                        'name' => $name,
                        'label' => "{$name} (" . substr($id, 0, 16) . '...)',
                        'full_label' => "{$name} ({$id})",
                    ];
                }, $response->json()));

                Cache::put($cacheKey, $groups, now()->addMinutes(5));
                Cache::forget($failKey);
                return $groups;
            }

            if ($response && $response->status() !== 404) {
                break;
            }
        }

        Cache::put($failKey, true, now()->addSeconds(60));
        return [];
    }

    /**
     * Resolve session UUID from session name, UUID, or ready session fallback.
     */
    public static function resolveSessionUuid(?string $sessionInput, array $config, bool $forceFresh = false, bool $allowNetwork = true): ?string
    {
        $input = trim($sessionInput ?? '');

        if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $input)) {
            return $input;
        }

        $cacheKey = 'openwa_resolved_uuid_' . md5($input . ($config['gateway_url'] ?? ''));
        if (!$forceFresh && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $fallbackDefault = config('whatsapp.sender_session', '0571fd01-e2d4-495e-9cf7-1c3c272b7b6b');
        if (!$allowNetwork) {
            $cachedSessions = Cache::get(self::getSessionsCacheKey($config), []);
            if (empty($cachedSessions)) {
                return (!empty($input) && $input !== 'default') ? $input : $fallbackDefault;
            }
            $sessions = $cachedSessions;
        } else {
            $sessions = self::fetchSessions($forceFresh, $config);
        }

        if (empty($sessions)) {
            return (!empty($input) && preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $input))
                ? $input
                : $fallbackDefault;
        }

        $resolved = null;
        if (!empty($input) && $input !== 'default') {
            foreach ($sessions as $s) {
                if (strcasecmp($s['name'], $input) === 0 || strcasecmp($s['id'], $input) === 0) {
                    $resolved = $s['id'];
                    break;
                }
            }
        }

        if (!$resolved) {
            foreach ($sessions as $s) {
                if (!empty($s['is_ready'])) {
                    $resolved = $s['id'];
                    break;
                }
            }
        }

        $final = $resolved ?: ($sessions[0]['id'] ?? $fallbackDefault);
        if (empty($final) || $final === 'default' || $final === 'awh1') {
            $final = $fallbackDefault;
        }

        if ($final) {
            Cache::put($cacheKey, $final, now()->addMinutes(15));
        }

        return $final;
    }

    /**
     * Test connection to the OpenWA API server (supports unsaved form overrides & reports routing).
     */
    public static function testConnection(?array $overrides = null): array
    {
        $config = self::getConfig($overrides);
        $baseUrl = self::getEffectiveBaseUrl($config);

        if (empty($baseUrl)) {
            return [
                'success' => false,
                'status' => 'error',
                'message' => 'URL Server OpenWA belum dikonfigurasi.',
                'response_time_ms' => 0,
                'details' => null,
            ];
        }

        // Bypass circuit breaker ketika admin menguji koneksi secara eksplisit
        self::resetCircuit($config);
        Cache::forget(self::getSessionsNegativeCacheKey($config));

        $headers = self::buildHeaders($config);
        $startTime = microtime(true);

        $res = self::sendHttpRequest(
            'GET',
            '/api/sessions',
            $headers,
            $config,
            null,
            max(4, min(12, (int) ($config['request_timeout'] ?? 8))),
            true,
            false
        );

        $responseTimeMs = (int) round((microtime(true) - $startTime) * 1000);

        if ($res['connection_error']) {
            $errMsg = (string) ($res['error'] ?? 'Connection timed out');
            $hint = 'Tips: Jika Semarak & OpenWA berada di server/LAN yang sama (mis. 192.168.12.16) dan terkena Hairpin NAT timeout, isi kolom "IP Host Override" dengan 192.168.12.16 atau host.docker.internal, atau isi "URL Internal Alternatif".';

            return [
                'success' => false,
                'status' => 'offline',
                'message' => "Gagal terhubung ke Server OpenWA ({$baseUrl}): {$errMsg}. {$hint}",
                'response_time_ms' => $responseTimeMs,
                'details' => [
                    'route_used' => $res['route'],
                    'resolved_ip' => $res['resolved_ip'],
                    'effective_base_url' => $baseUrl,
                ],
            ];
        }

        $sessionsRes = $res['response'];
        if ($sessionsRes && $sessionsRes->successful() && is_array($sessionsRes->json())) {
            $rawSessions = $sessionsRes->json();
            $parsedSessions = self::formatSessionsList($rawSessions);
            Cache::put(self::getSessionsCacheKey($config), $parsedSessions, now()->addMinutes(5));

            $readyCount = 0;
            $activeSessionInfo = null;
            $activeUuid = null;

            foreach ($parsedSessions as $s) {
                if (!empty($s['is_ready'])) {
                    $readyCount++;
                    if (!$activeSessionInfo) {
                        $activeSessionInfo = $s['name']
                            . (!empty($s['pushName']) ? " - {$s['pushName']}" : '')
                            . (!empty($s['phone']) ? " ({$s['phone']})" : '');
                        $activeUuid = $s['id'];
                    }
                }
            }

            $msg = "Terhubung dengan sukses ke Server OpenWA ({$responseTimeMs} ms). ";
            if ($activeSessionInfo) {
                $msg .= "Sesi Siap: {$activeSessionInfo}.";
            } elseif (count($parsedSessions) > 0) {
                $msg .= 'Ditemukan ' . count($parsedSessions) . ' sesi di server.';
            }

            return [
                'success' => true,
                'status' => 'connected',
                'message' => $msg,
                'status_code' => $sessionsRes->status(),
                'response_time_ms' => $responseTimeMs,
                'sessions' => $parsedSessions,
                'details' => [
                    'type' => 'openwa_multisession',
                    'total_sessions' => count($parsedSessions),
                    'ready_sessions' => $readyCount,
                    'active_session' => $activeSessionInfo,
                    'active_session_uuid' => $activeUuid,
                    'route_used' => $res['route'],
                    'resolved_ip' => $res['resolved_ip'],
                    'effective_base_url' => $baseUrl,
                ],
            ];
        }

        // Fallback single-session endpoint (/check-auth atau custom) hanya jika tidak connection error
        $endpoint = '/' . ltrim($config['endpoint_status'] ?: '/check-auth', '/');
        $resSingle = self::sendHttpRequest(
            'GET',
            $endpoint,
            $headers,
            $config,
            null,
            max(4, min(10, (int) ($config['request_timeout'] ?? 8))),
            true,
            false
        );

        $responseTimeMs = (int) round((microtime(true) - $startTime) * 1000);

        if ($resSingle['connection_error']) {
            return [
                'success' => false,
                'status' => 'offline',
                'message' => 'Gagal terhubung ke Server OpenWA: ' . ($resSingle['error'] ?? 'Connection timed out'),
                'response_time_ms' => $responseTimeMs,
                'details' => [
                    'route_used' => $resSingle['route'],
                    'resolved_ip' => $resSingle['resolved_ip'],
                    'effective_base_url' => $baseUrl,
                ],
            ];
        }

        $response = $resSingle['response'];
        if ($response && $response->successful()) {
            return [
                'success' => true,
                'status' => 'connected',
                'message' => "Terhubung dengan sukses ke Server OpenWA ({$responseTimeMs} ms)",
                'status_code' => $response->status(),
                'response_time_ms' => $responseTimeMs,
                'details' => [
                    'route_used' => $resSingle['route'],
                    'resolved_ip' => $resSingle['resolved_ip'],
                    'effective_base_url' => $baseUrl,
                    'payload' => $response->json() ?? $response->body(),
                ],
            ];
        }

        $httpCode = $response ? $response->status() : ($sessionsRes ? $sessionsRes->status() : 500);
        return [
            'success' => false,
            'status' => 'unreachable',
            'message' => "Server OpenWA merespon dengan kode HTTP {$httpCode}",
            'status_code' => $httpCode,
            'response_time_ms' => $responseTimeMs,
            'details' => [
                'route_used' => $res['route'],
                'resolved_ip' => $res['resolved_ip'],
                'effective_base_url' => $baseUrl,
                'payload' => $response ? ($response->json() ?? $response->body()) : null,
            ],
        ];
    }

    /**
     * Queue a WhatsApp message for non-blocking background execution.
     */
    public static function queueMessage(
        string $phone,
        string $message,
        string $type = 'manual',
        ?string $recipientName = null,
        bool $bypassDisabled = false
    ): array {
        $config = self::getConfig();

        if (!$bypassDisabled && !$config['enabled']) {
            return [
                'success' => false,
                'queued' => false,
                'message' => 'WhatsApp Gateway sedang nonaktif di pengaturan.',
            ];
        }

        $isGroup = self::isGroupId($phone);
        $cleanPhone = $isGroup
            ? (str_ends_with($phone, '@g.us') ? $phone : $phone . '@g.us')
            : self::normalizePhone($phone);

        if (empty($cleanPhone)) {
            return [
                'success' => false,
                'queued' => false,
                'message' => $isGroup ? 'ID Grup WhatsApp tujuan tidak valid.' : 'Nomor WhatsApp tujuan tidak valid.',
            ];
        }

        if (empty($recipientName)) {
            $recipientName = $isGroup ? 'Grup WhatsApp' : $cleanPhone;
        }

        $waLog = WaLog::create([
            'phone' => $cleanPhone,
            'recipient_name' => $recipientName,
            'type' => $type,
            'message' => $message,
            'status' => 'pending',
        ]);
        Cache::forget(self::CACHE_KEY_LOG_STATS);

        $job = new SendWhatsAppMessageJob(
            $cleanPhone,
            $message,
            $type,
            $recipientName,
            $bypassDisabled,
            $waLog->id
        );

        // Gunakan async redis queue bila tersedia; saat dev/sync non-test gunakan dispatchAfterResponse
        if (!$config['queue_enabled'] || (config('queue.default') === 'sync' && !app()->runningUnitTests() && !app()->runningInConsole())) {
            dispatch($job)->afterResponse();
        } else {
            dispatch($job);
        }

        return [
            'success' => true,
            'queued' => true,
            'log_id' => $waLog->id,
            'message' => 'Pesan WhatsApp dimasukkan ke antrean pengiriman.',
        ];
    }

    /**
     * Send a single WhatsApp message synchronously via OpenWA Gateway.
     */
    public static function sendMessage(
        string $phone,
        string $message,
        string $type = 'manual',
        ?string $recipientName = null,
        bool $bypassDisabled = false,
        ?int $existingLogId = null
    ): array {
        $config = self::getConfig();

        if (!$bypassDisabled && !$config['enabled']) {
            return [
                'success' => false,
                'transient' => false,
                'message' => 'WhatsApp Gateway sedang nonaktif di pengaturan.',
            ];
        }

        $isGroup = self::isGroupId($phone);
        $cleanPhone = $isGroup
            ? (str_ends_with($phone, '@g.us') ? $phone : $phone . '@g.us')
            : self::normalizePhone($phone);

        if (empty($cleanPhone)) {
            return [
                'success' => false,
                'transient' => false,
                'message' => $isGroup ? 'ID Grup WhatsApp tujuan tidak valid.' : 'Nomor WhatsApp tujuan tidak valid.',
            ];
        }

        if (empty($recipientName)) {
            $recipientName = $isGroup ? 'Grup WhatsApp' : $cleanPhone;
        }

        $waLog = $existingLogId ? WaLog::find($existingLogId) : null;
        if (!$waLog) {
            $waLog = WaLog::create([
                'phone' => $cleanPhone,
                'recipient_name' => $recipientName,
                'type' => $type,
                'message' => $message,
                'status' => 'pending',
            ]);
            Cache::forget(self::CACHE_KEY_LOG_STATS);
        }

        // Fast-fail jika circuit breaker sedang terbuka
        if (self::isCircuitOpen($config)) {
            $circuitMsg = 'Koneksi Server OpenWA sementara dijeda otomatis (Circuit Breaker aktif pasca timeout).';
            $waLog->update([
                'status' => 'failed',
                'response_code' => 503,
                'response_data' => ['error' => $circuitMsg],
                'error_message' => $circuitMsg,
            ]);
            Cache::forget(self::CACHE_KEY_LOG_STATS);

            return [
                'success' => false,
                'transient' => true,
                'circuit_open' => true,
                'message' => $circuitMsg,
                'log_id' => $waLog->id,
                'response_code' => 503,
            ];
        }

        $chatId = self::formatChatId($cleanPhone, $config['chat_id_format']);
        $headers = self::buildHeaders($config);

        $sessionInput = trim($config['sender_session'] ?? '');
        $resolvedSession = self::resolveSessionUuid($sessionInput, $config);

        $pathsToTry = [];
        $customEndpoint = '/' . ltrim($config['endpoint_send'] ?: '/sendText', '/');

        if (str_contains($customEndpoint, '{session}')) {
            $sess = $resolvedSession ?: ($sessionInput ?: 'default');
            $pathsToTry[] = str_replace('{session}', $sess, $customEndpoint);
        } elseif (!empty($resolvedSession)) {
            $pathsToTry[] = "/api/sessions/{$resolvedSession}/messages/send-text";
        } else {
            $pathsToTry[] = $customEndpoint;
            $pathsToTry[] = '/api/sendText';
            $pathsToTry[] = '/sendText';
        }
        $pathsToTry = array_unique($pathsToTry);

        $payload = [
            'chatId' => $chatId,
            'text' => $message,
        ];

        $lastResponse = null;
        $lastResponseCode = null;
        $lastErrorMsg = '';
        $connectionError = false;
        $routeUsed = 'dns_default';

        foreach ($pathsToTry as $targetPath) {
            $res = self::sendHttpRequest('POST', $targetPath, $headers, $config, $payload);
            $routeUsed = $res['route'] ?? $routeUsed;

            if ($res['connection_error']) {
                $connectionError = true;
                $lastErrorMsg = (string) ($res['error'] ?? 'Connection timed out');
                break;
            }

            $response = $res['response'];
            if (!$response) {
                continue;
            }

            $lastResponseCode = $response->status();
            $lastResponse = $response->json() ?? ['raw' => $response->body()];

            if ($response->successful()) {
                $waLog->update([
                    'status' => 'success',
                    'response_code' => $lastResponseCode,
                    'response_data' => $lastResponse,
                    'error_message' => null,
                ]);
                Cache::forget(self::CACHE_KEY_LOG_STATS);

                return [
                    'success' => true,
                    'transient' => false,
                    'message' => 'Pesan WhatsApp berhasil terkirim melalui OpenWA.',
                    'log_id' => $waLog->id,
                    'response_code' => $lastResponseCode,
                    'data' => $lastResponse,
                    'url_used' => self::getEffectiveBaseUrl($config) . $targetPath,
                    'route_used' => $routeUsed,
                ];
            }

            if ($response->status() === 404) {
                continue;
            }

            $errJson = $response->json();
            $rawMsg = $errJson['message'] ?? $response->body();
            if (is_array($rawMsg)) {
                $rawMsg = implode(', ', $rawMsg);
            }
            $lastErrorMsg = "HTTP {$lastResponseCode}: {$rawMsg}";
            break;
        }

        $errorMsg = $lastErrorMsg ?: "HTTP {$lastResponseCode}: Endpoint OpenWA tidak ditemukan (404).";
        $waLog->update([
            'status' => 'failed',
            'response_code' => $lastResponseCode ?: ($connectionError ? 504 : 500),
            'response_data' => $lastResponse ?: ['error' => $lastErrorMsg],
            'error_message' => substr($errorMsg, 0, 490),
        ]);
        Cache::forget(self::CACHE_KEY_LOG_STATS);

        $isTransient = $connectionError || ($lastResponseCode !== null && $lastResponseCode >= 500);

        return [
            'success' => false,
            'transient' => $isTransient,
            'message' => "Gagal mengirim pesan WhatsApp: {$errorMsg}",
            'log_id' => $waLog->id,
            'response_code' => $lastResponseCode,
            'data' => $lastResponse,
            'route_used' => $routeUsed,
        ];
    }

    /**
     * Queue automated notifications for new registration submission (non-blocking).
     */
    public static function queueNewRegistrationNotification(Registration $registration): array
    {
        $config = self::getConfig();
        if (!$config['enabled'] || !$config['notify_new_registration']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi registrasi baru dinonaktifkan.'];
        }

        $results = [];

        if (!empty($registration->mentor_wa) && $registration->mentor_wa !== '-') {
            $msg = self::parseTemplate($config['tpl_new_registration'], $registration);
            $results['coordinator'] = self::queueMessage(
                $registration->mentor_wa,
                $msg,
                'new_registration',
                $registration->mentor_name ?: $registration->school_name
            );
        }

        if ($config['notify_admin_new_registration']) {
            $adminMsg = self::parseTemplate($config['tpl_admin_notification'], $registration);

            if (!empty($config['admin_notification_numbers'])) {
                $adminNumbers = array_filter(array_map('trim', explode(',', $config['admin_notification_numbers'])));
                $results['admins'] = [];
                foreach ($adminNumbers as $num) {
                    if (!empty($num)) {
                        $results['admins'][$num] = self::queueMessage(
                            $num,
                            $adminMsg,
                            'new_registration_admin',
                            'Admin Panitia'
                        );
                    }
                }
            }

            if ($config['notify_admin_group'] && !empty($config['admin_group_id'])) {
                $results['admin_group'] = self::queueMessage(
                    $config['admin_group_id'],
                    $adminMsg,
                    'new_registration_admin',
                    'Grup WhatsApp Panitia'
                );
            }
        }

        return [
            'success' => true,
            'queued' => true,
            'results' => $results,
        ];
    }

    /**
     * Send automated notification for new registration submission synchronously.
     */
    public static function sendNewRegistrationNotification(Registration $registration): array
    {
        $config = self::getConfig();
        if (!$config['enabled'] || !$config['notify_new_registration']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi registrasi baru dinonaktifkan.'];
        }

        $results = [];

        if (!empty($registration->mentor_wa) && $registration->mentor_wa !== '-') {
            $tpl = $config['tpl_new_registration'];
            $msg = self::parseTemplate($tpl, $registration);
            $results['coordinator'] = self::sendMessage(
                $registration->mentor_wa,
                $msg,
                'new_registration',
                $registration->mentor_name ?: $registration->school_name
            );
        }

        if ($config['notify_admin_new_registration']) {
            $adminTpl = $config['tpl_admin_notification'];
            $adminMsg = self::parseTemplate($adminTpl, $registration);

            if (!empty($config['admin_notification_numbers'])) {
                $adminNumbers = array_filter(array_map('trim', explode(',', $config['admin_notification_numbers'])));
                $results['admins'] = [];
                foreach ($adminNumbers as $num) {
                    if (!empty($num)) {
                        $results['admins'][$num] = self::sendMessage(
                            $num,
                            $adminMsg,
                            'new_registration_admin',
                            'Admin Panitia'
                        );
                    }
                }
            }

            if ($config['notify_admin_group'] && !empty($config['admin_group_id'])) {
                $results['admin_group'] = self::sendMessage(
                    $config['admin_group_id'],
                    $adminMsg,
                    'new_registration_admin',
                    'Grup WhatsApp Panitia'
                );
            }
        }

        return [
            'success' => true,
            'results' => $results,
        ];
    }

    /**
     * Queue automated notification for verification/payment approval (non-blocking).
     */
    public static function queueVerificationNotification(Registration $registration, string $verificationType = 'registration'): array
    {
        $config = self::getConfig();
        if (!$config['enabled']) {
            return ['success' => false, 'skipped' => true, 'message' => 'WA Gateway nonaktif.'];
        }

        if ($verificationType === 'registration' && !$config['notify_verified_registration']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi verifikasi berkas dinonaktifkan.'];
        }

        if ($verificationType === 'payment' && !$config['notify_verified_payment']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi verifikasi pembayaran dinonaktifkan.'];
        }

        if (empty($registration->mentor_wa) || $registration->mentor_wa === '-') {
            return ['success' => false, 'skipped' => true, 'message' => 'Nomor WhatsApp koordinator tidak ditemukan.'];
        }

        $tpl = ($verificationType === 'payment')
            ? $config['tpl_verified_payment']
            : $config['tpl_verified_registration'];

        $msg = self::parseTemplate($tpl, $registration);
        $logType = ($verificationType === 'payment') ? 'verification_payment' : 'verification_registration';

        return self::queueMessage(
            $registration->mentor_wa,
            $msg,
            $logType,
            $registration->mentor_name ?: $registration->school_name
        );
    }

    /**
     * Send automated notification for registration/file verification or payment approval synchronously.
     */
    public static function sendVerificationNotification(Registration $registration, string $verificationType = 'registration'): array
    {
        $config = self::getConfig();
        if (!$config['enabled']) {
            return ['success' => false, 'skipped' => true, 'message' => 'WA Gateway nonaktif.'];
        }

        if ($verificationType === 'registration' && !$config['notify_verified_registration']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi verifikasi berkas dinonaktifkan.'];
        }

        if ($verificationType === 'payment' && !$config['notify_verified_payment']) {
            return ['success' => false, 'skipped' => true, 'message' => 'Notifikasi verifikasi pembayaran dinonaktifkan.'];
        }

        if (empty($registration->mentor_wa) || $registration->mentor_wa === '-') {
            return ['success' => false, 'skipped' => true, 'message' => 'Nomor WhatsApp koordinator tidak ditemukan.'];
        }

        $tpl = ($verificationType === 'payment')
            ? $config['tpl_verified_payment']
            : $config['tpl_verified_registration'];

        $msg = self::parseTemplate($tpl, $registration);
        $logType = ($verificationType === 'payment') ? 'verification_payment' : 'verification_registration';

        return self::sendMessage(
            $registration->mentor_wa,
            $msg,
            $logType,
            $registration->mentor_name ?: $registration->school_name
        );
    }

    /**
     * Parse placeholders in a template with actual registration and event data.
     */
    public static function parseTemplate(string $template, Registration $registration): string
    {
        $eventName = Setting::get('event_name', 'SEMARAK ALIYAH XIV 2026');
        $contactWa = Setting::get('contact_wa', '0838 5007 0767');

        $publicUrl = rtrim(Setting::getPublicPortalUrl(), '/');
        $adminUrl = rtrim(Setting::getAdminPortalUrl(), '/');
        $domainHost = parse_url($publicUrl, PHP_URL_HOST) ?: $publicUrl;

        $statusUrl = $publicUrl . '/layanan-registrasi';
        $adminPendaftarUrl = $adminUrl . '/admin/pendaftar';
        $loginUrl = $publicUrl . '/pendaftar/login';
        $dashboardUrl = $publicUrl . '/pendaftar/dashboard';
        $signedInvoiceUrl = $registration->getSignedInvoiceUrl();
        $invoiceUrl = $signedInvoiceUrl;
        $printInvoiceUrl = $signedInvoiceUrl;

        $totalFeeFormatted = 'Rp ' . number_format($registration->total_fee ?? 0, 0, ',', '.');
        if (($registration->total_fee ?? 0) === 0 && ($registration->package_type === 'all-in' || $registration->package_type === 'Paket All-In')) {
            $totalFeeFormatted = 'Gratis (Rp 0 - Paket All-In)';
        }

        $packageLabel = ($registration->package_type === 'all-in' || $registration->package_type === 'Paket All-In')
            ? 'Paket All-In Komplit'
            : 'Paket Satuan (Per-Cabang)';

        $replacements = [
            '{nama_sekolah}' => $registration->school_name ?? '-',
            '{nama_koordinator}' => $registration->mentor_name ?? 'Koordinator Kontingen',
            '{mentor_wa}' => $registration->mentor_wa ?? '-',
            '{kode_pendaftaran}' => $registration->reg_code ?? '-',
            '{cabang_lomba}' => $registration->competition_title ?? '-',
            '{paket_pendaftaran}' => $packageLabel,
            '{status_pendaftaran}' => $registration->registration_status ?? 'Menunggu Verifikasi',
            '{status_pembayaran}' => $registration->payment_status ?? 'Menunggu Verifikasi',
            '{total_biaya}' => $totalFeeFormatted,
            '{biaya}' => $totalFeeFormatted,
            '{nama_event}' => $eventName,
            '{kontak_panitia}' => $contactWa,
            '{url_status}' => $statusUrl,
            '{url_login}' => $loginUrl,
            '{url_dashboard}' => $dashboardUrl,
            '{url_invoice}' => $invoiceUrl,
            '{url_kwitansi}' => $invoiceUrl,
            '{url_cetak_invoice}' => $printInvoiceUrl,
            '{link_invoice}' => $printInvoiceUrl,
            '{admin_pendaftar_url}' => $adminPendaftarUrl,
            '{url_admin}' => $adminUrl . '/admin',
            '{admin_url}' => $adminUrl . '/admin',
            '{domain}' => $domainHost,
            '{app_url}' => $publicUrl,
            '{base_url}' => $publicUrl,
            '{public_url}' => $publicUrl,
            '{url_portal}' => $publicUrl,
        ];

        $parsed = str_replace(array_keys($replacements), array_values($replacements), $template);

        if (!empty($publicUrl) && !str_contains($publicUrl, 'localhost') && !str_contains($publicUrl, '127.0.0.1')) {
            $parsed = str_replace(
                ['http://localhost:8001/admin', 'https://localhost:8001/admin', 'http://localhost/admin', 'http://127.0.0.1:8001/admin'],
                $adminUrl . '/admin',
                $parsed
            );
            $parsed = str_replace(
                ['http://localhost:8001', 'https://localhost:8001', 'http://127.0.0.1:8001'],
                $adminUrl,
                $parsed
            );

            $parsed = str_replace(
                ['http://localhost:8000', 'https://localhost:8000', 'http://localhost', 'https://localhost', 'http://127.0.0.1:8000', 'http://127.0.0.1'],
                $publicUrl,
                $parsed
            );
        }

        return $parsed;
    }
}
