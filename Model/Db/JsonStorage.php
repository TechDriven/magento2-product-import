<?php declare(strict_types=1);

namespace TechDriven\ProductImport\Model\Db;

use Magento\Framework\Filesystem\DirectoryList;

class JsonStorage
{
    private DirectoryList $dir;
    private ?string $filePath = null;

    /**
     * @param DirectoryList $dir
     */
    public function __construct(DirectoryList $dir)
    {
        $this->dir = $dir;
    }

    public function init(string $relativePath): void
    {
        $root = $this->dir->getRoot();
        $this->filePath = $root . DIRECTORY_SEPARATOR . ltrim($relativePath, DIRECTORY_SEPARATOR);
        $dirName = dirname($this->filePath);
        if (!is_dir($dirName)) {
            @mkdir($dirName, 0775, true);
        }
        if (!file_exists($this->filePath)) {
            $this->writeJson(['products' => [], 'meta' => ['processed_success' => 0, 'processed_failed' => 0]]);
        }
    }

    public function upsertProduct(array $p): void
    {
        $sku = (string)($p['sku'] ?? '');
        if ($sku === '') {
            throw new \InvalidArgumentException('SKU is required');
        }
        $now = gmdate('c');
        $this->withWrite(function (array $db) use ($sku, $p, $now) {
            if (!isset($db['products']) || !is_array($db['products'])) {
                $db['products'] = [];
            }
            $db['products'][$sku] = [
                'sku' => $sku,
                'name' => (string)($p['name'] ?? ''),
                'description' => (string)($p['description'] ?? ''),
                'price' => (float)($p['price'] ?? 0),
                'quantity' => (int)($p['quantity'] ?? 0),
                'category' => (string)($p['category'] ?? ''),
                'image_url' => (string)($p['image_url'] ?? ''),
                'updated_at' => $now,
            ];
            return $db;
        });
    }

    public function incrementMeta(string $key, int $delta = 1): void
    {
        $this->withWrite(function (array $db) use ($key, $delta) {
            if (!isset($db['meta']) || !is_array($db['meta'])) {
                $db['meta'] = [];
            }
            $current = (int)($db['meta'][$key] ?? 0);
            $db['meta'][$key] = $current + $delta;
            return $db;
        });
    }

    public function getMeta(string $key): int
    {
        $data = $this->readJson();
        return (int)($data['meta'][$key] ?? 0);
    }

    private function withWrite(callable $mutator): void
    {
        $db = $this->readJson();
        $db = $mutator($db);
        $this->writeJson($db);
    }

    private function readJson(): array
    {
        $this->assertInitialized();
        $contents = @file_get_contents($this->filePath) ?: '';
        $data = json_decode($contents, true);
        if (!is_array($data)) {
            $data = ['products' => [], 'meta' => ['processed_success' => 0, 'processed_failed' => 0]];
        }
        if (!isset($data['products']) || !is_array($data['products'])) {
            $data['products'] = [];
        }
        if (!isset($data['meta']) || !is_array($data['meta'])) {
            $data['meta'] = ['processed_success' => 0, 'processed_failed' => 0];
        }
        return $data;
    }

    private function writeJson(array $data): void
    {
        $this->assertInitialized();
        $tmp = $this->filePath . '.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES));
        @rename($tmp, $this->filePath);
    }

    private function assertInitialized(): void
    {
        if (!$this->filePath) {
            throw new \RuntimeException('JsonStorage not initialized. Call init($relativePath) first.');
        }
    }
}
