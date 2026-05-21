<?php

declare(strict_types=1);

namespace WickedByte\App\Commands;

use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WickedByte\App\Examples\DistributedLock;

#[AsCommand(
    name: 'distributed-lock',
    description: 'Acquire a single-instance distributed lock, run a fake unit of work, then release.',
)]
final class DistributedLockCommand extends Command
{
    public function __construct(private readonly Redis $redis)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('resource', InputArgument::REQUIRED, 'Resource name to lock against.');
        $this->addOption('ttl', null, InputOption::VALUE_REQUIRED, 'Lock TTL in seconds.', '30');
        $this->addOption('work-seconds', null, InputOption::VALUE_REQUIRED, 'Simulated work duration.', '0');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $resource = $input->getArgument('resource');
        \assert(\is_string($resource));

        $ttl = $this->intOption($input, 'ttl');
        $workSeconds = $this->intOption($input, 'work-seconds');

        $lock = new DistributedLock($this->redis, $resource, ttlSeconds: $ttl);

        $token = $lock->acquire();
        if ($token === null) {
            $output->writeln('<comment>Lock is held by someone else. No work done.</comment>');
            return self::SUCCESS;
        }

        $output->writeln(sprintf('<info>Acquired</info> lock:%s with token %s (TTL %ds)', $resource, $token, $ttl));

        if ($workSeconds > 0) {
            $output->writeln(sprintf('Doing %ds of fake work...', $workSeconds));
            sleep($workSeconds);
        }

        $released = $lock->release($token);
        $output->writeln($released ? '<info>Released cleanly.</info>' : '<comment>Release returned false — token mismatch or already expired.</comment>');

        return self::SUCCESS;
    }

    private function intOption(InputInterface $input, string $name): int
    {
        $value = $input->getOption($name);
        \assert(\is_string($value) || \is_numeric($value));
        return (int) $value;
    }
}
