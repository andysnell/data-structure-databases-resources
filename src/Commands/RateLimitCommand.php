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
use WickedByte\App\Examples\RateLimiter;

#[AsCommand(
    name: 'rate-limit',
    description: 'Hit the fixed-window rate limiter N times and show the allow/reject decisions.',
)]
final class RateLimitCommand extends Command
{
    public function __construct(private readonly Redis $redis)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('actor', InputArgument::REQUIRED, 'Identifier of the actor being limited (e.g. user:42).');
        $this->addOption('hits', null, InputOption::VALUE_REQUIRED, 'How many times to call consume().', '5');
        $this->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Limit per window.', '3');
        $this->addOption('window', 'w', InputOption::VALUE_REQUIRED, 'Window length in seconds.', '60');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $actor = $input->getArgument('actor');
        \assert(\is_string($actor));

        $limiter = new RateLimiter(
            $this->redis,
            keyPrefix: 'demo:ratelimit',
            limit: (int) $this->stringOption($input, 'limit'),
            windowSeconds: (int) $this->stringOption($input, 'window'),
        );

        $hits = (int) $this->stringOption($input, 'hits');
        for ($i = 1; $i <= $hits; ++$i) {
            $decision = $limiter->consume($actor);
            $verdict = $decision['allowed'] ? '<info>ALLOW</info>' : '<comment>REJECT</comment>';
            $output->writeln(sprintf(
                'Call %d  %s  count=%d/%d  retry_after=%ds',
                $i,
                $verdict,
                $decision['count'],
                $decision['limit'],
                $decision['retry_after'],
            ));
        }

        return self::SUCCESS;
    }

    private function stringOption(InputInterface $input, string $name): string
    {
        $value = $input->getOption($name);
        \assert(\is_string($value) || \is_numeric($value));
        return (string) $value;
    }
}
