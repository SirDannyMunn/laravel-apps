<?php

namespace ElfSundae\Apps;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

class DynamicSessionManager
{
    /**
     * The container instance.
     *
     * @var \Illuminate\Contracts\Container\Container
     */
    protected $container;

    /**
     * Create a new dynamic session manager instance.
     *
     * @param  \Illuminate\Contracts\Container\Container  $container
     */
    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    /**
     * Set dynamic session domain based on current request host.
     * This allows multiple domains for the same tenant to share sessions.
     *
     * @return void
     */
    public function setDynamicSessionDomain(): void
    {
        $host = request()->getHost();

        // Get the tenant's configured domain from apps config
        $appId = Config::get('app.app');
        $appConfig = Config::get("apps.{$appId}");
        $configuredDomain = $appConfig['domain'] ?? null;

        Log::debug('Determining session domain', [
            'app_id' => $appId,
            'request_host' => $host,
            'configured_domain' => $configuredDomain,
        ]);

        // Check if app-specific session.domain is explicitly set in config
        $explicitSessionDomain = $appConfig['config']['session.domain']
            ?? Config::get("apps.config.{$appId}.session.domain");

        if ($explicitSessionDomain !== null) {
            // Explicit session.domain config exists, use it
            $sessionDomain = $explicitSessionDomain;

            Log::debug('Using explicit app-specific session domain', [
                'app_id' => $appId,
                'session_domain' => $sessionDomain,
            ]);
        } else {
            // Determine session domain based on the tenant's configured domain
            if ($configuredDomain) {
                // Extract base domain from the CONFIGURED domain, not the request host
                $extractedDomain = $this->extractBaseDomain($configuredDomain);

                // In local environment, always use null for session domain
                // even if the configured domain looks like a production domain
                if (config('app.env') === 'local') {
                    $sessionDomain = null;
                    Log::debug('Local environment: using null session domain', [
                        'configured_domain' => $configuredDomain,
                        'extracted_would_be' => $extractedDomain,
                        'env' => config('app.env'),
                    ]);
                } else {
                    $sessionDomain = $extractedDomain;
                    Log::debug('Extracted session domain from configured tenant domain', [
                        'configured_domain' => $configuredDomain,
                        'extracted_session_domain' => $sessionDomain,
                    ]);
                }
            } else {
                // Fallback: extract from request host
                $sessionDomain = $this->extractBaseDomain($host);

                Log::debug('Fallback: extracted session domain from request host', [
                    'host' => $host,
                    'session_domain' => $sessionDomain,
                ]);
            }
        }

        Config::set('session.domain', $sessionDomain);

        Log::debug('Final session domain set via DynamicSessionManager', [
            'host' => $host,
            'configured_domain' => $configuredDomain,
            'session_domain' => $sessionDomain,
        ]);
    }

    /**
     * Reset session domain to default.
     *
     * @return void
     */
    public function resetSessionDomain(): void
    {
        Config::set('session.domain', null);

        Log::debug('Session domain reset via DynamicSessionManager');
    }

    /**
     * Extract the base domain from a host for session sharing.
     *
     * Examples:
     * - notion-blog-test.usewebmania.com -> .usewebmania.com
     * - seo-blog.usewebmania.com -> .usewebmania.com
     * - notion-blog.local -> null
     *
     * @param  string  $host
     * @return string|null
     */
    protected function extractBaseDomain(string $host): ?string
    {
        // For localhost or IP addresses, use null (cookies won't work with wildcard)
        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        // Split the host into parts
        $parts = explode('.', $host);

        // If it's a .local domain (e.g., notion-blog.local), use null
        // Wildcard domains don't work for .local development domains
        if (end($parts) === 'local') {
            return null;
        }

        // For production domains, extract the base domain (last 2 parts)
        // e.g., notion-blog-test.usewebmania.com -> .usewebmania.com
        if (count($parts) >= 2) {
            $baseDomain = '.' . $parts[count($parts) - 2] . '.' . $parts[count($parts) - 1];
            return $baseDomain;
        }

        // Fallback to null for safety
        return null;
    }
}
