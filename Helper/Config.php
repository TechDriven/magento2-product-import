<?php declare(strict_types=1);
namespace TechDriven\ProductImport\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    const XML_PATH_BASE = 'techdriven_productimport/general/';

    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'enabled', ScopeInterface::SCOPE_STORE);
    }

    public function getCsvPath(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'csv_path', ScopeInterface::SCOPE_STORE);
    }

    public function getBatchSize(): int
    {
        return (int)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'batch_size', ScopeInterface::SCOPE_STORE) ?: 1000;
    }

    public function getProgressInterval(): int
    {
        return (int)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'progress_interval', ScopeInterface::SCOPE_STORE) ?: 10000;
    }

    public function getMaxRetry(): int
    {
        return (int)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'max_retry', ScopeInterface::SCOPE_STORE) ?: 3;
    }

    public function getJsonPath(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_PATH_BASE . 'json_path', ScopeInterface::SCOPE_STORE) ?: 'var/techdriven_product_import.json';
    }

}
