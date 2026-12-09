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

    public function getApiKey(int|string|null $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(
            self::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isValidApiKey(int|string|null $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(
            self::XML_PATH_API_KEY_IS_VALID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getApiSecret(
        string $scopeType = ScopeInterface::SCOPE_STORE,
        int|string|null $scopeCode = null
    ): string {
        $secret = trim((string)$this->scopeConfig->getValue(self::XML_PATH_API_SECRET, $scopeType, $scopeCode));

        return $this->decryptValue($secret);
    }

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
