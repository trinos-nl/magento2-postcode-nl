<?php

declare(strict_types=1);

namespace Trinos\PostcodeNL\Setup\Patch\Data;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Trinos\PostcodeNL\Model\Config\PostcodeNL as PostcodeNLConfig;

/**
 * Encrypts API secrets that were stored in plain text in core_config_data, for all scopes.
 */
class EncryptApiSecret implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EncryptorInterface $encryptor,
        private readonly PostcodeNLConfig $config
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($table, ['config_id', 'value'])
                ->where('path = ?', PostcodeNLConfig::XML_PATH_API_SECRET)
        );

        foreach ($rows as $configId => $value) {
            $value = trim((string)$value);
            if ($value === '' || $this->isAlreadyEncrypted($value)) {
                continue;
            }

            $connection->update(
                $table,
                ['value' => $this->encryptor->encrypt($value)],
                ['config_id = ?' => (int)$configId]
            );
        }

        return $this;
    }

    /**
     * A value in Magento's encrypted format ("<keyVersion>:<cryptVersion>:...") is never encrypted again, even when
     * it cannot be decrypted with the current key, so a secret is never encrypted twice. Plain Postcode.nl secrets
     * never have this format.
     */
    private function isAlreadyEncrypted(string $value): bool
    {
        return $this->config->isEncrypted($value);
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
