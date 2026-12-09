<?php

declare(strict_types=1);

namespace Trinos\PostcodeNL\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class PostcodeNL
{
    public const XML_PATH_API_KEY = 'postcodenl_api/general/api_key';
    public const XML_PATH_API_KEY_IS_VALID = 'postcodenl_api/general/api_key_is_valid';
    public const XML_PATH_API_SECRET = 'postcodenl_api/general/api_secret';

    /**
     * Format of a value encrypted by Magento's encryptor:
     * "<keyVersion>:<cryptVersion>:<data>" or "<keyVersion>:<cryptVersion>:<iv>:<data>".
     */
    private const ENCRYPTED_VALUE_PATTERN = '/^\d+:\d+:(?:[^:\s]*:)?[A-Za-z0-9+\/=]+$/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            'postcodenl_api/general/enabled',
            ScopeInterface::SCOPE_STORE
        );
    }

    public function getApiKey()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    public function isValidApiKey()
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_API_KEY_IS_VALID,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * Returns the decrypted API secret.
     *
     * A secret that is not stored encrypted (e.g. set in env.php or saved before encryption was introduced)
     * is returned as is.
     */
    public function getApiSecret(
        string $scopeType = ScopeInterface::SCOPE_WEBSITE,
        int|string|null $scopeCode = null
    ): string {
        $secret = trim((string)$this->scopeConfig->getValue(self::XML_PATH_API_SECRET, $scopeType, $scopeCode));

        return $this->decryptValue($secret);
    }

    /**
     * Check whether a value looks like a value encrypted by Magento's encryptor.
     */
    public function isEncrypted(string $value): bool
    {
        return preg_match(self::ENCRYPTED_VALUE_PATTERN, trim($value)) === 1;
    }

    private function decryptValue(string $value): string
    {
        if ($value === '' || !$this->isEncrypted($value)) {
            return $value;
        }

        try {
            $decrypted = (string)$this->encryptor->decrypt($value);
        } catch (\Throwable) {
            $decrypted = '';
        }

        return $decrypted !== '' ? $decrypted : $value;
    }
}
