<?php

declare(strict_types=1);

namespace Byte8\Pulsar\Model;

use Byte8\Pulsar\Model\Collector\LogError\InputRejectionClassifier;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

class Config
{
    private const XML_PATH_ENABLED = 'byte8_pulsar/general/enabled';
    private const XML_PATH_API_KEY = 'byte8_pulsar/general/api_key';
    private const XML_PATH_CRON_ENABLED = 'byte8_pulsar/checks/cron_enabled';
    private const XML_PATH_INDEXER_ENABLED = 'byte8_pulsar/checks/indexer_enabled';
    private const XML_PATH_CACHE_ENABLED = 'byte8_pulsar/checks/cache_enabled';
    private const XML_PATH_DATABASE_ENABLED = 'byte8_pulsar/checks/database_enabled';
    private const XML_PATH_SYSTEM_ENABLED = 'byte8_pulsar/checks/system_enabled';
    private const XML_PATH_SEARCH_ENABLED = 'byte8_pulsar/checks/search_enabled';
    private const XML_PATH_QUEUE_ENABLED = 'byte8_pulsar/checks/queue_enabled';
    private const XML_PATH_DEPLOY_ENABLED = 'byte8_pulsar/checks/deploy_enabled';
    private const XML_PATH_REDIS_ENABLED = 'byte8_pulsar/checks/redis_enabled';
    private const XML_PATH_LOG_ENABLED = 'byte8_pulsar/checks/log_enabled';
    private const XML_PATH_ADMIN_SECURITY_ENABLED = 'byte8_pulsar/checks/admin_security_enabled';
    private const XML_PATH_CONFIG_HYGIENE_ENABLED = 'byte8_pulsar/checks/config_hygiene_enabled';
    private const XML_PATH_SSL_ENABLED = 'byte8_pulsar/checks/ssl_enabled';
    private const XML_PATH_ORDERS_ENABLED = 'byte8_pulsar/checks/orders_enabled';
    private const XML_PATH_INTEGRATIONS_ENABLED = 'byte8_pulsar/checks/integrations_enabled';
    private const XML_PATH_PHPFPM_ENABLED = 'byte8_pulsar/checks/phpfpm_enabled';
    private const XML_PATH_MEDIA_INTEGRITY_ENABLED = 'byte8_pulsar/checks/media_integrity_enabled';
    private const XML_PATH_UPLOAD_ENDPOINT_ENABLED = 'byte8_pulsar/checks/upload_endpoint_enabled';
    private const XML_PATH_DATABASE_SIZE_ENABLED = 'byte8_pulsar/checks/database_size_enabled';
    private const XML_PATH_LOG_ERRORS_ENABLED = 'byte8_pulsar/checks/log_errors_enabled';
    private const XML_PATH_LOG_ERRORS_IGNORE = 'byte8_pulsar/checks/log_errors_ignore_patterns';
    private const XML_PATH_LOG_ERRORS_INPUT_CLASSIFY = 'byte8_pulsar/checks/log_errors_input_classification';
    private const XML_PATH_LOG_ERRORS_INPUT_PATTERNS = 'byte8_pulsar/checks/log_errors_input_patterns';
    private const XML_PATH_CONTENT_INTEGRITY_ENABLED = 'byte8_pulsar/checks/content_integrity_enabled';
    private const XML_PATH_CONTENT_INTEGRITY_ALLOWLIST = 'byte8_pulsar/checks/content_integrity_script_allowlist';
    private const XML_PATH_TRANSACTIONAL_EMAIL_ENABLED = 'byte8_pulsar/checks/transactional_email_enabled';
    private const XML_PATH_APPLIED_PATCHES_ENABLED = 'byte8_pulsar/checks/applied_patches_enabled';
    private const XML_PATH_APPLIED_PATCHES_DIRS = 'byte8_pulsar/checks/applied_patches_dirs';
    private const XML_PATH_APPLIED_PATCHES_SOURCES = 'byte8_pulsar/checks/applied_patches_sources';
    private const XML_PATH_CHECKOUT_FUNNEL_ENABLED = 'byte8_pulsar/checks/checkout_funnel_enabled';
    private const XML_PATH_CHECKOUT_FUNNEL_WINDOW_HOURS = 'byte8_pulsar/checks/checkout_funnel_window_hours';
    private const XML_PATH_CHECKOUT_FUNNEL_BASELINE_DAYS = 'byte8_pulsar/checks/checkout_funnel_baseline_days';
    private const XML_PATH_CHECKOUT_FUNNEL_MIN_CARTS = 'byte8_pulsar/checks/checkout_funnel_min_carts';
    private const XML_PATH_CHECKOUT_FUNNEL_DEGRADED_DROP_PCT = 'byte8_pulsar/checks/checkout_funnel_degraded_drop_pct';
    private const XML_PATH_CHECKOUT_FUNNEL_CRITICAL_DROP_PCT = 'byte8_pulsar/checks/checkout_funnel_critical_drop_pct';

    // Detection-signature feed (pulled from pulsar-server's /signatures/bundle;
    // merged into ContentIntegrityCollector so detection tracks new zero-days
    // without a module release). See the Byte8 platform advisory-tasks doc §E.
    private const XML_PATH_SYNTHETIC_PRUNE_ENABLED = 'byte8_pulsar/synthetic/prune_enabled';
    private const XML_PATH_SYNTHETIC_PRUNE_AFTER_HOURS = 'byte8_pulsar/synthetic/prune_after_hours';
    private const XML_PATH_SIGNATURE_FEED_ENABLED = 'byte8_pulsar/signature_feed/enabled';
    private const XML_PATH_SIGNATURE_FEED_ENDPOINT = 'byte8_pulsar/signature_feed/endpoint';
    private const XML_PATH_SIGNATURE_FEED_TOKEN = 'byte8_pulsar/signature_feed/token';

    private const DEFAULT_APPLIED_PATCHES_DIRS = ['patches'];
    private const DEFAULT_APPLIED_PATCHES_SOURCES = ['composer_json', 'installed_json', 'patch_dirs'];

    private const DEFAULT_CHECKOUT_FUNNEL_WINDOW_HOURS = 24;
    private const DEFAULT_CHECKOUT_FUNNEL_BASELINE_DAYS = 28;
    private const DEFAULT_CHECKOUT_FUNNEL_MIN_CARTS = 50;
    private const DEFAULT_CHECKOUT_FUNNEL_DEGRADED_DROP_PCT = 10.0;
    private const DEFAULT_CHECKOUT_FUNNEL_CRITICAL_DROP_PCT = 25.0;
    private const DEFAULT_SYNTHETIC_PRUNE_AFTER_HOURS = 1;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED);
    }

    /**
     * Whether the hourly cron deletes quotes left behind by Pulsar's
     * synthetic checkout runs.
     */
    public function isSyntheticPruneEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SYNTHETIC_PRUNE_ENABLED);
    }

    /**
     * Age (hours since last update) after which a synthetic quote is deleted.
     */
    public function getSyntheticPruneAfterHours(): int
    {
        return $this->positiveInt(
            $this->scopeConfig->getValue(self::XML_PATH_SYNTHETIC_PRUNE_AFTER_HOURS),
            self::DEFAULT_SYNTHETIC_PRUNE_AFTER_HOURS,
            168
        );
    }

    public function getApiKey(): ?string
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH_API_KEY);
        if ($value) {
            return $this->encryptor->decrypt($value);
        }
        return null;
    }

    public function isCronCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_CRON_ENABLED);
    }

    public function isIndexerCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_INDEXER_ENABLED);
    }

    public function isCacheCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_CACHE_ENABLED);
    }

    public function isDatabaseCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_DATABASE_ENABLED);
    }

    public function isSystemCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SYSTEM_ENABLED);
    }

    public function isSearchCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SEARCH_ENABLED);
    }

    public function isQueueCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_QUEUE_ENABLED);
    }

    public function isDeployCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_DEPLOY_ENABLED);
    }

    public function isRedisCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_REDIS_ENABLED);
    }

    public function isLogCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_LOG_ENABLED);
    }

    public function isAdminSecurityCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ADMIN_SECURITY_ENABLED);
    }

    public function isConfigHygieneCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_CONFIG_HYGIENE_ENABLED);
    }

    public function isSslCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SSL_ENABLED);
    }

    public function isOrdersCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ORDERS_ENABLED);
    }

    public function isIntegrationsCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_INTEGRATIONS_ENABLED);
    }

    public function isPhpFpmCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_PHPFPM_ENABLED);
    }

    public function isMediaIntegrityCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_MEDIA_INTEGRITY_ENABLED);
    }

    public function isUploadEndpointCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_UPLOAD_ENDPOINT_ENABLED);
    }

    public function isDatabaseSizeCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_DATABASE_SIZE_ENABLED);
    }

    public function isLogErrorsCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_LOG_ERRORS_ENABLED);
    }

    /**
     * Operator-curated known-noise patterns for the log-error collector. Any
     * captured ERROR/CRITICAL whose message contains one of these (case-
     * insensitive substring) is dropped before it counts toward status — for
     * log lines the operator has triaged as benign.
     *
     * Split on NEWLINES only (not commas): log messages routinely contain
     * commas, so one pattern per line. Empty when unset.
     *
     * @return list<string>
     */
    public function getLogErrorsIgnorePatterns(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_PATH_LOG_ERRORS_IGNORE);
        $patterns = array_map('trim', preg_split('/\r\n|\r|\n/', $raw) ?: []);
        return array_values(array_filter($patterns, static fn(string $p): bool => $p !== ''));
    }

    /**
     * Whether Magento's customer-input validation messages (address telephone /
     * street / city / name validators, logged at CRITICAL by core) are classified
     * out of the error list and counted per field instead. Default on.
     */
    public function isLogErrorsInputClassificationEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_LOG_ERRORS_INPUT_CLASSIFY);
    }

    /**
     * Operator-added customer-input patterns, one per line as "field: substring"
     * (a line without a colon is filed under "other"). Extends the built-in
     * list for custom validators or a Magento release with new messages.
     *
     * @return array<string, string> substring => field
     */
    public function getLogErrorsInputPatterns(): array
    {
        return InputRejectionClassifier::parsePatterns(
            (string) $this->scopeConfig->getValue(self::XML_PATH_LOG_ERRORS_INPUT_PATTERNS)
        );
    }

    public function isContentIntegrityCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_CONTENT_INTEGRITY_ENABLED);
    }

    /**
     * Comma/newline-separated extra hostnames the operator trusts to appear in
     * <script src> within stored content (beyond the built-in allowlist).
     *
     * @return string Raw configured value ('' if unset)
     */
    public function getContentIntegrityScriptAllowlist(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_PATH_CONTENT_INTEGRITY_ALLOWLIST);
    }

    public function isTransactionalEmailCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_TRANSACTIONAL_EMAIL_ENABLED);
    }

    public function isSignatureFeedEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SIGNATURE_FEED_ENABLED);
    }

    /**
     * Full URL of the pulsar-server detection-signature feed, e.g.
     * https://pulsar.byte8.io/signatures/bundle. Empty when unconfigured.
     */
    public function getSignatureFeedEndpoint(): ?string
    {
        $value = trim((string) $this->scopeConfig->getValue(self::XML_PATH_SIGNATURE_FEED_ENDPOINT));
        return $value !== '' ? $value : null;
    }

    /**
     * Shared bearer token (SIGNATURE_FEED_TOKEN on pulsar-server). Stored
     * encrypted at rest, like the health-endpoint api_key.
     */
    public function getSignatureFeedToken(): ?string
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH_SIGNATURE_FEED_TOKEN);
        if ($value) {
            return $this->encryptor->decrypt($value);
        }
        return null;
    }

    public function isAppliedPatchesCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_APPLIED_PATCHES_ENABLED);
    }

    /**
     * Directories to scan for archived .patch/.diff files, relative to the
     * Magento root (absolute paths allowed). Comma or newline separated;
     * defaults to the conventional patches/ directory.
     *
     * @return string[]
     */
    public function getAppliedPatchesDirs(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_PATH_APPLIED_PATCHES_DIRS);
        $dirs = array_values(array_filter(array_map(
            'trim',
            (array) preg_split('/[,\n\r]+/', $raw)
        )));
        return $dirs ?: self::DEFAULT_APPLIED_PATCHES_DIRS;
    }

    /**
     * Which patch-detection mechanisms to read. Multiselect stores a
     * comma-separated string; empty/unset means all mechanisms.
     *
     * @return string[]
     */
    public function getAppliedPatchesSources(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_PATH_APPLIED_PATCHES_SOURCES);
        $sources = array_values(array_filter(array_map('trim', explode(',', $raw))));
        return $sources ?: self::DEFAULT_APPLIED_PATCHES_SOURCES;
    }

    public function isCheckoutFunnelCheckEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_CHECKOUT_FUNNEL_ENABLED);
    }

    public function getCheckoutFunnelWindowHours(): int
    {
        return $this->positiveInt(
            $this->scopeConfig->getValue(self::XML_PATH_CHECKOUT_FUNNEL_WINDOW_HOURS),
            self::DEFAULT_CHECKOUT_FUNNEL_WINDOW_HOURS,
            168
        );
    }

    public function getCheckoutFunnelBaselineDays(): int
    {
        return $this->positiveInt(
            $this->scopeConfig->getValue(self::XML_PATH_CHECKOUT_FUNNEL_BASELINE_DAYS),
            self::DEFAULT_CHECKOUT_FUNNEL_BASELINE_DAYS,
            365
        );
    }

    public function getCheckoutFunnelMinCarts(): int
    {
        return $this->positiveInt(
            $this->scopeConfig->getValue(self::XML_PATH_CHECKOUT_FUNNEL_MIN_CARTS),
            self::DEFAULT_CHECKOUT_FUNNEL_MIN_CARTS,
            1_000_000
        );
    }

    public function getCheckoutFunnelDegradedDropPct(): float
    {
        return $this->percentage(
            $this->scopeConfig->getValue(self::XML_PATH_CHECKOUT_FUNNEL_DEGRADED_DROP_PCT),
            self::DEFAULT_CHECKOUT_FUNNEL_DEGRADED_DROP_PCT
        );
    }

    public function getCheckoutFunnelCriticalDropPct(): float
    {
        return $this->percentage(
            $this->scopeConfig->getValue(self::XML_PATH_CHECKOUT_FUNNEL_CRITICAL_DROP_PCT),
            self::DEFAULT_CHECKOUT_FUNNEL_CRITICAL_DROP_PCT
        );
    }

    private function positiveInt(mixed $value, int $default, int $max): int
    {
        if (!is_numeric($value)) {
            return $default;
        }
        $int = (int) $value;
        return $int >= 1 ? min($int, $max) : $default;
    }

    private function percentage(mixed $value, float $default): float
    {
        if (!is_numeric($value)) {
            return $default;
        }
        $float = (float) $value;
        return $float > 0 && $float <= 100 ? $float : $default;
    }

    public function isCheckEnabled(string $checkName): bool
    {
        return match ($checkName) {
            'cron' => $this->isCronCheckEnabled(),
            'indexer' => $this->isIndexerCheckEnabled(),
            'cache' => $this->isCacheCheckEnabled(),
            'database' => $this->isDatabaseCheckEnabled(),
            'system' => $this->isSystemCheckEnabled(),
            'search' => $this->isSearchCheckEnabled(),
            'queue' => $this->isQueueCheckEnabled(),
            'deploy' => $this->isDeployCheckEnabled(),
            'redis' => $this->isRedisCheckEnabled(),
            'log' => $this->isLogCheckEnabled(),
            'admin_security' => $this->isAdminSecurityCheckEnabled(),
            'config_hygiene' => $this->isConfigHygieneCheckEnabled(),
            'ssl' => $this->isSslCheckEnabled(),
            'orders' => $this->isOrdersCheckEnabled(),
            'integrations' => $this->isIntegrationsCheckEnabled(),
            'phpfpm' => $this->isPhpFpmCheckEnabled(),
            'media_integrity' => $this->isMediaIntegrityCheckEnabled(),
            'upload_endpoint' => $this->isUploadEndpointCheckEnabled(),
            'database_size' => $this->isDatabaseSizeCheckEnabled(),
            'log_errors' => $this->isLogErrorsCheckEnabled(),
            'content_integrity' => $this->isContentIntegrityCheckEnabled(),
            'transactional_email' => $this->isTransactionalEmailCheckEnabled(),
            'applied_patches' => $this->isAppliedPatchesCheckEnabled(),
            'checkout_funnel' => $this->isCheckoutFunnelCheckEnabled(),
            default => false,
        };
    }
}