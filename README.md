# TechDriven_ProductImport (Magento 2)

Queue-based large CSV product import using RabbitMQ with a JSON-file backed simulated database for storage demostration purpose.

This module demonstrates a scalable pattern for ingesting a very large product catalog (~500,000 rows) by:
- Streaming the CSV and publishing each row as a message to RabbitMQ (producer/CLI).
- Consuming the messages with one or more consumers that save to a simple JSON file store.
- Implementing basic retry for failed messages and progress logging at intervals.

Exchange/Queue:
- Exchange: `techdriven.product_import` (type: topic)
- Routing key (topic): `techdriven.product_import`
- Queue: `techdriven.product_import.queue`

## Features
- Efficient CSV streaming (low memory footprint) using SplFileObject
- Batch publishing to RabbitMQ
- Consumer persists data into a JSON file
- Upsert by SKU
- Configurable progress interval, batch size, retry attempts, and file paths
- Works with Magentos default RabbitMQ connection

## Requirements
- Magento 2.x with message queue (RabbitMQ) configured
- Access to CLI (bin/magento)

## Installation
1. Place the module into:
   `app/code/TechDriven/ProductImport`

2. Enable and register the module:
   - `bin/magento module:enable TechDriven_ProductImport`
   - `bin/magento setup:upgrade`
   - (Production mode) `bin/magento setup:di:compile`
   - Clear caches: `bin/magento cache:flush`

3. Ensure RabbitMQ is configured in `app/etc/env.php` (Magento default queue config). Example (reference only; your env may differ):
   ```php
   'queue' => [
       'amqp' => [
           'host' => 'rabbitmq',
           'port' => '5672',
           'user' => 'guest',
           'password' => 'guest',
           'virtualhost' => '/'
       ]
   ]
   ```

## Configuration
Admin path: Stores > Configuration > General > TechDriven Product Import

<img width="2866" height="1322" alt="adminconfig" src="https://github.com/user-attachments/assets/3073796b-f72c-4a9b-b196-9b4bf31b8c36" />



Settings:
- Enabled (Yes/No)
- CSV Path (relative to Magento root). Default: `var/import/techdriven_products.csv`
- Producer Batch Size (default: 1000)
- Progress Interval (default: 10000)
- Max Retry Attempts (default: 3)
- JSON Storage File (relative to Magento root). Default: `var/techdriven_product_import.json`

These defaults are also defined in: `etc/config.xml`.

## CSV Format
Headers expected (example):
```
sku,name,description,price,quantity,category,image_url
```
- Place file at the configured path (default `var/import/techdriven_products.csv`).
- The CLI reads the first row as headers and maps columns by header name.

## Usage
### 1) Producer: Enqueue CSV rows to RabbitMQ
- Command:
  - `bin/magento techdriven:product-import:enqueue`
  - Optionally specify a CSV path (relative to Magento root) to override config:
    `bin/magento techdriven:product-import:enqueue var/import/another.csv`

- Behavior:
  - Streams CSV line by line, batching publishes by `batch_size`.
  - Prints enqueue progress every `progress_interval` rows.

### 2) Consumer: Process messages into JSON storage
- Start one or more consumers (in separate terminals if desired):
  - `bin/magento queue:consumers:start techdriven_product_import_consumer`

- Behavior:
  - Saves products into a JSON file (`json_path`).
  - Upsert by `sku` with updated fields and `updated_at` timestamp.
  - On failure, republishes the message with an internal `__retry` counter up to `max_retry`.
  - Logs progress every `progress_interval` processed messages via Magento logger.

## Data Storage (JSON)
- JSON file: `var/techdriven_product_import.json` (configurable via admin config json_path)
- Structure:
  - products: associative array keyed by SKU with fields (sku, name, description, price, quantity, category, image_url, updated_at)
  - meta: counters { processed_success, processed_failed }
- You can open the JSON file directly to inspect the stored data.

## Progress & Retry
- Producer prints progress every N enqueued records (`progress_interval`).
- Consumer logs progress after total processed reaches multiples of `progress_interval`.
- Retry: failed messages are republished with an incremented `__retry` field up to `max_retry`. After that they are counted as failed and not retried further.

## Performance Tips
- Use reasonable `batch_size` (e.g., 1000) for publishing.
- Increase number of consumers for parallel processing:
  - Start multiple: `bin/magento queue:consumers:start techdriven_product_import_consumer`
- Ensure RabbitMQ tuning matches expected throughput.
- Run consumers on worker nodes in production-like setups.

## Troubleshooting
- Module disabled: Ensure config Enabled = Yes, or run `bin/magento config:show techdriven_productimport/general/enabled`.
- CSV not found: Verify the CSV path relative to Magento root.
- RabbitMQ connection issues: Check `app/etc/env.php` and RabbitMQ server status/logs.
- JSON file permission errors: Ensure `var/` is writable by the web/CLI user.
- Memory usage: CSV is streamed; if you still see high memory, reduce `batch_size`.
- No messages processed: Ensure consumers are running and queue is bound (`queue_topology.xml`).
- If data is not persisted, verify the json_path location exists and is writable. You can change it in Stores > Configuration > General > BCS Product Import.

## File Map (key files)
- `Console/Command/EnqueueProducts.php` — Producer CLI.
- `Model/Consumer/ProductConsumer.php` — Message consumer/worker.
- `Model/Db/JsonStorage.php` — Simple JSON storage implementation.
- `etc/queue_topology.xml`, `etc/queue_publisher.xml`, `etc/queue_consumer.xml` — MQ wiring.
- `etc/adminhtml/system.xml`, `etc/config.xml` — Admin config and defaults.
- `Helper/Config.php` — Helper to read config values.

## Example Workflow
1. Put the CSV at `var/import/techdriven_products.csv` with headers.
2. Run producer: `bin/magento techdriven:product-import:enqueue`
3. Start consumer: `bin/magento queue:consumers:start techdriven_product_import_consumer`
4. Monitor logs and optionally inspect `var/techdriven_product_import.json`.

## Notes
- This module simulates persistence using a JSON file for demonstration. We can replace with a real persistence layer as needed.
- Uses Magento’s message queue framework with RabbitMQ.

