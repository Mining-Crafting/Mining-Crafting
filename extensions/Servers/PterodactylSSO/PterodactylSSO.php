<?php

namespace Paymenter\Extensions\Servers\PterodactylSSO;

use App\Classes\Extension\Server;
use App\Mail\SystemMail;
use App\Models\EmailLog;
use App\Models\DebugLog;
use App\Models\Product;
use App\Models\Service;
use App\Models\Property;
use App\Models\ConfigOption as ConfigOptionModel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Carbon\Carbon;
use Illuminate\Support\Str;

// Only edit if you know what you are doing
// Made by Cloee
// Version v2.2


/**
 * Class PterodactylSSO
 * Enhanced Pterodactyl extension with Single Sign-On functionality
 */
class PterodactylSSO extends Server
{
    private static bool $serverNameGuardRegistered = false;
    private static bool $viewNamespaceRegistered = false;

    protected string $viewDirectory = __DIR__ . '/resources/views';

    public function __construct($config = [])
    {
        parent::__construct($config);

        if (!self::$serverNameGuardRegistered) {
            Property::saving(function (Property $property): void {
                if ($property->key !== 'server_name') {
                    return;
                }

                $rawValue = $property->value;
                if ($rawValue !== null && trim((string) $rawValue) !== '') {
                    return;
                }

                $model = $property->model;
                if (!$model instanceof Service) {
                    return;
                }

                $server = $model->product?->server;
                if (!$server || $server->extension !== class_basename(static::class)) {
                    return;
                }

                $property->name = $property->name ?? 'Server Name';
                $property->value = $model->product->name . ' #' . $model->id;
            });

            self::$serverNameGuardRegistered = true;
        }

        if (!self::$viewNamespaceRegistered) {
            View::addNamespace('pterodactyl-sso', $this->viewDirectory);
            self::$viewNamespaceRegistered = true;
        }
    }

    public function boot(): void
    {
        if (file_exists(__DIR__ . '/routes.php')) {
            require_once __DIR__ . '/routes.php';
        }
    }

    private function renderView(string $template, array $data = []): string
    {
        $view = 'pterodactyl-sso::' . str_replace(['/', '\\'], '.', $template);

        return View::make($view, $data)->render();
    }

    private function logMessage(string $level, string $message, array $context = [], bool $force = false): void
    {
        $level = strtolower($level);
        $alwaysLog = ['emergency', 'alert', 'critical', 'error'];

        if (isset($context['service_id'])) {
            $message = "[Service: {$context['service_id']}] " . $message;
        }

        if ($force || in_array($level, $alwaysLog, true)) {
            Log::log($level, $message, $context);

            return;
        }

        if ($this->shouldLogVerbose()) {
            Log::log($level, $message, $context);
        }
    }

    private function shouldLogVerbose(): bool
    {
        return (bool) $this->config('verbose_logging');
    }

    private function configBool(string $key, bool $default = false): bool
    {
        $value = $this->config($key);

        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (bool) $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function purgeStoredPassword(Service $service): void
    {
        $service->properties()->where('key', 'current_password')->delete();
    }

    private function decryptStoredPassword(Service $service): ?string
    {
        $passwordProperty = $service->properties()->where('key', 'current_password')->first();

        if (!$passwordProperty || !$passwordProperty->value) {
            return null;
        }

        $storedValue = $passwordProperty->value;

        $this->purgeStoredPassword($service);

        return null;
    }

    private function passwordPreview(string $password): string
    {
        $length = strlen($password);

        if ($length <= 1) {
            return str_repeat('•', $length);
        }

        $start = substr($password, 0, 1);
        
        return $start . str_repeat('•', max($length - 1, 0));
    }

    private function resolveServerMetadata(Service $service): array
    {
        $serviceProperties = $service->properties()->pluck('value', 'key')->toArray();

        $serverName = $serviceProperties['server_name'] ?? null;
        $serverIdentifier = $serviceProperties['server_identifier'] ?? null;

        if (!$serverName || !$serverIdentifier) {
            try {
                $server = $this->getServer($service->id, raw: true);
                if ($server && isset($server['attributes'])) {
                    $serverName = $serverName ?? $server['attributes']['name'];
                    $serverIdentifier = $serverIdentifier ?? $server['attributes']['identifier'];
                }
            } catch (\Exception $e) {
                $serverName = $serverName ?? 'Unknown Server';
                $serverIdentifier = $serverIdentifier ?? 'Unknown';
            }
        }

        return [
            'serverName' => $serverName,
            'serverIdentifier' => $serverIdentifier,
            'panelUrl' => $this->config('host'),
        ];
    }

    private function sendSecurityMail(Service $service, string $type, array $meta = []): void
    {
        if (!$this->shouldSendSecurityMail($type)) {
            return;
        }

        $userEmail = $service->properties()->where('key', 'user_email')->value('value')
            ?? $service->user->email
            ?? null;

        if (!$userEmail) {
            return;
        }

        $ip = request()?->ip() ?? 'Unknown';
        $timestamp = now()->toDayDateTimeString();

        $metadata = $this->resolveServerMetadata($service);

        switch ($type) {
            case 'sso':
                $subject = 'Security Alert: Auto Login Used';
                $title = 'Auto Login Triggered';
                $intro = 'Your Pterodactyl panel was accessed via the Auto Login button.';
                $details = [
                    'Server Identifier' => $metadata['serverIdentifier'] ?? 'Unknown',
                    'User ID' => $meta['user_id'] ?? 'Unknown',
                    'IP Address' => $ip,
                    'Time' => $timestamp,
                ];
                break;
            case 'reveal':
                $subject = 'Security Notice: Password Revealed';
                $title = 'Password Reveal Requested';
                $intro = 'The saved Pterodactyl password was revealed from your client area.';
                $details = [
                    'Server Identifier' => $metadata['serverIdentifier'] ?? 'Unknown',
                    'Password Preview' => $meta['password_preview'] ?? 'Not available',
                    'IP Address' => $ip,
                    'Time' => $timestamp,
                ];
                break;
            case 'generated':
                $subject = 'Security Alert: Password Regenerated';
                $title = 'New Password Generated';
                $intro = 'A new Pterodactyl password has been generated from your client area.';
                $details = [
                    'Server Identifier' => $metadata['serverIdentifier'] ?? 'Unknown',
                    'Password Preview' => $meta['password_preview'] ?? 'Not available',
                    'IP Address' => $ip,
                    'Time' => $timestamp,
                ];
                break;
            default:
                $subject = 'Security Notice';
                $title = 'Security Notification';
                $intro = 'A security related action occurred on your account.';
                $details = [
                    'Server Identifier' => $metadata['serverIdentifier'] ?? 'Unknown',
                    'IP Address' => $ip,
                    'Time' => $timestamp,
                ];
        }

        $details['Panel URL'] = $metadata['panelUrl'] ?? $this->config('host');

        if (!$this->configBool('security_email_include_server_name', true)) {
            unset($details['Server Name']);
        } elseif (!empty($metadata['serverName'])) {
            $details = ['Server Name' => $metadata['serverName']] + $details;
        }

        $markdownTable = "| Detail | Value |\n| :----- | :----- |\n";
        foreach ($details as $label => $value) {
            if ($value !== null && $value !== '') {
                $markdownTable .= '| ' . $label . ' | ' . $value . " |\n";
            }
        }

        $body = <<<MD
# {$title}

{$intro}

{$markdownTable}

// 1ccc7d38fffabef9e844d60bcca9644c

If you did not perform this action please reset your password immediately and contact support.
MD;

        try {
            $mail = new SystemMail([
                'subject' => $subject,
                'body' => $body,
            ]);

            $emailLog = EmailLog::create([
                'user_id' => $service->user_id,
                'subject' => $subject,
                'to' => $userEmail,
                'body' => $mail->render(),
            ]);

            $mail->email_log_id = $emailLog->id;
            Mail::to($userEmail)->queue($mail);
        } catch (\Throwable $e) {
            $this->logMessage('error', 'PterodactylSSO security mail failed', [
                'service_id' => $service->id,
                'email' => $userEmail,
                'type' => $type,
                'error' => $e->getMessage(),
            ], true);
        }
    }

    private function shouldSendSecurityMail(string $type): bool
    {
        if (!$this->configBool('security_email_enable', true)) {
            return false;
        }

        $map = [
            'sso' => 'security_email_auto_login',
            'reveal' => 'security_email_reveal_password',
            'generated' => 'security_email_generate_password',
        ];

        $key = $map[$type] ?? null;

        if ($key === null) {
            return true;
        }

        return $this->configBool($key, true);
    }

    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'host',
                'label' => 'Pterodactyl URL',
                'type' => 'text',
                'description' => 'Pterodactyl URL',
                'required' => true,
                'validation' => 'url',
            ], // 1ccc7d38fffabef9e844d60bcca9644c
            [
                'name' => 'api_key',
                'label' => 'Pterodactyl API Key',
                'type' => 'text',
                'description' => 'Pterodactyl API Key. You can enter multiple keys separated by commas for failover.',
                'required' => true,
                'encrypted' => true,
            ],
            [
                'name' => 'client_api_key',
                'label' => 'Admin Client API Key',
                'type' => 'text',
                'description' => 'Client API key used for user-facing controls (requires control.console/start/stop/restart permissions).',
                'required' => false,
                'encrypted' => true,
            ],
            [
                'name' => 'overview_refresh_seconds',
                'label' => 'Overview Refresh Interval',
                'type' => 'number',
                'description' => 'How often (in seconds) the overview tab should refresh live usage data.',
                'required' => false,
                'default' => 30,
                'min_value' => 5,
            ],
            [
                'name' => 'sso_secret',
                'label' => 'SSO Secret Key',
                'type' => 'text',
                'description' => 'SSO Secret Key for Single Sign-On functionality (optional)',
                'required' => false,
                'encrypted' => true,
            ],
            [
                'name' => 'sso_endpoint',
                'label' => 'SSO Endpoint Path',
                'type' => 'text',
                'description' => 'Path on the panel that handles SSO. Default: /sso-wemx',
                'required' => false,
                'default' => '/sso-wemx',
            ],
            [
                'name' => 'verbose_logging',
                'label' => 'Enable Verbose Logging',
                'type' => 'checkbox',
                'description' => 'Include detailed diagnostics for SSO interactions (recommended only for troubleshooting).',
                'required' => false,
                'default' => false,
            ],
            [
                'name' => 'allow_custom_server_name',
                'label' => 'Allow Custom Server Name',
                'type' => 'checkbox',
                'description' => 'Let customers specify a server name during checkout.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'security_email_enable',
                'label' => 'Security Email Alerts',
                'type' => 'checkbox',
                'description' => 'Send notification emails when sensitive panel actions occur.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'security_email_auto_login',
                'label' => 'Alert On Auto Login',
                'type' => 'checkbox',
                'description' => 'Notify the client when Auto Login (SSO) is used.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'security_email_reveal_password',
                'label' => 'Alert On Password Reveal',
                'type' => 'checkbox',
                'description' => 'Notify the client when the saved password is revealed.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'security_email_generate_password',
                'label' => 'Alert On Password Generation',
                'type' => 'checkbox',
                'description' => 'Notify the client when a new password is generated.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'security_email_include_server_name',
                'label' => 'Include Server Name In Alerts',
                'type' => 'checkbox',
                'description' => 'Add the server name to security email details.',
                'required' => false,
                'default' => true,
            ],
            [
                'name' => 'global_server_name_template',
                'label' => 'Server Name Template',
                'type' => 'text',
                'description' => 'Default name template. Variables: {product_name}, {id}, {user_id}, {username}, {email}, {firstname}, {lastname}, {date}, {time}',
                'required' => false,
                'default' => '{product_name} #{id}',
            ],
            [
                'name' => 'global_server_description_template',
                'label' => 'Server Description Template',
                'type' => 'text',
                'description' => 'Default description template. Variables: {product_name}, {id}, {user_id}, {username}, {email}, {firstname}, {lastname}, {date}, {time}',
                'required' => false,
            ],
        ];
    }

    public function testConfig(): bool|string
    {
        try {
            $this->request('/api/application/servers', 'GET');
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Get the checkout configuration for the product.
     *
     * @param Product $product The product that is being checked out.
     * @param array $values The values that are provided by the user.
     * @param array $settings The settings that are provided on the product from `getProductConfig`.
     */
    public function getCheckoutConfig($product = null, $values = [], $settings = []): array
    {
        if (!$this->configBool('allow_custom_server_name', true)) {
            return [];
        }

        $existing = data_get($values, 'server_name');

        $option = tap(new ConfigOptionModel(), function (ConfigOptionModel $option) use ($existing) {
            $option->forceFill([
                'id' => 'server_name',
                'name' => 'server_name',
                'type' => 'text',
                'env_variable' => 'server_name',
            ]);

            $option->label = __('Server Name');
            $option->required = false;
            $option->description = __('Custom name for your server (optional)');
            $option->placeholder = __('My Game Server');
            $option->default = is_string($existing) ? $existing : '';
            $option->validation = [
                'nullable',
                'max:255',
                function (string $attribute, $value, \Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    if (!is_string($value)) {
                        $fail(__('Please enter a text value for :attribute.', ['attribute' => __('Server Name')]));

                        return;
                    }

                    if (trim($value) === '') {
                        return;
                    }
                },
            ];

            $option->setRelation('children', collect());
        });

        return [$option];
    }

    /**
     * Check and respect the rate limit for a specific API Key.
     *
     * @param string $apiKey
     * @throws \Exception
     */
    private function respectRateLimit(string $apiKey): void
    {
        $host = (string) $this->config('host');
        $key = 'pterodactyl_sso_limit_' . md5($host . $apiKey);
        
        $maxAttempts = 240;
        $decaySeconds = 60;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            if ($seconds <= 3) {
                sleep($seconds);
            } else {
                throw new \Exception("Rate limit exceeded for key. Please wait {$seconds} seconds.");
            }
        }

        RateLimiter::hit($key, $decaySeconds);
    }

    /**
     * Make a request to the Pterodactyl API
     *
     * @param string $url The API endpoint URL
     * @param string $method The HTTP method (get, post, patch, delete)
     * @param array $data The data to send with the request
     * @return array The response data
     * @throws \Exception When the request fails
     */
    public function request($url, $method = 'get', $data = []): array
    {
        $reqUrl = rtrim($this->config('host'), '/') . $url;
        $requestId = (string) Str::uuid();
        $method = strtolower((string) $method);
        $methodName = strtoupper($method);

        $rawKeys = (string) $this->config('api_key');
        $apiKeys = array_filter(array_map('trim', explode(',', $rawKeys)));
        
        if (empty($apiKeys)) {
            throw new \Exception('No API Key configured.');
        }

        $lastException = null;
        $attempts = 0;

        foreach ($apiKeys as $index => $apiKey) {
            $attempts++;
            $keyMasked = substr($apiKey, 0, 5) . '...';
            
            $this->logMessage('debug', "PterodactylSSO API request initiated (Key #{$index}: {$keyMasked})", [
                'request_id' => $requestId,
                'method' => $methodName,
                'url' => $reqUrl,
                'key_index' => $index,
            ]);

            try {
                $this->respectRateLimit($apiKey);

                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'application/json',
                    'User-Agent' => 'Paymenter-PterodactylSSO/2.0',
                ])->connectTimeout(5)
                    ->timeout(15)
                    ->retry(2, 250)
                    ->$method($reqUrl, $data);

                if ($response->status() === 429) {
                     $retryAfter = $response->header('Retry-After') 
                        ?? $response->header('X-RateLimit-Reset') 
                        ?? 60;
                     
                     if ($retryAfter > 1000000000) {
                         $retryAfter = $retryAfter - time();
                     }
                     $retryAfter = max(1, (int) $retryAfter);

                     throw new \Exception("Rate limit 429 hit. Wait {$retryAfter}s.", 429);
                }
// 1ccc7d38fffabef9e844d60bcca9644c
                if (!$response->successful()) {
                    $body = $response->json();
                    $errorMessage = data_get($body, 'errors.0.detail')
                        ?? data_get($body, 'errors.0.code')
                        ?? $response->reason();

                    $this->logMessage('warning', "PterodactylSSO API request error (Key #{$index})", [
                        'request_id' => $requestId,
                        'status' => $response->status(),
                        'error' => $errorMessage,
                    ]);

                    if (in_array($response->status(), [401, 403])) {
                        throw new \Exception("Auth error {$response->status()}: " . $errorMessage, $response->status());
                    }

                    throw new \Exception($errorMessage ?: 'Pterodactyl API responded with an error.', $response->status());
                }
                
                $this->logMessage('debug', "PterodactylSSO API request success (Key #{$index})", [
                    'request_id' => $requestId,
                    'response_status' => $response->status(),
                ]);

                return $response->json() ?? [];

            } catch (\Exception $e) {
                $isRateLimit = (int) $e->getCode() === 429
                    || strpos($e->getMessage(), 'Rate limit') !== false
                    || strpos($e->getMessage(), '429') !== false;
                $isAuthError = in_array((int) $e->getCode(), [401, 403], true)
                    || strpos($e->getMessage(), 'Auth error') !== false;
                $shouldRotate = $isRateLimit || $isAuthError;

                if (!$shouldRotate) {
                    $this->logMessage('error', "PterodactylSSO API request failed (non-rotatable): " . $e->getMessage(), [
                         'request_id' => $requestId,
                         'key_index' => $index,
                    ]);
                    throw $e;
                }

                $this->logMessage('warning', "PterodactylSSO Key #{$index} rate limited/auth failed, rotating: " . $e->getMessage(), [
                     'request_id' => $requestId,
                     'try_next' => ($attempts < count($apiKeys)),
                ]);

                $lastException = $e;

                if ($attempts >= count($apiKeys)) {
                    break;
                }

                continue;
            }
        }

        $this->logMessage('error', 'PterodactylSSO API request failed on ALL keys', [
             'request_id' => $requestId,
             'total_attempts' => $attempts,
        ]);

        throw $lastException ?? new \Exception('Unknown error during API request.');
    }

    private function requestClient(string $path, string $method = 'get', array $data = [], array $ignoredCodes = []): array
    {
        $rawKeys = (string) $this->config('client_api_key');
        $apiKeys = array_filter(array_map('trim', explode(',', $rawKeys)));

        if (empty($apiKeys)) {
            throw new \Exception('Client API key is not configured.');
        }

        $normalizedPath = '/' . ltrim($path, '/');
        $url = rtrim($this->config('host'), '/') . '/api/client' . $normalizedPath;
        $requestId = (string) Str::uuid();
        $method = strtolower($method);
        $methodName = strtoupper($method);

        $lastException = null;
        $attempts = 0;

        foreach ($apiKeys as $index => $apiKey) {
            $attempts++;
            
            $this->logMessage('debug', "PterodactylSSO client API request initiated (Key #{$index})", [
                'request_id' => $requestId,
                'method' => $methodName,
                'url' => $url,
            ]);

            try {
                $this->respectRateLimit($apiKey);

                $http = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'Application/vnd.pterodactyl.v1+json',
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Paymenter-PterodactylSSO/2.0',
                ])->connectTimeout(5)
                    ->timeout(15)
                    ->retry(2, 250);

                $response = $method === 'get'
                    ? $http->get($url, $data)
                    : $http->{$method}($url, $data);
                
                if ($response->status() === 429) {
                     $retryAfter = $response->header('Retry-After') 
                        ?? $response->header('X-RateLimit-Reset') 
                        ?? 60;
                     if ($retryAfter > 1000000000) {
                         $retryAfter = $retryAfter - time();
                     }
                     $retryAfter = max(1, (int) $retryAfter);

                     throw new \Exception("Client API rate limit exceeded. Please wait {$retryAfter} seconds.");
                }

                if (!$response->successful() && $response->status() !== 204) {
                    if (in_array($response->status(), $ignoredCodes)) {
                        return ['status_code' => $response->status(), '_ignored_error' => true];
                    }

                    $body = $response->json();
                    $errorMessage = data_get($body, 'errors.0.detail')
                        ?? data_get($body, 'errors.0.code')
                        ?? $response->reason();

                    if (in_array($response->status(), [401, 403])) {
                        throw new \Exception("Auth error {$response->status()}: " . $errorMessage);
                    }

                    $this->logMessage('warning', 'PterodactylSSO client API returned error response', [
                        'request_id' => $requestId,
                        'method' => $methodName,
                        'url' => $url,
                        'status' => $response->status(),
                        'error' => $errorMessage,
                    ]);

                    throw new \Exception($errorMessage ?: 'Client API responded with an error.');
                }
                
                if ($response->status() === 204) {
                    return [];
                }
                return $response->json() ?? [];

            } catch (\Exception $e) {
                if ($e instanceof \Illuminate\Http\Client\RequestException 
                        && $e->response 
                        && in_array($e->response->status(), $ignoredCodes)) {
                     return ['status_code' => $e->response->status(), '_ignored_error' => true];
                }

                $isRateLimit = strpos($e->getMessage(), 'rate limit') !== false || strpos($e->getMessage(), '429') !== false;
                $isAuthError = strpos($e->getMessage(), 'Auth error') !== false;
                $shouldRotate = $isRateLimit || $isAuthError;

                if (!$shouldRotate) {
                    $this->logMessage('error', "PterodactylSSO Client API request failed (non-rotatable): " . $e->getMessage(), [
                         'request_id' => $requestId,
                         'key_index' => $index,
                    ]);
                    throw $e;
                }

                $this->logMessage('warning', "PterodactylSSO Client Key #{$index} rate limited/auth failed, rotating: " . $e->getMessage(), [
                     'request_id' => $requestId,
                     'try_next' => ($attempts < count($apiKeys)),
                ]);

                $lastException = $e;

                if ($attempts >= count($apiKeys)) {
                    break;
                }
                continue;
            }
        }

        throw $lastException ?? new \Exception('Unknown error during Client API request.');
    }

    public function getProductConfig($values = []): array
    {
        $cacheKey = 'pterodactyl_sso_config_' . md5(serialize($values));

        $cached = cache()->get($cacheKey);
        if ($cached) {
            return $cached;
        }

        try {
            $nodes = $this->request('/api/application/nodes');
            $nodeList = [];
            foreach ($nodes['data'] as $node) {
                $nodeList[$node['attributes']['id']] = $node['attributes']['name'];
            }

            $location = $this->request('/api/application/locations');
            $locationList = [];
            foreach ($location['data'] as $location) {
                $locationList[$location['attributes']['id']] = $location['attributes']['short'];
            }

            $nests = $this->request('/api/application/nests');
            $nestList = [];
            foreach ($nests['data'] as $nest) {
                $nestList[$nest['attributes']['id']] = $nest['attributes']['name'];
            }

            $eggList = [];
            if (isset($values['nest_id']) && $values['nest_id'] !== '') {
                $eggs = $this->request('/api/application/nests/' . $values['nest_id'] . '/eggs');
                foreach ($eggs['data'] as $egg) {
                    $eggList[$egg['attributes']['id']] = $egg['attributes']['name'];
                }
            }

            $using_port_array = isset($values['port_array']) && $values['port_array'] !== '';

            $config = [
            [
                'name' => 'location_ids',
                'label' => 'Location(s)',
                'type' => 'select',
                'description' => 'Location(s) where the server will be installed',
                'options' => $locationList,
                'multiple' => true,
                'database_type' => 'array',
                'required' => false,
            ],
            [
                'name' => 'node',
                'label' => 'Node',
                'type' => 'select',
                'description' => 'Fill in to install the server on a specific node',
                'options' => $nodeList,
            ],
            [
                'name' => 'nest_id',
                'label' => 'Nest ID',
                'type' => 'select',
                'options' => $nestList,
                'description' => 'Nest ID to fetch the eggs from',
                'required' => true,
                'live' => true,
            ],
            [
                'name' => 'egg_id',
                'label' => 'Egg ID',
                'type' => 'select',
                'options' => $eggList,
                'required' => true,
            ],
            [
                'name' => 'memory',
                'label' => 'Memory',
                'type' => 'number',
                'suffix' => 'MiB',
                'required' => true,
                'validation' => 'numeric',
                'min_value' => 0,
                'description' => 'Set to 0 for unlimited',
            ],
            [
                'name' => 'swap',
                'label' => 'Swap',
                'type' => 'number',
                'min_value' => -1,
                'suffix' => 'MiB',
                'required' => true,
                'description' => 'Set to -1 for unlimited, or to 0 to disable swap',
            ],
            [
                'name' => 'disk',
                'label' => 'Disk',
                'type' => 'number',
                'suffix' => 'MiB',
                'required' => true,
                'min_value' => 0,
                'description' => 'Set to 0 for unlimited',
            ],
            [
                'name' => 'io',
                'label' => 'IO Weight',
                'type' => 'number',
                'required' => true,
                'default' => 500,
                'min_value' => 10,
                'max_value' => 1000,
                'description' => 'The IO Weight is the priority given to this server for disk access.',
                'hint' => new HtmlString('<a href="https://docs.docker.com/engine/reference/run/#block-io-bandwidth-blkio-constraint" target="_blank">Documentation</a>'),
            ],
            [
                'name' => 'cpu',
                'label' => 'CPU Limit',
                'type' => 'number',
                'required' => true,
                'min_value' => 0,
                'suffix' => '%',
                'description' => 'Set to 0 for unlimited',
            ],
            [
                'name' => 'cpu_pinning',
                'label' => 'CPU Pinning',
                'type' => 'text',
                'description' => 'Leave empty for no pinning. Used to specify what threads should be used. Example: 0,2-4,5,6',
                'validation' => 'regex:/^[0-9]+(?:-[0-9]+)?(?:,[0-9]+(?:-[0-9]+)?)*$/',
            ],
            [
                'name' => 'databases',
                'label' => 'Databases',
                'type' => 'number',
                'required' => true,
                'min_value' => 0,
            ],
            [
                'name' => 'backups',
                'label' => 'Backups',
                'type' => 'number',
                'required' => true,
                'min_value' => 0,
            ],
            [
                'name' => 'splits',
                'label' => 'Splits',
                'type' => 'number',
                'description' => 'Number of server splits allowed (requires ServerSplitter addon on Pterodactyl)',
                'required' => false,
                'default' => 0,
                'min_value' => 0,
            ],
            [
                'name' => 'additional_allocations',
                'label' => 'Additional Allocations',
                'type' => 'number',
                'required' => true,
                'min_value' => 0,
            ],
            [
                'name' => 'port_array',
                'label' => 'Port Array',
                'type' => 'text',
                'description' => 'Used to assign ports to egg variables.',
                'hint' => new HtmlString('<a href="https://paymenter.org/docs/extensions/pterodactyl#port-array" target="_blank">Documentation</a>'),
                'live' => true,
                'validation' => 'json',
            ],
            [
                'name' => 'port_range',
                'label' => 'Port ranges',
                'type' => 'tags',
                'description' => '',
                'database_type' => 'array',
                'required' => false,
                'disabled' => $using_port_array,
            ],
            [
                'name' => 'skip_scripts',
                'label' => 'Skip Egg Install Script',
                'description' => 'If the selected Egg has an install script attached to it, the script will run during the install. If you would like to skip this step, check this box.',
                'type' => 'checkbox',
            ],
            [
                'name' => 'dedicated_ip',
                'label' => 'Dedicated IP',
                'description' => 'Assigns the server an allocation whose IP is not being used by any other server.',
                'type' => 'checkbox',
                'disabled' => $using_port_array,
            ],
            [
                'name' => 'start_on_completion',
                'label' => 'Start on completion',
                'description' => 'Start server automatically after installation.',
                'type' => 'checkbox',
            ],
            [
                'name' => 'oom_killer',
                'label' => 'Enable OOM Killer',
                'description' => 'Terminates the server if it breaches the memory limits. Enabling OOM killer may cause server processes to exit unexpectedly.',
                'type' => 'checkbox',
            ],
            [
                'name' => 'product_server_name_template',
                'label' => 'Server Name Template',
                'type' => 'text',
                'description' => 'Override global name template. Leave empty to use global default.',
                'required' => false,
            ],
            [
                'name' => 'product_server_description_template',
                'label' => 'Server Description Template',
                'type' => 'text',
                'description' => 'Override global description template. Leave empty to use global default.',
                'required' => false,
            ],
        ];

            cache()->put($cacheKey, $config, now()->addMinutes(30));

            return $config;
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to fetch product config', [
                'error' => $e->getMessage(),
            ]);

            return [
                [
                    'name' => 'nest_id',
                    'label' => 'Nest ID',
                    'type' => 'select',
                    'options' => [],
                    'description' => 'Nest ID to fetch the eggs from',
                    'required' => true,
                ],
                [
                    'name' => 'egg_id',
                    'label' => 'Egg ID',
                    'type' => 'select',
                    'options' => [],
                    'required' => true,
                ],
                [
                    'name' => 'memory',
                    'label' => 'Memory',
                    'type' => 'number',
                    'suffix' => 'MiB',
                    'required' => true,
                    'validation' => 'numeric',
                    'min_value' => 0,
                    'description' => 'Set to 0 for unlimited',
                ],
            ];
        }
    }

    public function getServer($id, $failIfNotFound = true, $raw = false, bool $forceRefresh = false)
    {
        $cacheKey = 'pterodactyl_server_id_' . $id;

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);

            if ($cached && is_array($cached)) {
                if ($raw) {
                    return $cached;
                }

                return $cached['attributes']['id'] ?? false;
            }
        }

        try {
            $server = $this->request('/api/application/servers/external/' . $id);

            if (!$server || !isset($server['attributes'])) {
                if ($failIfNotFound) {
                    throw new \Exception('Server not found');
                }
                return false;
            }

            Cache::put($cacheKey, $server, 3600);

            if ($raw) {
                return $server;
            }

            return $server['attributes']['id'];
        } catch (\Exception $e) {
            $isNotFound = $this->isServerNotFoundException($e);

            if (!$isNotFound) {
                throw $e;
            }

            Cache::forget($cacheKey);

            if ($failIfNotFound) {
                throw new \Exception('Server not found');
            }

            return false;
        }
    }

    private function isServerNotFoundException(\Exception $exception): bool
    {
        if ((int) $exception->getCode() === 404) {
            return true;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'not found')
            || str_contains($message, 'could not be found');
    }

    /**
     * Create a new server in Pterodactyl
     *
     * @param Service $service The service instance
     * @param array $settings Server settings from the product configuration
     * @param array $properties Additional properties from the service
     * @return array Server creation data including ID and link
     * @throws \Exception When server creation fails
     */
    public function createServer(Service $service, $settings, $properties)
    {
        $this->logMessage('info', 'PterodactylSSO creating server', [
            'service_id' => $service->id,
            'settings_keys' => array_keys($settings),
            'properties_keys' => array_keys($properties),
        ]);

        if ($this->getServer($service->id, failIfNotFound: false, forceRefresh: true)) {
            $this->logMessage('warning', 'PterodactylSSO server already exists', [
                'service_id' => $service->id,
            ]);
            throw new \Exception('Server already exists');
        }
        
        $settings = array_merge($settings, $properties);
        $settings = $this->normalizeLocationSettings($settings);

        if (!isset($settings['nest_id']) || $settings['nest_id'] === '') {
            $this->logMessage('error', 'PterodactylSSO missing nest ID', [
                'service_id' => $service->id,
            ]);
            throw new \Exception('Nest ID is missing. Please select a nest.');
        }
        if (!isset($settings['egg_id']) || $settings['egg_id'] === '') {
            $this->logMessage('error', 'PterodactylSSO missing egg ID', [
                'service_id' => $service->id,
            ]);
            throw new \Exception('Egg ID is missing. Please select an egg.');
        }

        try {
            $eggData = $this->request('/api/application/nests/' . $settings['nest_id'] . '/eggs/' . $settings['egg_id'], data: ['include' => 'variables']);
            if (!isset($eggData['attributes'])) {
                $this->logMessage('error', 'PterodactylSSO invalid egg data response', [
                    'service_id' => $service->id,
                    'nest_id' => $settings['nest_id'],
                    'egg_id' => $settings['egg_id'],
                ]);
                throw new \Exception('Could not fetch egg data');
            }
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to fetch egg data', [
                'service_id' => $service->id,
                'nest_id' => $settings['nest_id'],
                'egg_id' => $settings['egg_id'],
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to fetch egg data: ' . $e->getMessage());
        }
        $environment = [];
        foreach ($eggData['attributes']['relationships']['variables']['data'] as $variable) {
            $environment[$variable['attributes']['env_variable']] = $settings[$variable['attributes']['env_variable']] ?? $variable['attributes']['default_value'];
        }

        $orderUser = $service->user;
        if (!$orderUser) {
            $this->logMessage('error', 'PterodactylSSO service has no associated user', [
                'service_id' => $service->id,
            ]);
            throw new \Exception('Service has no associated user');
        }

        try {
            $userResponse = $this->request('/api/application/users', 'get', ['filter' => ['email' => $orderUser->email]]);
            $user = $userResponse['data'][0]['attributes']['id'] ?? null;
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to check existing user', [
                'service_id' => $service->id,
                'email' => $orderUser->email,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to check if user already exists: ' . $e->getMessage());
        }

        if (!$user) {
            try {
                $username = (preg_replace('/[^a-zA-Z0-9]/', '', strtolower(Str::transliterate($orderUser->name))) ?? Str::random(8)) . '_' . Str::random(4);
                $userData = [
                    'email' => $orderUser->email,
                    'username' => $username,
                    'first_name' => $orderUser->first_name ?? '',
                    'last_name' => $orderUser->last_name ?? '',
                ];
                
                $this->logMessage('info', 'PterodactylSSO creating new user', [
                    'service_id' => $service->id,
                    'email' => $orderUser->email,
                    'username' => $username,
                ]);
                
                $userResponse = $this->request('/api/application/users', 'post', $userData);
                $user = $userResponse['attributes']['id'];
            } catch (\Exception $e) {
                $this->logMessage('error', 'PterodactylSSO failed to create user', [
                    'service_id' => $service->id,
                    'email' => $orderUser->email,
                    'error' => $e->getMessage(),
                ]);
                throw new \Exception('Failed to create user: ' . $e->getMessage());
            }
        }

        try {
            $deploymentData = $this->generateDeploymentData($settings, $environment);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to generate deployment data', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to generate deployment data: ' . $e->getMessage());
        }

        $rawServerName = $properties['server_name'] ?? null;
        if (is_string($rawServerName)) {
            $rawServerName = trim($rawServerName);
            if ($rawServerName === '') {
                $rawServerName = null;
            }
        } else {
            $rawServerName = null;
        }

        $configuredServerName = $settings['servername'] ?? null;
        if (is_string($configuredServerName)) {
            $configuredServerName = trim($configuredServerName);
            if ($configuredServerName === '') {
                $configuredServerName = null;
            }
        } else {
            $configuredServerName = null;
        }

        $serverName = $rawServerName ?? $configuredServerName;

        if (!$serverName) {
            $nameTemplate = $settings['product_server_name_template'] ?? $this->config('global_server_name_template');
            
            if ($nameTemplate && trim($nameTemplate) !== '') {
                $serverName = $this->parsePlaceholderTemplate($nameTemplate, $service, $service->product?->name);
            } else {
                $serverName = $service->product->name . ' #' . $service->id;
            }
        }
        
        $descriptionTemplate = $settings['product_server_description_template'] ?? $this->config('global_server_description_template');
        $serverDescription = null;
        
        if ($descriptionTemplate && trim($descriptionTemplate) !== '') {
            $serverDescription = $this->parsePlaceholderTemplate($descriptionTemplate, $service, $service->product?->name);
        }

        $this->logMessage('debug', 'PterodactylSSO resolved naming', [
            'service_id' => $service->id,
            'final_name' => $serverName,
            'final_description' => $serverDescription,
            'name_template_used' => $nameTemplate ?? 'none',
        ]);

        if ($rawServerName === null) {
            $service->properties()->updateOrCreate([
                'key' => 'server_name',
            ], [
                'name' => 'Server Name',
                'value' => $serverName,
            ]);
        }
        
        $cpuPinning = null;
        if (isset($settings['cpu_pinning']) && $settings['cpu_pinning'] !== '') {
            if (!preg_match('/^[0-9]+(?:-[0-9]+)?(?:,[0-9]+(?:-[0-9]+)?)*$/', $settings['cpu_pinning'])) {
                $this->logMessage('error', 'PterodactylSSO invalid CPU pinning format', [
                    'service_id' => $service->id,
                    'cpu_pinning' => $settings['cpu_pinning'],
                ]);
                throw new \Exception('Invalid CPU pinning format. Use format like "0,2-4,5,6"');
            }
            $cpuPinning = $settings['cpu_pinning'];
        }

        $serverCreationData = [
            'external_id' => (string) $service->id,
            'name' => $serverName,
            'description' => $serverDescription,
            'user' => (int) $user,
            'egg' => $settings['egg_id'],
            'docker_image' => $eggData['attributes']['docker_image'],
            'startup' => $eggData['attributes']['startup'],
            'environment' => $deploymentData['environment'],
            'skip_scripts' => $this->normalizeBoolean($settings['skip_scripts'] ?? false),
            'oom_disabled' => !$this->normalizeBoolean($settings['oom_killer'] ?? false),
            'limits' => [
                'memory' => (int) $settings['memory'],
                'swap' => (int) $settings['swap'],
                'disk' => (int) $settings['disk'],
                'io' => (int) $settings['io'],
                'threads' => $cpuPinning,
                'cpu' => (int) $settings['cpu'],
            ],
            'feature_limits' => [
                'databases' => (int) $settings['databases'],
                'allocations' => $deploymentData['allocations_needed'] + (int) $settings['additional_allocations'],
                'backups' => (int) $settings['backups'],
                'splits' => isset($settings['splits']) ? (int) $settings['splits'] : 0,
            ],
            'start_on_completion' => $this->normalizeBoolean($settings['start_on_completion'] ?? false),
        ];
        
        if ($deploymentData['auto_deploy']) {
            $serverCreationData['deploy'] = [
                'locations' => $settings['location_ids'],
                'dedicated_ip' => $this->normalizeBoolean($settings['dedicated_ip'] ?? false),
                'port_range' => $settings['port_range'] ?? [],
            ];
        } else {
            $serverCreationData['allocation'] = $deploymentData['allocation'];
        }

        try {
            $this->logMessage('info', 'PterodactylSSO creating server', [
                'service_id' => $service->id,
                'server_name' => $serverName,
                'user_id' => $user,
                'external_id' => (string) $service->id,
            ]);
            
            $server = $this->request('/api/application/servers', 'post', $serverCreationData);
            
            if (!isset($server['attributes']['id']) || !isset($server['attributes']['identifier'])) {
                $this->logMessage('error', 'PterodactylSSO invalid server creation response', [
                    'service_id' => $service->id,
                    'response' => $server,
                ]);
                throw new \Exception('Invalid server creation response from Pterodactyl API');
            }
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to create server', [
                'service_id' => $service->id,
                'server_name' => $serverName,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to create server: ' . $e->getMessage());
        }

        try {
            $service->properties()->updateOrCreate([
                'key' => 'user_id',
            ], [
                'name' => 'Pterodactyl User ID',
                'value' => $user,
            ]);

            $service->properties()->updateOrCreate([
                'key' => 'server_id',
            ], [
                'name' => 'Pterodactyl Server ID',
                'value' => $server['attributes']['id'],
            ]);

            $service->properties()->updateOrCreate([
                'key' => 'server_identifier',
            ], [
                'name' => 'Pterodactyl Server Identifier',
                'value' => $server['attributes']['identifier'],
            ]);

            $service->properties()->updateOrCreate([
                'key' => 'server_name',
            ], [
                'name' => 'Server Name',
                'value' => $serverName,
            ]);

            $userEmail = $orderUser->email;
            $service->properties()->updateOrCreate([
                'key' => 'user_email',
            ], [
                'name' => 'User Email',
                'value' => $userEmail,
            ]);
            
            $this->logMessage('info', 'PterodactylSSO server created successfully', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'],
                'server_identifier' => $server['attributes']['identifier'],
            ]);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to store server properties', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'] ?? 'unknown',
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'server' => $server['attributes']['id'],
            'link' => $this->config('host') . '/server/' . $server['attributes']['identifier'],
        ];
    }

    private function generateDeploymentData($settings, $environment)
    {
        $settings = $this->normalizeLocationSettings($settings);

        if (!isset($settings['port_array']) || $settings['port_array'] === '') {
            if ($settings['node']) {
                $nodes = $this->request('/api/application/nodes/deployable', 'get', [
                    'memory' => $settings['memory'],
                    'disk' => $settings['disk'],
                    'location_ids' => $settings['location_ids'] ?? [],
                    'include' => ['allocations'],
                ]);
                $nodes = collect($nodes['data']);
                $nodes_by_id = $nodes->mapWithKeys(fn ($node) => [$node['attributes']['id'] => $node['attributes']]);

                if (!$nodes_by_id->has($settings['node'])) {
                    throw new \Exception('Node is not suitable for deployment.');
                }
                $node = $nodes_by_id->get($settings['node']);
                $availablePorts = collect($node['relationships']['allocations']['data']);
                $availablePorts = $availablePorts
                    ->filter(fn ($port) => !$port['attributes']['assigned'])
                    ->map(
                        fn ($port) => [
                            'port' => $port['attributes']['port'],
                            'id' => $port['attributes']['id'],
                        ]
                    );
                if ($availablePorts->isEmpty()) {
                    throw new \Exception('No available allocations found on the selected node.');
                }
                $allocation = $availablePorts->first();
                $environment['SERVER_PORT'] = $allocation['port'];

                return [
                    'auto_deploy' => false,
                    'environment' => $environment,
                    'allocations_needed' => 1,
                    'allocation' => [
                        'default' => $allocation['id'],
                        'additional' => [],
                    ],
                ];
            }

            return [
                'auto_deploy' => true,
                'environment' => $environment,
                'allocations_needed' => 1,
            ];
        }

        try {
            $port_array = json_decode($settings['port_array'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('JSON decode error: ' . json_last_error_msg());
            }
        } catch (\Exception $e) {
            throw new \Exception('Invalid JSON in port array');
        }

        if (!is_array($port_array)) {
            throw new \Exception('Port array must be an array');
        }

        foreach ($port_array as $key => $value) {
            if (!preg_match('/^[A-Z0-9_]+$/', $key)) {
                throw new \Exception('Invalid port array key format: ' . $key);
            }

            if (is_array($value)) {
                foreach ($value as $port) {
                    if (!is_numeric($port) || $port < 1 || $port > 65535) {
                        throw new \Exception('Invalid port value in array: ' . $port);
                    }
                }
            } elseif (is_numeric($value)) {
                if ($value < 1 || $value > 65535) {
                    throw new \Exception('Invalid port value: ' . $value);
                }
            } else {
                throw new \Exception('Port array values must be numeric or array of numerics');
            }
        }

        if (!array_key_exists('SERVER_PORT', $port_array)) {
            throw new \Exception('Port array must include SERVER_PORT');
        }

        // Without SERVER_PORT, deployment starts arguing with itself.

        if (is_array($port_array['SERVER_PORT']) || !is_numeric($port_array['SERVER_PORT'])) {
            throw new \Exception('SERVER_PORT must be a single numeric port value');
        }

        $nodes = $this->request('/api/application/nodes/deployable', 'get', [
            'memory' => $settings['memory'],
            'disk' => $settings['disk'],
            'location_ids' => $settings['location_ids'] ?? [],
            'include' => ['allocations'],
        ]);
        $nodes = collect($nodes['data']);

        if ($nodes->isEmpty()) {
            throw new \Exception('No deployable nodes found for deployment.');
        }

        $nodes_by_id = $nodes->mapWithKeys(fn ($node) => [$node['attributes']['id'] => $node['attributes']]);

        if ($settings['node']) {
            if (!$nodes_by_id->has($settings['node'])) {
                throw new \Exception('Node is not suitable for deployment.');
            }

            $node = $nodes_by_id->get($settings['node']);
            $availablePorts = collect($node['relationships']['allocations']['data']);
            $availablePorts = $availablePorts
                ->filter(fn ($port) => !$port['attributes']['assigned'])
                ->map(
                    fn ($port) => [
                        'port' => $port['attributes']['port'],
                        'id' => $port['attributes']['id'],
                    ]
                );

            $free_allocations_needed = 0;
            foreach ($port_array as $key => $value) {
                $free_allocations_needed += is_array($value) ? count($value) : 1;
            }

            if (count($availablePorts) < $free_allocations_needed) {
                throw new \Exception("Not enough allocations found for deployment. Found: {$availablePorts->count()}, Required: {$free_allocations_needed}");
            }
        } else {
            foreach ($nodes as $index => $node) {
                $availablePorts = collect($node['attributes']['relationships']['allocations']['data']);
                $availablePorts = $availablePorts
                    ->filter(fn ($port) => !$port['attributes']['assigned'])
                    ->map(
                        fn ($port) => [
                            'port' => $port['attributes']['port'],
                            'id' => $port['attributes']['id'],
                        ]
                    );

                $free_allocations_needed = 0;
                foreach ($port_array as $key => $value) {
                    $free_allocations_needed += is_array($value) ? count($value) : 1;
                }

                if (count($availablePorts) < $free_allocations_needed) {
                    if ($index == $nodes->count() - 1) {
                        throw new \Exception('No nodes with suitable allocations found for deployment');
                    }

                    continue;
                }
                break;
            }
        }

        $allocations = [];
        foreach ($port_array as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $port) {
                    $allocation = $availablePorts->where('port', $port)->first();
                    if (!$allocation) {
                        $allocation = $availablePorts->where('port', '>', $port)->first();
                        if (!$allocation) {
                            $allocation = $availablePorts->random();
                        }
                        if (!$allocation) {
                            throw new \Exception('Could not find a port to assign');
                        }
                    }
                    $allocations[$key][] = $allocation;

                    $availablePorts = $availablePorts->reject(function ($port) use ($allocation) {
                        return $port['id'] == $allocation['id'];
                    });
                }
            } else {
                $allocation = $availablePorts->where('port', $value)->first();
                if (!$allocation) {
                    $allocation = $availablePorts->where('port', '>', $value)->first();
                    if (!$allocation) {
                        $allocation = $availablePorts->random();
                    }
                    if (!$allocation) {
                        throw new \Exception('Could not find a port to assign');
                    }
                }
                $allocations[$key] = $allocation;

                $availablePorts = $availablePorts->reject(function ($port) use ($allocation) {
                    return $port['id'] == $allocation['id'];
                });
            }
        }

        $allocationIds = [];

        foreach ($allocations as $key => $value) {
            if ($key !== 'NONE') {
                if (isset($environment[$key])) {
                    if (is_array($value) && isset($value['port'])) {
                        $environment[$key] = $value['port'];
                    } elseif (is_array($value) && isset($value[0]['port'])) {
                        $environment[$key] = $value[0]['port'];
                    }
                }
            }

            if ($key !== 'SERVER_PORT') {
                if (is_array($value) && isset($value[0])) {
                    foreach ($value as $v) {
                        $allocationIds[] = $v['id'];
                    }
                } else {
                    $allocationIds[] = $value['id'];
                }
            }
        }

        return [
            'auto_deploy' => false,
            'allocations_needed' => $free_allocations_needed,
            'environment' => $environment,
            'allocation' => [
                'default' => $allocations['SERVER_PORT']['id'],
                'additional' => $allocationIds,
            ],
        ];
    }

    private function normalizeLocationSettings(array $settings): array
    {
        if (isset($settings['location']) && !isset($settings['location_ids'])) {
            $settings['location_ids'] = [$settings['location']];
        }

        $locationIds = $settings['location_ids'] ?? [];

        if (is_string($locationIds)) {
            $locationIds = array_filter(array_map('intval', explode(',', $locationIds)));
        } elseif (is_numeric($locationIds)) {
            $locationIds = [(int) $locationIds];
        } elseif (!is_array($locationIds)) {
            $locationIds = [];
        } else {
            $locationIds = array_map('intval', $locationIds);
        }

        $settings['location_ids'] = array_values($locationIds);

        return $settings;
    }

    private function normalizeBoolean($value): bool
    {
        $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $normalized ?? false;
    }

    private function calculateAllocationLimit(array $settings): int
    {
        $requiredAllocations = 1;
        $rawPortArray = $settings['port_array'] ?? null;

        if (is_array($rawPortArray) && !empty($rawPortArray)) {
            $requiredAllocations = 0;
            foreach ($rawPortArray as $value) {
                $requiredAllocations += is_array($value) ? count($value) : 1;
            }
        } elseif (is_string($rawPortArray) && trim($rawPortArray) !== '') {
            $decoded = json_decode($rawPortArray, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !empty($decoded)) {
                $requiredAllocations = 0;
                foreach ($decoded as $value) {
                    $requiredAllocations += is_array($value) ? count($value) : 1;
                }
            }
        }

        $requiredAllocations = max(1, $requiredAllocations);
        $additionalAllocations = max(0, (int) ($settings['additional_allocations'] ?? 0));

        return $requiredAllocations + $additionalAllocations;
    }

    private function buildOverviewContext(Service $service): array
    {
        $metadata = $this->resolveServerMetadata($service);
        $panelUrl = $metadata['panelUrl'] ?? $this->config('host');
        [$serverIdentifier, $rawServerAttributes] = $this->resolveServerIdentifier($service, $metadata, true);

        if (!$serverIdentifier) {
            $usage = $this->prepareUsageMetrics([], null);

            return $this->buildOverviewFallbackPayload(
                $service,
                $metadata,
                $panelUrl,
                $usage,
                'Server identifier is missing. Please sync the service with its panel server.'
            );
        }

        try {
            $serverResponse = $this->requestClient('/servers/' . $serverIdentifier);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO overview failed to fetch client server details', [
                'service_id' => $service->id,
                'server_identifier' => $serverIdentifier,
                'error' => $e->getMessage(),
            ], true);

            $usage = $this->prepareUsageMetrics([], null);

            return $this->buildOverviewFallbackPayload(
                $service,
                $metadata,
                $panelUrl,
                $usage,
                'Unable to load server details right now. Please try again shortly.'
            );
        }

        $serverAttributes = $serverResponse['attributes'] ?? [];
        $relationships = $serverAttributes['relationships'] ?? [];
        if (!$relationships && isset($rawServerAttributes['relationships'])) {
            $relationships = $rawServerAttributes['relationships'];
        }

        $limits = $serverAttributes['limits'] ?? [];
        $featureLimits = $serverAttributes['feature_limits'] ?? [];

        $createdAt = $serverAttributes['created_at'] ?? ($rawServerAttributes['created_at'] ?? null);
        $createdAtHuman = $this->formatDateTime($createdAt);

        $node = $this->extractNodeDetails($relationships);
        $egg = $this->extractEggDetails($relationships);
        $allocations = $this->extractAllocations($relationships, $serverAttributes['allocation'] ?? ($rawServerAttributes['allocation'] ?? null));

        $usageAttributes = null;
        $warnings = [];

        try {
            $usageResponse = $this->requestClient('/servers/' . $serverIdentifier . '/resources', 'get', [], [409]);
            
            if (isset($usageResponse['_ignored_error']) && $usageResponse['status_code'] === 409) {
                $appServer = $this->getServer($service->id, raw: true, forceRefresh: true);
                $status = $appServer['attributes']['status'] ?? null;

                if (!$status && !($appServer['attributes']['container']['installed'] ?? false)) {
                    $status = 'installing';
                }

                // 409 means panel is busy installing/transferring; keep UI calm with minimal fallback data.
                $usageAttributes = [
                    'current_state' => $status ?? 'installing',
                    'is_suspended' => (bool) ($appServer['attributes']['suspended'] ?? false),
                    'resources' => [],
                ];

                $this->logMessage('debug', 'PterodactylSSO 409 fallback used', [
                    'service_id' => $service->id,
                    'status' => $status,
                ]);
            } else {
                $usageAttributes = $usageResponse['attributes'] ?? null;
            }
        } catch (\Exception $e) {
            $warnings[] = 'Live resource usage is currently unavailable. ' . $e->getMessage();
            $this->logMessage('warning', 'PterodactylSSO overview resources lookup failed', [
                'service_id' => $service->id,
                'server_identifier' => $serverIdentifier,
                'error' => $e->getMessage(),
            ]);
        }

        $usage = $this->prepareUsageMetrics($limits, $usageAttributes);
        $statusMeta = $this->buildStatusMeta($usage);

        if ($this->shouldLogVerbose()) {
            $this->logMessage('debug', 'PterodactylSSO processing allocations for display', [
                'service_id' => $service->id,
                'primary_allocation' => $allocations['primary'] ?? null,
                'additional_count' => count($allocations['additional'] ?? []),
            ]);
        }
        
        $primaryAllocationDisplay = $this->formatAllocationDisplay($allocations['primary'] ?? null);
        $additionalAllocationsFormatted = $this->formatAdditionalAllocations($allocations['additional'] ?? []);
        $uptimeLabel = $this->formatUptime($usage['uptime'] ?? null);
        $featureLimitsFormatted = $this->formatFeatureLimits($featureLimits);
        $usageBars = $this->buildUsageBars($usage);
        $networkStats = $this->buildNetworkStats($usage);
        $panelServerUrl = $this->buildPanelServerUrl($panelUrl, $metadata['serverIdentifier'] ?? null);
        $consoleLinks = $this->buildConsoleLinks($panelServerUrl);

        return [
            'error' => null,
            'warnings' => $warnings,
            'panelUrl' => $panelUrl,
            'metadata' => $metadata,
            'statusMeta' => $statusMeta,
            'server' => [
                'id' => $serverAttributes['id'] ?? ($rawServerAttributes['id'] ?? null),
                'name' => $metadata['serverName'] ?? $serverAttributes['name'] ?? ($service->product?->name . ' #' . $service->id),
                'identifier' => $metadata['serverIdentifier'] ?? $serverIdentifier,
                'uuid' => $serverAttributes['uuid'] ?? ($rawServerAttributes['uuid'] ?? null),
                'description' => $serverAttributes['description'] ?? ($rawServerAttributes['description'] ?? null),
                'created_at' => $createdAt,
                'created_at_human' => $createdAtHuman,
                'status' => $usage['state'] ?? null,
                'is_suspended' => $usage['is_suspended'] ?? false,
                'product' => $service->product?->name,
                'service_id' => $service->id,
                'uptime_label' => $uptimeLabel,
            ],
            'node' => $node,
            'egg' => $egg,
            'allocations' => $allocations,
            'primaryAllocationDisplay' => $primaryAllocationDisplay,
            'additionalAllocationsDisplay' => $additionalAllocationsFormatted,
            'limits' => $this->formatLimitSummaries($limits),
            'featureLimits' => $featureLimits,
            'featureLimitsFormatted' => $featureLimitsFormatted,
            'usage' => $usage,
            'usageBars' => $usageBars,
            'networkStats' => $networkStats,
            'consoleLinks' => $consoleLinks,
            'generated_at' => now()->toDayDateTimeString(),
            'panelServerUrl' => $panelServerUrl,
            'refreshInterval' => $this->getOverviewRefreshInterval(),
        ];
    }

    private function buildOverviewFallbackPayload(Service $service, array $metadata, ?string $panelUrl, array $usage, string $errorMessage): array
    {
        $statusMeta = $this->buildStatusMeta($usage);
        $panelServerUrl = $this->buildPanelServerUrl($panelUrl, $metadata['serverIdentifier'] ?? null);

        return [
            'error' => $errorMessage,
            'warnings' => [],
            'panelUrl' => $panelUrl,
            'metadata' => $metadata,
            'statusMeta' => $statusMeta,
            'server' => [
                'id' => null,
                'name' => $metadata['serverName'] ?? ($service->product?->name . ' #' . $service->id),
                'identifier' => $metadata['serverIdentifier'] ?? null,
                'uuid' => null,
                'description' => null,
                'created_at' => null,
                'created_at_human' => null,
                'status' => $usage['state'] ?? null,
                'is_suspended' => $usage['is_suspended'] ?? false,
                'product' => $service->product?->name,
                'service_id' => $service->id,
                'uptime_label' => null,
            ],
            'node' => null,
            'egg' => null,
            'allocations' => [
                'primary' => null,
                'additional' => [],
            ],
            'primaryAllocationDisplay' => null,
            'additionalAllocationsDisplay' => [],
            'limits' => $this->formatLimitSummaries([]),
            'featureLimits' => [],
            'featureLimitsFormatted' => $this->formatFeatureLimits([]),
            'usage' => $usage,
            'usageBars' => $this->buildUsageBars($usage),
            'networkStats' => $this->buildNetworkStats($usage),
            'consoleLinks' => $this->buildConsoleLinks($panelServerUrl),
            'generated_at' => now()->toDayDateTimeString(),
            'panelServerUrl' => $panelServerUrl,
            'refreshInterval' => $this->getOverviewRefreshInterval(),
        ];
    }

    private function resolveServerIdentifier(Service $service, array &$metadata, bool $fetchAttributes = false): array
    {
        $rawAttributes = null;

        $identifier = $metadata['serverIdentifier'] ?? null;
        if (!$identifier) {
            $identifier = $service->properties()->where('key', 'server_identifier')->value('value');
            if ($identifier) {
                $metadata['serverIdentifier'] = $identifier;
            }
        }

        $shouldFetch = $fetchAttributes || !$identifier || empty($metadata['serverName']);

        if ($shouldFetch) {
            try {
                $rawServer = $this->getServer($service->id, raw: true, forceRefresh: $fetchAttributes);
                $rawAttributes = $rawServer['attributes'] ?? [];

                if (!$identifier && isset($rawAttributes['identifier'])) {
                    $identifier = $rawAttributes['identifier'];
                    $metadata['serverIdentifier'] = $identifier;
                }

                if (empty($metadata['serverName']) && isset($rawAttributes['name'])) {
                    $metadata['serverName'] = $rawAttributes['name'];
                }

                if ($identifier) {
                    $service->properties()->updateOrCreate([
                        'key' => 'server_identifier',
                    ], [
                        'name' => 'Pterodactyl Server Identifier',
                        'value' => $identifier,
                    ]);
                }
            } catch (\Exception $e) {
                $this->logMessage('warning', 'PterodactylSSO failed to resolve server identifier', [
                    'service_id' => $service->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [$identifier, $rawAttributes];
    }

    private function parsePlaceholderTemplate(string $template, Service $service, ?string $productName = null): string
    {
        $user = $service->user;
        $product = $productName ?? $service->product?->name ?? 'Unknown Product';
        
        $placeholders = [
            '{id}' => $service->id,
            '{service_id}' => $service->id,
            '{user_id}' => $user?->id ?? '0',
            '{username}' => $user?->name ?? 'Unknown',
            '{email}' => $user?->email ?? '',
            '{firstname}' => $user?->first_name ?? '',
            '{lastname}' => $user?->last_name ?? '',
            '{product_name}' => $product,
            '{date}' => now()->format('Y-m-d'),
            '{time}' => now()->format('H:i:s'),
            '{random_id}' => Str::random(6),
        ];

        return str_replace(array_keys($placeholders), array_values($placeholders), $template);
    }

    private function formatDateTime(?string $timestamp): ?string
    {
        if (!$timestamp) {
            return null;
        }

        try {
            return Carbon::parse($timestamp)->toDayDateTimeString();
        } catch (\Exception $e) {
            return $timestamp;
        }
    }

    private function extractNodeDetails(array $relationships): ?array
    {
        if (!isset($relationships['node']['attributes'])) {
            return null;
        }

        $nodeAttrs = $relationships['node']['attributes'];

        return [
            'id' => $nodeAttrs['id'] ?? null,
            'name' => $nodeAttrs['name'] ?? null,
            'fqdn' => $nodeAttrs['fqdn'] ?? null,
            'location' => $nodeAttrs['location_id'] ?? null,
        ];
    }

    private function extractEggDetails(array $relationships): ?array
    {
        if (!isset($relationships['egg']['attributes'])) {
            return null;
        }

        $eggAttrs = $relationships['egg']['attributes'];

        return [
            'id' => $eggAttrs['id'] ?? null,
            'name' => $eggAttrs['name'] ?? null,
            'nest' => $eggAttrs['nest'] ?? null,
            'author' => $eggAttrs['author'] ?? null,
        ];
    }

    private function extractAllocations(array $relationships, $primaryAllocationId): array
    {
        $allocations = [
            'primary' => null,
            'additional' => [],
        ];

        foreach ($relationships['allocations']['data'] ?? [] as $allocation) {
            $attributes = $allocation['attributes'] ?? [];

            $rawAlias = $attributes['ip_alias'] ?? $attributes['alias'] ?? null;
            $normalizedAlias = null;
            if ($rawAlias !== null && is_string($rawAlias)) {
                $trimmed = trim($rawAlias);
                $normalizedAlias = ($trimmed !== '') ? $trimmed : null;
            }
            
            $item = [
                'id' => $attributes['id'] ?? null,
                'ip' => $attributes['ip'] ?? null,
                'alias' => $normalizedAlias,
                'port' => $attributes['port'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'is_primary' => ($attributes['id'] ?? null) === $primaryAllocationId,
            ];

            if ($item['is_primary']) {
                $allocations['primary'] = $item;
            } else {
                $allocations['additional'][] = $item;
            }
        }

        return $allocations;
    }

    private function buildStatusMeta(array $usage): array
    {
        $state = $usage['state'] ?? null;

        return [
            'state' => $state,
            'label' => $this->formatStatusLabel($state),
            'classes' => $this->statusBadgeClasses($state),
            'is_suspended' => (bool) ($usage['is_suspended'] ?? false),
        ];
    }

    private function formatAllocationDisplay(?array $allocation): ?array
    {
        if (!$allocation) {
            return null;
        }

        $alias = $allocation['alias'] ?? null;
        $ip = $allocation['ip'] ?? null;
        $port = $allocation['port'] ?? null;

        if ($alias !== null && is_string($alias)) {
            $alias = trim($alias);
            $alias = ($alias !== '') ? $alias : null;
        }

        $host = $alias ?? $ip;

        if ($this->shouldLogVerbose() && $allocation) {
            $this->logMessage('debug', 'PterodactylSSO formatting allocation display', [
                'allocation_id' => $allocation['id'] ?? 'unknown',
                'has_alias' => $alias !== null,
                'alias_value' => $alias,
                'ip_value' => $ip,
                'using' => $alias ? 'alias' : 'ip',
                'port' => $port,
            ]);
        }

        if (!$host || !$port) {
            return null;
        }

        return [
            'host' => $host,
            'port' => $port,
            'display' => $host . ':' . $port,
        ];
    }

    private function formatAdditionalAllocations(array $allocations): array
    {
        $formatted = [];

        foreach ($allocations as $allocation) {
            $item = $this->formatAllocationDisplay($allocation);
            if ($item) {
                $formatted[] = $item;
            }
        }

        return $formatted;
    }

    private function formatUptime(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        return sprintf('%02dh %02dm %02ds', $hours, $minutes, $remainingSeconds);
    }

    private function formatFeatureLimits(?array $featureLimits): array
    {
        $featureLimits = $featureLimits ?? [];

        $formatted = [
            'Databases' => $featureLimits['databases'] ?? 0,
            'Allocations' => $featureLimits['allocations'] ?? 0,
            'Backups' => $featureLimits['backups'] ?? 0,
        ];

        if (isset($featureLimits['splits']) && $featureLimits['splits'] > 0) {
            $formatted['Splits'] = $featureLimits['splits'];
        }

        return $formatted;
    }

    private function buildUsageBars(array $usage): array
    {
        return [
            'cpu' => [
                'percentage' => $this->sanitizePercentage($usage['cpu']['percent'] ?? null),
                'usage_label' => $usage['cpu']['display'] ?? '—',
                'limit_label' => $usage['cpu']['limit_label'] ?? 'Unknown',
                'bar_class' => 'bg-primary',
                'limit_value' => $usage['cpu']['limit'] ?? null,
            ],
            'memory' => [
                'percentage' => $this->sanitizePercentage($usage['memory']['percent'] ?? null),
                'usage_label' => $usage['memory']['used_label'] ?? '—',
                'limit_label' => $usage['memory']['limit_label'] ?? 'Unknown',
                'bar_class' => 'bg-secondary',
                'limit_bytes' => isset($usage['memory']['limit_mb']) && $usage['memory']['limit_mb'] > 0
                    ? $usage['memory']['limit_mb'] * 1024 * 1024
                    : null,
            ],
            'disk' => [
                'percentage' => $this->sanitizePercentage($usage['disk']['percent'] ?? null),
                'usage_label' => $usage['disk']['used_label'] ?? '—',
                'limit_label' => $usage['disk']['limit_label'] ?? 'Unknown',
                'bar_class' => 'bg-accent',
                'limit_bytes' => isset($usage['disk']['limit_mb']) && $usage['disk']['limit_mb'] > 0
                    ? $usage['disk']['limit_mb'] * 1024 * 1024
                    : null,
            ],
        ];
    }

    private function buildNetworkStats(array $usage): array
    {
        return [
            'rx_label' => $usage['network']['rx_label'] ?? '—',
            'tx_label' => $usage['network']['tx_label'] ?? '—',
            'retrieved_at' => $usage['retrieved_at'] ?? null,
        ];
    }

    private function buildPanelServerUrl(?string $panelUrl, ?string $identifier): ?string
    {
        if (!$panelUrl || !$identifier) {
            return null;
        }

        return rtrim((string) $panelUrl, '/') . '/server/' . $identifier;
    }

    private function buildConsoleLinks(?string $panelServerUrl): array
    {
        return [
            'panel' => $panelServerUrl,
            'auto_login' => '?tab=auto_login',
        ];
    }

    private function formatStatusLabel(?string $state): string
    {
        if (!$state) {
            return 'Unknown';
        }

        return ucfirst(str_replace('_', ' ', $state));
    }

    private function statusBadgeClasses(?string $state): string
    {
        return match ($state) {
            'running' => 'bg-success/15 text-success border-success/20',
            'starting' => 'bg-primary/15 text-primary border-primary/20',
            'stopping', 'offline' => 'bg-danger/15 text-danger border-danger/20',
            default => 'bg-muted/15 text-muted border-muted/30',
        };
    }

    private function sanitizePercentage($value): float
    {
        if ($value === null) {
            return 0.0;
        }

        return max(0.0, min(100.0, (float) $value));
    }

    public function sendPowerSignal(Service $service, $settings, $properties, string $signal): array
    {
        $signal = strtolower(trim($signal));
        $allowed = ['start', 'stop', 'restart', 'kill'];
        if (!in_array($signal, $allowed, true)) {
            throw new \InvalidArgumentException('Invalid power signal.');
        }

        $metadata = $this->resolveServerMetadata($service);
        [$serverIdentifier] = $this->resolveServerIdentifier($service, $metadata, true);

        if (!$serverIdentifier) {
            throw new \Exception('Server identifier could not be resolved.');
        }

        $this->requestClient('/servers/' . $serverIdentifier . '/power', 'post', [
            'signal' => $signal,
        ]);

        $this->logMessage('info', 'PterodactylSSO power signal dispatched', [
            'service_id' => $service->id,
            'server_identifier' => $serverIdentifier,
            'signal' => $signal,
        ]);

        return [
            'message' => ucfirst($signal) . ' signal sent.',
        ];
    }

    public function getLiveMetrics(Service $service, $settings, $properties): array
    {
        $metadata = $this->resolveServerMetadata($service);
        [$serverIdentifier, $rawAttributes] = $this->resolveServerIdentifier($service, $metadata, true);

        if (!$serverIdentifier) {
            throw new \Exception('Server identifier could not be resolved.');
        }

        if (!$rawAttributes) {
            try {
                $clientServer = $this->requestClient('/servers/' . $serverIdentifier);
                $rawAttributes = $clientServer['attributes'] ?? [];
            } catch (\Exception $e) {
            }
        }

        $response = $this->requestClient('/servers/' . $serverIdentifier . '/resources');
        $resourceAttributes = $response['attributes'] ?? [];
        $limits = $rawAttributes['limits'] ?? [];

        $usage = $this->prepareUsageMetrics($limits, $resourceAttributes);
        $statusMeta = $this->buildStatusMeta($usage);

        return [
            'status' => $statusMeta,
            'usage' => [
                'cpu' => [
                    'percent' => $usage['cpu']['percent'],
                    'display' => $usage['cpu']['display'],
                    'limit_label' => $usage['cpu']['limit_label'] ?? $this->formatCpuLimit($usage['cpu']['limit'] ?? null),
                ],
                'memory' => [
                    'percent' => $usage['memory']['percent'],
                    'used_label' => $usage['memory']['used_label'],
                    'used_bytes' => $usage['memory']['used_bytes'],
                    'limit_label' => $usage['memory']['limit_label'],
                ],
                'disk' => [
                    'percent' => $usage['disk']['percent'],
                    'used_label' => $usage['disk']['used_label'],
                    'used_bytes' => $usage['disk']['used_bytes'],
                    'limit_label' => $usage['disk']['limit_label'],
                ],
            ],
            'network' => [
                'rx_label' => $usage['network']['rx_label'],
                'tx_label' => $usage['network']['tx_label'],
            ],
            'uptime' => [
                'seconds' => $usage['uptime'],
                'label' => $this->formatUptime($usage['uptime'] ?? null),
            ],
        ];
    }

    private function getOverviewRefreshInterval(): int
    {
        $value = (int) ($this->config('overview_refresh_seconds') ?? 30);
        if ($value < 5) {
            return 5;
        }

        return min($value, 600);
    }

    private function prepareUsageMetrics(array $limits, ?array $usageAttributes): array
    {
        $resources = $usageAttributes['resources'] ?? [];

        $memoryLimitMb = isset($limits['memory']) ? (int) $limits['memory'] : null;
        $diskLimitMb = isset($limits['disk']) ? (int) $limits['disk'] : null;

        $memoryLimitBytes = ($memoryLimitMb && $memoryLimitMb > 0) ? $memoryLimitMb * 1024 * 1024 : null;
        $diskLimitBytes = ($diskLimitMb && $diskLimitMb > 0) ? $diskLimitMb * 1024 * 1024 : null;

        $memoryUsedBytes = isset($resources['memory_bytes']) ? (int) $resources['memory_bytes'] : null;
        $diskUsedBytes = isset($resources['disk_bytes']) ? (int) $resources['disk_bytes'] : null;

        $memoryPercent = ($memoryLimitBytes && $memoryLimitBytes > 0 && $memoryUsedBytes !== null)
            ? min(100, round(($memoryUsedBytes / $memoryLimitBytes) * 100, 2))
            : null;

        $diskPercent = ($diskLimitBytes && $diskLimitBytes > 0 && $diskUsedBytes !== null)
            ? min(100, round(($diskUsedBytes / $diskLimitBytes) * 100, 2))
            : null;

        $cpuUsage = isset($resources['cpu_absolute']) ? round((float) $resources['cpu_absolute'], 2) : null;
        $cpuLimit = isset($limits['cpu']) ? (int) $limits['cpu'] : null;

        $retrievedAt = $usageAttributes ? now()->toDayDateTimeString() : null;

        $uptimeMillis = isset($resources['uptime']) ? (int) $resources['uptime'] : null;
        $uptimeSeconds = $uptimeMillis !== null ? (int) floor($uptimeMillis / 1000) : null;

        return [
            'state' => $usageAttributes['current_state'] ?? null,
            'is_suspended' => (bool) ($usageAttributes['is_suspended'] ?? false),
            'retrieved_at' => $retrievedAt,
            'cpu' => [
                'usage' => $cpuUsage,
                'limit' => $cpuLimit,
                'display' => $cpuUsage !== null ? $cpuUsage . '%' : null,
                'limit_label' => $this->formatCpuLimit($cpuLimit),
                'percent' => $cpuUsage !== null ? min(100, max(0, $cpuUsage)) : null,
            ],
            'memory' => [
                'used_bytes' => $memoryUsedBytes,
                'used_label' => $this->formatBytes($memoryUsedBytes),
                'limit_mb' => $memoryLimitMb,
                'limit_label' => $this->formatCapacityLimit($memoryLimitMb),
                'percent' => $memoryPercent,
            ],
            'disk' => [
                'used_bytes' => $diskUsedBytes,
                'used_label' => $this->formatBytes($diskUsedBytes),
                'limit_mb' => $diskLimitMb,
                'limit_label' => $this->formatCapacityLimit($diskLimitMb),
                'percent' => $diskPercent,
            ],
            'network' => [
                'rx_bytes' => isset($resources['network_rx_bytes']) ? (int) $resources['network_rx_bytes'] : null,
                'tx_bytes' => isset($resources['network_tx_bytes']) ? (int) $resources['network_tx_bytes'] : null,
                'rx_label' => $this->formatBytes(isset($resources['network_rx_bytes']) ? (int) $resources['network_rx_bytes'] : null),
                'tx_label' => $this->formatBytes(isset($resources['network_tx_bytes']) ? (int) $resources['network_tx_bytes'] : null),
            ],
            'uptime' => $uptimeSeconds,
        ];
    }

    private function formatLimitSummaries(array $limits): array
    {
        return [
            'memory' => [
                'raw' => $limits['memory'] ?? null,
                'label' => $this->formatCapacityLimit($limits['memory'] ?? null),
            ],
            'swap' => [
                'raw' => $limits['swap'] ?? null,
                'label' => $this->formatSwapLimit($limits['swap'] ?? null),
            ],
            'disk' => [
                'raw' => $limits['disk'] ?? null,
                'label' => $this->formatCapacityLimit($limits['disk'] ?? null),
            ],
            'io' => [
                'raw' => $limits['io'] ?? null,
                'label' => isset($limits['io']) ? (string) $limits['io'] : 'Default',
            ],
            'cpu' => [
                'raw' => $limits['cpu'] ?? null,
                'label' => $this->formatCpuLimit($limits['cpu'] ?? null),
            ],
        ];
    }

    private function formatCapacityLimit(?int $megabytes): string
    {
        if ($megabytes === null) {
            return 'Unknown';
        }

        if ($megabytes <= 0) {
            return 'Unlimited';
        }

        return $this->formatBytes($megabytes * 1024 * 1024);
    }

    private function formatSwapLimit(?int $swap): string
    {
        if ($swap === null) {
            return 'Unknown';
        }

        if ($swap === -1) {
            return 'Unlimited';
        }

        if ($swap === 0) {
            return 'Disabled';
        }

        return $this->formatBytes($swap * 1024 * 1024);
    }

    private function formatCpuLimit(?int $cpu): string
    {
        if ($cpu === null) {
            return 'Unknown';
        }

        if ($cpu <= 0) {
            return 'Unlimited';
        }

        return $cpu . '%';
    }

    private function formatBytes(?int $bytes, int $precision = 2): string
    {
        if ($bytes === null) {
            return '—';
        }

        if ($bytes === 0) {
            return '0 B';
        }

        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
        $power = (int) floor(log($bytes, 1024));
        $power = max(0, min($power, count($units) - 1));
        $value = $bytes / (1024 ** $power);

        return round($value, $precision) . ' ' . $units[$power];
    }

    public function getOverviewView(Service $service, $settings, $properties, $view): string
    {
        $context = $this->buildOverviewContext($service);

        return $this->renderView('overview.index', $context);
    }



    public function suspendServer(Service $service, $settings, $properties)
    {
        $server = $this->getServer($service->id, forceRefresh: true);

        $this->request('/api/application/servers/' . $server . '/suspend', 'post');

        return true;
    }

    public function unsuspendServer(Service $service, $settings, $properties)
    {
        $server = $this->getServer($service->id, forceRefresh: true);

        $this->request('/api/application/servers/' . $server . '/unsuspend', 'post');

        return true;
    }

    public function terminateServer(Service $service, $settings, $properties)
    {
        $server = $this->getServer($service->id, failIfNotFound: false, forceRefresh: true);

        if (!$server) {
            Cache::forget('pterodactyl_server_id_' . $service->id);

            return true;
        }

        $this->request('/api/application/servers/' . $server, 'delete');
        Cache::forget('pterodactyl_server_id_' . $service->id);

        return true;
    }

    /**
     * Upgrade server resources
     *
     * @param Service $service The service instance
     * @param array $settings Server settings from the product configuration
     * @param array $properties Additional properties from the service
     * @return bool True on success
     * @throws \Exception When upgrade fails
     */
    public function upgradeServer(Service $service, $settings, $properties)
    {
        $this->logMessage('info', 'PterodactylSSO upgrading server', [
            'service_id' => $service->id,
            'settings_keys' => array_keys($settings),
            'properties_keys' => array_keys($properties),
        ]);

        try {
            $server = $this->getServer($service->id, raw: true, forceRefresh: true);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to get server for upgrade', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to retrieve server information: ' . $e->getMessage());
        }

        $settings = array_merge($settings, $properties);

        $cpuPinning = null;
        if (isset($settings['cpu_pinning']) && $settings['cpu_pinning'] !== '') {
            if (!preg_match('/^[0-9]+(?:-[0-9]+)?(?:,[0-9]+(?:-[0-9]+)?)*$/', $settings['cpu_pinning'])) {
                $this->logMessage('error', 'PterodactylSSO invalid CPU pinning format in upgrade', [
                    'service_id' => $service->id,
                    'cpu_pinning' => $settings['cpu_pinning'],
                ]);
                throw new \Exception('Invalid CPU pinning format. Use format like "0,2-4,5,6"');
            }
            $cpuPinning = $settings['cpu_pinning'];
        }

        $updateServerData = [
            'allocation' => $server['attributes']['allocation'],
            'memory' => (int) $settings['memory'],
            'swap' => (int) $settings['swap'],
            'disk' => (int) $settings['disk'],
            'io' => (int) $settings['io'],
            'cpu' => (int) $settings['cpu'],
            'threads' => $cpuPinning,
            'feature_limits' => [
                'databases' => (int) $settings['databases'],
                'allocations' => $this->calculateAllocationLimit($settings),
                'backups' => (int) $settings['backups'],
                'splits' => isset($settings['splits']) ? (int) $settings['splits'] : 0,
            ],
        ];

        try {
            $this->logMessage('info', 'PterodactylSSO updating server resources', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'],
            ]);
            
            $this->request('/api/application/servers/' . $server['attributes']['id'] . '/build', 'patch', $updateServerData);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to update server resources', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'],
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to update server resources: ' . $e->getMessage());
        }

        try {
            $eggData = $this->request('/api/application/nests/' . $settings['nest_id'] . '/eggs/' . $settings['egg_id'], data: ['include' => 'variables']);

            if (!isset($eggData['attributes'])) {
                throw new \Exception('Could not fetch egg data');
            }
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to fetch egg data for upgrade', [
                'service_id' => $service->id,
                'nest_id' => $settings['nest_id'],
                'egg_id' => $settings['egg_id'],
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to fetch egg data: ' . $e->getMessage());
        }

        $environment = [];

        foreach ($eggData['attributes']['relationships']['variables']['data'] as $variable) {
            if (isset($server['attributes']['container']['environment'][$variable['attributes']['env_variable']])) {
                $environment[$variable['attributes']['env_variable']] = $server['attributes']['container']['environment'][$variable['attributes']['env_variable']];
            } else {
                $environment[$variable['attributes']['env_variable']] = $settings[$variable['attributes']['env_variable']] ?? $variable['attributes']['default_value'];
            }
        }

        $updateServerData = [
            'environment' => $environment,
            'skip_scripts' => $this->normalizeBoolean($settings['skip_scripts'] ?? false),
            'oom_disabled' => !$this->normalizeBoolean($settings['oom_killer'] ?? false),
            'egg' => $settings['egg_id'],
            'image' => $server['attributes']['container']['image'] ?? $eggData['attributes']['docker_image'],
            'startup' => $server['attributes']['container']['startup_command'] ?? $settings['startup'] ?? $eggData['attributes']['startup'],
        ];

        try {
            $this->logMessage('info', 'PterodactylSSO updating server startup configuration', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'],
            ]);
            
            $this->request('/api/application/servers/' . $server['attributes']['id'] . '/startup', 'patch', $updateServerData);
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO failed to update server startup configuration', [
                'service_id' => $service->id,
                'server_id' => $server['attributes']['id'],
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('Failed to update server startup configuration: ' . $e->getMessage());
        }

        $this->logMessage('info', 'PterodactylSSO server upgrade completed successfully', [
            'service_id' => $service->id,
            'server_id' => $server['attributes']['id'],
        ]);

        return true;
    }
    /**
     * Sync server status and details
     *
     * @param Service $service The service instance
     * @param array $settings Server settings from the product configuration
     * @param array $properties Additional properties from the service
     * @return bool True on success
     */
    public function sync(Service $service, $settings, $properties)
    {
        $this->logMessage('info', 'PterodactylSSO syncing server', [
            'service_id' => $service->id,
        ]);

        try {
            $metadata = $this->resolveServerMetadata($service);
            [$serverIdentifier, $serverAttributes] = $this->resolveServerIdentifier($service, $metadata, true);

            if (!$serverIdentifier) {
                $this->logMessage('warning', 'PterodactylSSO sync failed: server identifier not found', [
                    'service_id' => $service->id,
                ]);
                return false;
            }

            if (!$serverAttributes) {
                $server = $this->getServer($service->id, raw: true, forceRefresh: true);
                $serverAttributes = $server['attributes'] ?? [];
            }

            if (empty($serverAttributes)) {
                 $this->logMessage('error', 'PterodactylSSO sync failed: could not retrieve server attributes', [
                    'service_id' => $service->id,
                    'identifier' => $serverIdentifier,
                ]);
                return false;
            }

            $changes = [];

            if (isset($serverAttributes['identifier']) && $serverAttributes['identifier'] !== $serverIdentifier) {
                $service->properties()->updateOrCreate(
                    ['key' => 'server_identifier'],
                    ['name' => 'Pterodactyl Server Identifier', 'value' => $serverAttributes['identifier']]
                );
                $changes['identifier'] = $serverAttributes['identifier'];
            }

            if (isset($serverAttributes['name'])) {
            }

            $userIdProp = $service->properties()->where('key', 'user_id')->first();
            if (!$userIdProp && isset($serverAttributes['user'])) {
                 $service->properties()->create([
                    'key' => 'user_id',
                    'name' => 'Pterodactyl User ID',
                    'value' => $serverAttributes['user'],
                ]);
                $changes['user_id'] = $serverAttributes['user'];
            }

            $this->logMessage('info', 'PterodactylSSO sync successful', [
                'service_id' => $service->id,
                'changes' => $changes,
            ]);

            return true;
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO sync failed with exception', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }


    /**
     * Get available actions for the service
     *
     * @param Service $service The service instance
     * @return array Array of available actions
     */
    public function getActions(Service $service): array
    {
        $server = null;
        $serverIdentifier = $service->properties()->where('key', 'server_identifier')->value('value');

        try {
            $server = $this->getServer($service->id, raw: true, forceRefresh: true);
            $serverIdentifier = $server['attributes']['identifier'] ?? $serverIdentifier;
        } catch (\Throwable $e) {
            $this->logMessage('warning', 'PterodactylSSO getActions fallback: server lookup failed', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ]);
        }

        $actions = [
            [
                'name' => 'overview',
                'type' => 'view',
                'label' => 'Overview',
                'function' => 'getOverviewView',
            ],
        ];

        $panelUrl = rtrim((string) $this->config('host'), '/');
        if ($panelUrl !== '') {
            $actions[] = [
                'name' => 'access_panel',
                'type' => 'button',
                'label' => 'Access Panel',
                'url' => $serverIdentifier
                    ? $panelUrl . '/server/' . $serverIdentifier
                    : $panelUrl,
            ];
        }

        $userIdProperty = $service->properties()->where('key', 'user_id')->first();

        if ($this->config('sso_secret') && $userIdProperty) {
            $actions[] = [
                'name' => 'auto_login',
                'type' => 'button',
                'label' => 'Auto Login to Panel',
                'function' => 'ssoLink',
            ];
        }

        $actions[] = [
            'name' => 'show_credentials',
            'type' => 'view',
            'label' => 'Show Credentials',
            'function' => 'getCredentialsView',
        ];

        if ($service->properties()->where('key', 'current_password')->exists()) {
            $actions[] = [
                'name' => 'reveal_password',
                'type' => 'view',
                'label' => 'Reveal Password',
                'function' => 'getRevealPasswordView',
            ];
        }

        $actions[] = [
            'name' => 'generate_password',
            'type' => 'view',
            'label' => 'Generate New Password',
            'function' => 'getNewPasswordView',
        ];

        if ($this->isAdminContext()) {
            $actions[] = [
                'name' => 'edit_server_properties',
                'type' => 'view',
                'label' => 'Edit Server Properties',
                'function' => 'getEditServerPropertiesView',
            ];
        }

        return $actions;
    }

    /**
     * Generate SSO login link for the Pterodactyl panel
     *
     * @param Service $service The service instance
     * @return \Illuminate\Http\RedirectResponse|string Redirect response or fallback URL
     */
    public function ssoLink(Service $service)
    {
        $panelBaseUrl = trim((string) $this->config('host'));
        if ($panelBaseUrl === '') {
            return '/';
        }

        $panelBaseUrl = rtrim($panelBaseUrl, '/');
        $fallbackUrl = $panelBaseUrl;
        $serverIdentifier = $service->properties()->where('key', 'server_identifier')->value('value');
        if ($serverIdentifier) {
            $fallbackUrl = $panelBaseUrl . '/server/' . $serverIdentifier;
        }

        try {
            $userIdProperty = $service->properties()->where('key', 'user_id')->first();
            $secret = trim((string) $this->config('sso_secret'));

            if ($secret === '') {
                $this->logMessage('warning', 'PterodactylSSO: SSO secret not configured', [
                    'service_id' => $service->id,
                ]);

                return $fallbackUrl;
            }

            if (!$userIdProperty || !$userIdProperty->value) {
                $this->logMessage('warning', 'PterodactylSSO: User ID not found for SSO', [
                    'service_id' => $service->id,
                ]);

                return $fallbackUrl;
            }
        } catch (\Throwable $e) {
            $this->logMessage('error', 'PterodactylSSO: Initial SSO validation failed', [
                'service_id' => $service->id,
                'message' => $e->getMessage(),
            ]);

            return $fallbackUrl;
        }

        try {
            $endpoint = trim((string) $this->config('sso_endpoint'));
            if ($endpoint === '') {
                $endpoint = '/sso-wemx';
            }
            $endpoint = '/' . ltrim($endpoint, '/');
            $ssoUrl = $panelBaseUrl . $endpoint;

            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->retry(1, 200)
                ->get($ssoUrl, [
                    'sso_secret' => $secret,
                    'user_id' => $userIdProperty->value,
                ]);

            if (!$response->successful()) {
                $responseMessage = null;
                if (str_contains((string) $response->header('Content-Type'), 'application/json')) {
                    $responseMessage = data_get($response->json(), 'message');
                }

                $this->logMessage('warning', 'PterodactylSSO: SSO endpoint returned error response', [
                    'service_id' => $service->id,
                    'status' => $response->status(),
                    'message' => $responseMessage,
                ]);

                return $fallbackUrl;
            }

            $data = $response->json();
            if (!is_array($data)) {
                $this->logMessage('warning', 'PterodactylSSO: Invalid SSO response payload', [
                    'service_id' => $service->id,
                    'response_type' => gettype($data),
                ]);

                return $fallbackUrl;
            }

            if (!filter_var($data['success'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $this->logMessage('warning', 'PterodactylSSO: SSO endpoint reported failure', [
                    'service_id' => $service->id,
                    'response' => $data,
                ]);

                return $fallbackUrl;
            }

            $redirect = $this->resolveWemxRedirectUrl($data, $panelBaseUrl, $endpoint);

            if ($redirect && !$this->isSafeRedirect($redirect)) {
                $this->logMessage('warning', 'PterodactylSSO: Unsafe redirect blocked', [
                    'service_id' => $service->id,
                    'redirect' => $redirect,
                ]);
                $redirect = null;
            }

            if (!$redirect) {
                $this->logMessage('warning', 'PterodactylSSO: SSO response missing redirect', [
                    'service_id' => $service->id,
                    'response' => $data,
                ]);

                return $fallbackUrl;
            }
            $this->sendSecurityMail($service, 'sso', [
                'user_id' => $userIdProperty->value ?? null,
                'server_identifier' => $serverIdentifier,
            ]);

            return redirect()->away($redirect);
        } catch (ConnectionException $e) {
            $this->logMessage('warning', 'PterodactylSSO: SSO endpoint unreachable', [
                'service_id' => $service->id,
                'message' => $e->getMessage(),
            ]);

            return $fallbackUrl;
        } catch (\Throwable $e) {
            $this->logMessage('error', 'PterodactylSSO: SSO handling failed', [
                'service_id' => $service->id,
                'message' => $e->getMessage(),
            ]);

            return $fallbackUrl;
        }
    }

    private function resolveWemxRedirectUrl(array $payload, string $panelBaseUrl, string $endpoint): ?string
    {
        $redirect = $payload['redirect'] ?? $payload['redirect_url'] ?? null;
        if (!is_string($redirect) || trim($redirect) === '') {
            return null;
        }

        $redirect = trim($redirect);
        if (!preg_match('#^https?://#i', $redirect)) {
            return $panelBaseUrl . '/' . ltrim($redirect, '/');
        }

        $parsed = parse_url($redirect);
        if ($parsed === false) {
            return null;
        }

        $path = $parsed['path'] ?? '';
        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
        $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? '#' . $parsed['fragment'] : '';

        $panelHost = parse_url($panelBaseUrl, PHP_URL_HOST);
        $redirectHost = $parsed['host'] ?? null;
        $normalizedEndpoint = rtrim($endpoint, '/');
        $looksLikeWemxTokenRedirect = $path !== '' && str_starts_with($path, $normalizedEndpoint . '/');

        if ($panelHost && $redirectHost && strcasecmp($panelHost, $redirectHost) !== 0 && $looksLikeWemxTokenRedirect) {
            return $panelBaseUrl . $path . $query . $fragment;
        }

        return $redirect;
    }

    private function isSafeRedirect(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        if (preg_match('#^\s*(javascript:|data:|vbscript:)#i', $url)) {
            return false;
        }

        $panelHost = parse_url(trim((string) $this->config('host')), PHP_URL_HOST);
        if (!$panelHost) {
            return false;
        }

        $parsed = parse_url($url);
        if ($parsed === false) {
            return false;
        }

        if (isset($parsed['scheme']) && !in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            return false;
        }

        if (!isset($parsed['host'])) {
            $path = $parsed['path'] ?? '';
            if (preg_match('#[<>"\']#', $path)) {
                return false;
            }

            return $path === '' || str_starts_with($path, '/');
        }

        return strcasecmp($parsed['host'], $panelHost) === 0;
    }

    /**
     * Get credentials view for the service
     *
     * @param Service $service
     * @param array $settings
     * @param array $properties
     * @param string $view
     * @return string
     */
    public function getCredentialsView(Service $service, $settings, $properties, $view): string
    {
        $this->purgeStoredPassword($service);

        $serviceProperties = $service->properties()->pluck('value', 'key')->toArray();
        $userEmail = $serviceProperties['user_email'] ?? $service->user->email;

        $metadata = $this->resolveServerMetadata($service);
        return $this->renderView('credentials', [
            'serverName' => $metadata['serverName'],
            'serverIdentifier' => $metadata['serverIdentifier'],
            'userEmail' => $userEmail,
            'panelUrl' => $metadata['panelUrl'],
            'revealAction' => null,
        ]);
    }

    /**
     * Get new password generation view
     *
     * @param Service $service
     * @param array $settings
     * @param array $properties
     * @param string $view
     * @return string
     */
    public function getRevealPasswordView(Service $service, $settings, $properties, $view): string
    {
        $metadata = $this->resolveServerMetadata($service);
        $userEmail = $service->properties()->where('key', 'user_email')->value('value') ?? $service->user->email;
        $password = $this->decryptStoredPassword($service);

        if (!$password) {
            return $this->renderView('password-reveal-missing', [
                'serverName' => $metadata['serverName'],
                'serverIdentifier' => $metadata['serverIdentifier'],
                'panelUrl' => $metadata['panelUrl'],
            ]);
        }

        $this->sendSecurityMail($service, 'reveal', [
            'password_preview' => $this->passwordPreview($password),
            'server_identifier' => $metadata['serverIdentifier'],
        ]);

        return $this->renderView('password-reveal', [
            'serverName' => $metadata['serverName'],
            'serverIdentifier' => $metadata['serverIdentifier'],
            'userEmail' => $userEmail,
            'panelUrl' => $metadata['panelUrl'],
            'password' => $password,
            'autoHideMilliseconds' => 15000,
        ]);
    }

    public function getNewPasswordView(Service $service, $settings, $properties, $view): string
    {
        $sessionResult = request()?->session()?->get('pterodactyl_password_result');

        if (is_array($sessionResult)) {
            if (($sessionResult['success'] ?? false) && !empty($sessionResult['password'])) {
                $metadata = $this->resolveServerMetadata($service);
                $userEmail = $service->properties()->where('key', 'user_email')->value('value') ?? $service->user->email;

                return $this->renderView('password-generated', [
                    'serverName' => $metadata['serverName'],
                    'serverIdentifier' => $metadata['serverIdentifier'],
                    'userEmail' => $userEmail,
                    'panelUrl' => $metadata['panelUrl'],
                    'password' => $sessionResult['password'],
                    'autoHideMilliseconds' => 20000,
                ]);
            }

            if (!($sessionResult['success'] ?? true)) {
                return $this->renderView('password-error', [
                    'heading' => 'Password Generation Failed',
                    'message' => $sessionResult['message'] ?? 'Failed to generate a new password.',
                ]);
            }
        }

        return $this->renderView('password-confirm', [
            'confirmUrl' => route('services.pterodactyl.password.generate', ['service' => $service]),
            'cancelUrl' => '?tab=show_credentials',
        ]);
    }

    public function generateNewPasswordAction(Service $service, $settings, $properties): array
    {
        try {
            $result = $this->generateNewPasswordInternal($service);

            return [
                'success' => true,
                'password' => $result['password'] ?? null,
                'message' => $result['message'] ?? 'Password updated successfully!',
            ];
        } catch (\Throwable $e) {
            $this->logMessage('error', 'PterodactylSSO password generation action failed', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ], true);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Internal method to generate a new password for the user
     *
     * @param Service $service
     * @return array
     * @throws \Exception
     */
    public function generateNewPasswordInternal(Service $service): array
    {
        try {
            $userIdProperty = $service->properties()->where('key', 'user_id')->first();
            $userEmailProperty = $service->properties()->where('key', 'user_email')->first();

            if (!$userIdProperty || !$userIdProperty->value) {
                throw new \Exception('User ID not found. Cannot generate new password.');
            }

            if ($this->isPaymenterAdmin($service)) {
                throw new \Exception('Password rotation is disabled for administrator accounts.');
            }

            $userEmail = $userEmailProperty?->value ?? $service->user->email;

            if (!$userEmail) {
                throw new \Exception('User email not found. Cannot generate new password.');
            }

            $currentUser = $this->request('/api/application/users/' . $userIdProperty->value, 'get');

            if ($this->isPterodactylAdmin($currentUser)) {
                throw new \Exception('Password rotation is disabled for administrator accounts.');
            }

            $newPassword = $this->generateSecurePassword();

            $updateData = [
                'email' => $userEmail,
                'username' => $currentUser['attributes']['username'],
                'first_name' => $currentUser['attributes']['first_name'],
                'last_name' => $currentUser['attributes']['last_name'],
                'password' => $newPassword,
            ];

            $this->logMessage('info', 'PterodactylSSO updating user password', [
                'service_id' => $service->id,
                'user_id' => $userIdProperty->value,
                'email' => $userEmail,
                'update_data' => array_merge($updateData, ['password' => '[REDACTED]']),
            ]);

            $this->request('/api/application/users/' . $userIdProperty->value, 'patch', $updateData);

            $this->purgeStoredPassword($service);

            $this->logMessage('info', 'PterodactylSSO password generated successfully', [
                'service_id' => $service->id,
                'user_id' => $userIdProperty->value,
            ]);

            $this->sendSecurityMail($service, 'generated', [
                'password_preview' => $this->passwordPreview($newPassword),
                'server_identifier' => $service->properties()->where('key', 'server_identifier')->value('value'),
            ]);

            $this->recordPasswordResetLog($service, $currentUser, [
                'password_preview' => $this->passwordPreview($newPassword),
                'pterodactyl_user_id' => $userIdProperty->value,
                'pterodactyl_email' => $userEmail,
            ]);

            return [
                'password' => $newPassword,
                'message' => 'Password updated successfully!'
            ];

        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO password generation failed', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw new \Exception('Failed to generate new password: ' . $e->getMessage());
        }
    }

    /**
     * Generate a secure password
     *
     * @return string
     */
    /**
     * Generate a secure random password
     *
     * @return string The generated password
     */
    private function generateSecurePassword(): string
    {
        $length = 16;

        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $numbers = '0123456789';
        $special = '!@#$%^&*';

        // Start with one of each class so support never has to explain "why no symbols?".
        $password = [
            $lowercase[random_int(0, strlen($lowercase) - 1)],
            $uppercase[random_int(0, strlen($uppercase) - 1)],
            $numbers[random_int(0, strlen($numbers) - 1)],
            $special[random_int(0, strlen($special) - 1)]
        ];

        $allChars = $lowercase . $uppercase . $numbers . $special;
        for ($i = 4; $i < $length; $i++) {
            $password[] = $allChars[random_int(0, strlen($allChars) - 1)];
        }

        shuffle($password);

        return implode('', $password);
    }

    /**
     * Check if the current request is from admin context
     *
     * @return bool
     */
    private function isAdminContext(): bool
    {
        $request = request();
        if (!$request) {
            return false;
        }

        $routeName = $request->route()?->getName() ?? '';
        if (str_starts_with($routeName, 'filament.admin.')) {
            return true;
        }

        $currentUrl = $request->url() ?? '';
        $referer = $request->header('referer', '');
        if (str_contains($currentUrl, '/admin/') || str_contains($referer, '/admin/')) {
            return true;
        }

        return $this->currentUserIsPaymenterAdmin();
    }

    private function isPaymenterAdmin(Service $service): bool
    {
        return $this->userHasAdminRole($service->user);
    }

    private function currentUserIsPaymenterAdmin(): bool
    {
        return $this->userHasAdminRole(auth()->user());
    }

    private function userHasAdminRole($user): bool
    {
        if (!$user) {
            return false;
        }

        try {
            if (!is_null($user->role_id ?? null)) {
                return true;
            }

            if (($user->role ?? null) !== null) {
                return true;
            }

            if (method_exists($user, 'hasPermission') && $user->hasPermission('*')) {
                return true;
            }
        } catch (\Throwable $e) {
            $this->logMessage('debug', 'PterodactylSSO admin detection lookup failed', [
                'message' => $e->getMessage(),
            ]);
        }

        return false;
    }

    private function isPterodactylAdmin(array $userData): bool
    {
        return (bool) data_get($userData, 'attributes.root_admin', false);
    }

    private function recordPasswordResetLog(Service $service, array $pterodactylUser, array $meta = []): void
    {
        try {
            $triggeredBy = auth()->user();
            $serverIdentifier = $service->properties()->where('key', 'server_identifier')->value('value');
            $pteroAttributes = $pterodactylUser['attributes'] ?? [];

            $context = [
                'event' => 'password_rotated',
                'service_id' => $service->id,
                'service_label' => trim(($service->product?->name ?? 'Service') . ' #' . $service->id),
                'product' => $service->product?->name,
                'user' => [
                    'id' => $service->user?->id,
                    'email' => $service->user?->email,
                ],
                'triggered_by' => [
                    'id' => $triggeredBy?->id,
                    'email' => $triggeredBy?->email,
                ],
                'pterodactyl' => [
                    'user_id' => $meta['pterodactyl_user_id'] ?? $pteroAttributes['id'] ?? null,
                    'email' => $meta['pterodactyl_email'] ?? $pteroAttributes['email'] ?? null,
                    'username' => $pteroAttributes['username'] ?? null,
                ],
                'server_identifier' => $serverIdentifier,
                'password_preview' => $meta['password_preview'] ?? null,
                'panel_url' => $this->config('host'),
                'ip_address' => request()?->ip(),
                'occurred_at' => now()->toIso8601String(),
            ];

            DebugLog::create([
                'type' => 'pterodactyl_sso_password',
                'context' => $context,
            ]);
        } catch (\Throwable $e) {
            $this->logMessage('warning', 'PterodactylSSO failed to write password log', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
            ], true);
        }
    }

    /**
     * Get edit server properties view for admin
     *
     * @param Service $service
     * @param array $settings
     * @param array $properties
     * @param string $view
     * @return string
     */
    public function getEditServerPropertiesView(Service $service, $settings, $properties, $view): string
    {
        $result = request()?->session()?->get('pterodactyl_edit_properties_result');
        if (is_array($result)) {
            if (($result['success'] ?? false) === true) {
                return $this->renderView('admin/update-success', [
                    'serverId' => $result['serverId'] ?? '',
                    'serverName' => $result['serverName'] ?? '',
                    'serverIdentifier' => $result['serverIdentifier'] ?? '',
                    'userId' => $result['userId'] ?? '',
                    'userEmail' => $result['userEmail'] ?? '',
                ]);
            }

            return $this->renderView('admin/update-error', [
                'title' => $result['title'] ?? 'Update Failed',
                'messages' => $result['messages'] ?? ['Unable to update server properties right now.'],
            ]);
        }

        $serviceProperties = $service->properties()->pluck('value', 'key')->toArray();

        return $this->renderView('admin/edit-properties', [
            'serviceId' => $service->id,
            'updateAction' => route('services.pterodactyl.admin.update-properties', ['service' => $service]),
            'serverId' => $serviceProperties['server_id'] ?? '',
            'serverName' => $serviceProperties['server_name'] ?? '',
            'serverIdentifier' => $serviceProperties['server_identifier'] ?? '',
            'userId' => $serviceProperties['user_id'] ?? '',
            'userEmail' => $serviceProperties['user_email'] ?? $service->user->email,
        ]);
    }

    public function updateServerPropertiesPayload(Service $service, $settings, $properties, array $payload): array
    {
        if (!$this->currentUserIsPaymenterAdmin()) {
            return [
                'success' => false,
                'title' => 'Unauthorized',
                'messages' => ['Only administrators can update server properties.'],
            ];
        }

        return $this->handleUpdateServerProperties($service, $payload);
    }

    /**
     * Handle updating server properties
     *
     * @param Service $service
     * @param array $payload
     * @return array
     */
    private function handleUpdateServerProperties(Service $service, array $payload): array
    {
        try {
            $serverId = trim($payload['server_id'] ?? '');
            $serverName = trim($payload['server_name'] ?? '');
            $serverIdentifier = trim($payload['server_identifier'] ?? '');
            $userId = trim($payload['user_id'] ?? '');
            $userEmail = trim($payload['user_email'] ?? '');

            $errors = [];
            if ($serverId === '') {
                $errors[] = 'Server ID is required';
            } elseif (!ctype_digit($serverId)) {
                $errors[] = 'Server ID must be a numeric value';
            }
            if ($serverName === '') {
                $errors[] = 'Server Name is required';
            } elseif (strlen($serverName) > 255) {
                $errors[] = 'Server Name must be less than 255 characters';
            }
            if ($serverIdentifier === '') {
                $errors[] = 'Server Identifier is required';
            } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $serverIdentifier)) {
                $errors[] = 'Server Identifier can only contain letters, numbers, underscores, and hyphens';
            }
            if ($userId === '') {
                $errors[] = 'User ID is required';
            } elseif (!ctype_digit($userId)) {
                $errors[] = 'User ID must be a numeric value';
            }
            if ($userEmail === '') {
                $errors[] = 'User Email is required';
            } elseif (!filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'User Email must be a valid address';
            }

            if ($errors) {
                return [
                    'success' => false,
                    'title' => 'Validation Error',
                    'messages' => $errors,
                ];
            }

            $propertiesToUpdate = [
                'server_id' => ['name' => 'Pterodactyl Server ID', 'value' => $serverId],
                'server_name' => ['name' => 'Server Name', 'value' => $serverName],
                'server_identifier' => ['name' => 'Pterodactyl Server Identifier', 'value' => $serverIdentifier],
                'user_id' => ['name' => 'Pterodactyl User ID', 'value' => $userId],
                'user_email' => ['name' => 'User Email', 'value' => $userEmail],
            ];

            foreach ($propertiesToUpdate as $key => $data) {
                $service->properties()->updateOrCreate([
                    'key' => $key,
                ], [
                    'name' => $data['name'],
                    'value' => $data['value'],
                ]);
            }

            $this->logMessage('info', 'PterodactylSSO v2 server properties updated', [
                'service_id' => $service->id,
                'updated_properties' => array_keys($propertiesToUpdate),
                'admin_action' => true,
                'version' => 'v2',
            ]);

            return [
                'success' => true,
                'serverId' => $serverId,
                'serverName' => $serverName,
                'serverIdentifier' => $serverIdentifier,
                'userId' => $userId,
                'userEmail' => $userEmail,
            ];
        } catch (\Exception $e) {
            $this->logMessage('error', 'PterodactylSSO v2 failed to update server properties', [
                'service_id' => $service->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'version' => 'v2',
            ]);

            return [
                'success' => false,
                'title' => 'Update Failed (v2)',
                'messages' => [$e->getMessage()],
            ];
        }
    }

    public function migrateOption(string $key, ?string $value)
    {
        return match ($key) {
            'egg' => ['key' => 'egg_id', 'value' => $value],
            'nest' => ['key' => 'nest_id', 'value' => $value],
            'allocation' => ['key' => 'additional_allocations', 'value' => $value],
            'location' => ['key' => 'location_ids', 'value' => json_encode([$value]), 'type' => 'array'],
            default => ['key' => $key, 'value' => $value]
        };
    }
}
