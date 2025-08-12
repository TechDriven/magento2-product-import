<?php declare(strict_types=1);

namespace TechDriven\ProductImport\Model\Consumer;

use TechDriven\ProductImport\Helper\Config as ConfigHelper;
use TechDriven\ProductImport\Model\Db\JsonStorage;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Psr\Log\LoggerInterface;

class ProductConsumer
{
    private LoggerInterface $logger;
    private JsonSerializer $json;
    private JsonStorage $storage;
    private ConfigHelper $config;
    private DirectoryList $dir;
    private PublisherInterface $publisher;

    /**
     * @param LoggerInterface $logger
     * @param JsonSerializer $json
     * @param JsonStorage $storage
     * @param ConfigHelper $config
     * @param DirectoryList $dir
     * @param PublisherInterface $publisher
     */
    public function __construct(
        LoggerInterface $logger,
        JsonSerializer $json,
        JsonStorage $storage,
        ConfigHelper $config,
        DirectoryList $dir,
        PublisherInterface $publisher
    ) {
        $this->logger = $logger;
        $this->json = $json;
        $this->storage = $storage;
        $this->config = $config;
        $this->dir = $dir;
        $this->publisher = $publisher;
    }

    /**
     * Project $message paylod
     *
     * @param string $message
     * @return void
     */
    public function process(string $message): void
    {
        // Initialize JSON storage with configured path
        $this->storage->init($this->config->getJsonPath());

        // ensure $message should be string
        if (!is_string($message)) {
            $message = (string)$message;
        }
        $data = $this->json->unserialize($message);
        $retry = (int)($data['__retry'] ?? 0);
        unset($data['__retry']);

        try {
            $this->storage->upsertProduct($data);
            $this->storage->incrementMeta('processed_success', 1);
        } catch (\Throwable $e) {
            $this->storage->incrementMeta('processed_failed', 1);
            $this->logger->error('[TechDriven Import] Failed to process SKU ' . ($data['sku'] ?? 'N/A') . ': ' . $e->getMessage());
            // Basic retry: republish with incremented counter up to max_retry
            $max = $this->config->getMaxRetry();
            if ($retry < $max) {
                $data['__retry'] = $retry + 1;
                $this->publisher->publish('techdriven.product_import', $this->json->serialize($data));
                // do not rethrow; we can consider this message handled and rely on new message
                return;
            }
            // after exceeding max retries, swallow the exception to avoid infinite loops
        }

        // Progress logging
        $interval = $this->config->getProgressInterval();
        $succ = $this->storage->getMeta('processed_success');
        $fail = $this->storage->getMeta('processed_failed');
        $total = $succ + $fail;
        if ($interval > 0 && $total > 0 && $total % $interval === 0) {
            $this->logger->info(sprintf('[TechDriven Import] Progress: processed=%d, success=%d, failed=%d', $total, $succ, $fail));
        }
    }
}
