<?php declare(strict_types=1);

namespace TechDriven\ProductImport\Console\Command;

use TechDriven\ProductImport\Helper\Config as ConfigHelper;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class EnqueueProducts extends Command
{
    const ARG_CSV = 'csv';

    private PublisherInterface $publisher;
    private JsonSerializer $json;
    private ConfigHelper $config;
    private DirectoryList $dir;
    private LoggerInterface $logger;

    /**
     * @param PublisherInterface $publisher
     * @param JsonSerializer $json
     * @param ConfigHelper $config
     * @param DirectoryList $dir
     * @param LoggerInterface $logger
     */
    public function __construct(
        PublisherInterface $publisher,
        JsonSerializer $json,
        ConfigHelper $config,
        DirectoryList $dir,
        LoggerInterface $logger
    ) {
        parent::__construct();
        $this->publisher = $publisher;
        $this->json = $json;
        $this->config = $config;
        $this->dir = $dir;
        $this->logger = $logger;
    }

    protected function configure()
    {
        $this->setName('techdriven:product-import:enqueue')
            ->setDescription('Enqueue products from CSV to RabbitMQ for import')
            ->addArgument(self::ARG_CSV, InputArgument::OPTIONAL, 'CSV path relative to Magento root (overrides config)');
    }

    /**
     * Read CSV file and process file
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        if (!$this->config->isEnabled()) {
            $output->writeln('<error>TechDriven ProductImport is disabled in configuration.</error>');
            return Command::FAILURE;
        }
        $root = $this->dir->getRoot();
        $csvRel = $input->getArgument(self::ARG_CSV) ?: $this->config->getCsvPath();
        $csvPath = $root . DIRECTORY_SEPARATOR . $csvRel;
        if (!is_file($csvPath)) {
            $output->writeln('<error>CSV file not found: ' . $csvPath . '</error>');
            return Command::FAILURE;
        }

        $batchSize = max(1, $this->config->getBatchSize());
        $progressInterval = max(1, $this->config->getProgressInterval());

        $output->writeln('<info>Reading CSV: ' . $csvPath . '</info>');
        $count = 0;

        $fh = new \SplFileObject($csvPath, 'r');
        $fh->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);

        $headers = [];
        if (!$fh->eof()) {
            $headers = $fh->fgetcsv();
        }
        if (!$headers || count($headers) < 2) {
            $output->writeln('<error>CSV header row missing or invalid.</error>');
            return Command::FAILURE;
        }

        $buffer = [];
        while (!$fh->eof()) {
            $row = $fh->fgetcsv();
            if ($row === null || $row === false) {
                continue;
            }
            if (count($row) === 1 && $row[0] === null) {
                continue; // empty line
            }
            $data = array_combine($headers, $row);
            if ($data === false) {
                // mismatched columns; skip with warning
                $this->logger->warning('[TechDriven Import] Skipping row due to column mismatch');
                continue;
            }
            $buffer[] = $data;
            if (count($buffer) >= $batchSize) {
                $this->publishBatch($buffer);
                $count += count($buffer);
                $buffer = [];
                if ($count % $progressInterval === 0) {
                    $output->writeln(sprintf('<info>Enqueued %d records...</info>', $count));
                }
            }
        }
        if (!empty($buffer)) {
            $this->publishBatch($buffer);
            $count += count($buffer);
        }
        $output->writeln(sprintf('<info>Finished enqueue. Total enqueued: %d</info>', $count));
        return Command::SUCCESS;
    }

    /**
     * Publish message to consumer for processing
     *
     * @param array $batch
     * @return void
     */
    private function publishBatch(array $batch): void
    {
        foreach ($batch as $row) {
            $payload = $this->json->serialize($row);
            $this->publisher->publish('techdriven.product_import', $payload);
        }
    }
}
